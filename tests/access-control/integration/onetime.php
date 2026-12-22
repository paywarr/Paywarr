<?php

declare(strict_types=1);

// One-time Access next to Product Access (issue #151), required by http.php: settings,
// separate places, the real portal and invoice over HTTP, two requests at once,
// settlement, replay, expiry, refund, revocation and staff review.

use App\Helpers\ExtensionHelper;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\TaxRate;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments as Payments;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats as Seats;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\OneTimeAccess as Fee;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\PremiumAccess;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\StorefrontAccess;

$fails = static function (callable $call, string $what): void {
    try {
        $call();
    } catch (Throwable) {
        served(true, $what);

        return;
    }
    throw new RuntimeException($what);
};
$feeRows = fn () => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->whereIn('key', [Fee::KEY, Payments::KEY]);
$seats = new Seats;
$feeMade = ['gateways' => [], 'users' => []];
$buyer = function (string $name) use ($person, &$users, &$feeMade) {
    return $feeMade['users'][] = $users["once-$name"] = $person("once-$name");
};
$allowed = fn ($user) => (new StorefrontAccess(new Store))->decide($user->fresh()) === 'allow';
$seatOf = fn (int $invoice) => DB::table('paywarr_admission_seats')->where('invoice_id', $invoice)->first();
/** The confirmation form of the buy page, as the browser would send it. */
$offerForm = function (string $jar) use ($get): array {
    $page = $get($jar, '/shop-access/buy');
    preg_match('/action="([^"]*shop-access\/buy\/one-time[^"]*)"/', $page->body(), $m);

    return [$page, html_entity_decode($m[1] ?? '')];
};
$invoicesOf = fn ($user) => Invoice::where('user_id', $user->id)->orderBy('id')->get();
Payments::register();
AdmissionGuard::register();
try {
    DB::table('paywarr_admission_seats')->delete();
    $feeRows()->delete();
    $setMode('"invite"');
    $feeAdmin = $buyer('admin');
    $feeAdmin->forceFill(['role_id' => 1])->save();
    $money = DB::table('currencies')->value('code');
    foreach (['ItOnce', 'ItOther'] as $name) {
        $feeMade['gateways'][] = DB::table('extensions')->insertGetId(['name' => "$name $tag", 'extension' => $name . $tag, 'type' => 'gateway',
            'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    [$gate, $otherGate] = $feeMade['gateways'];
    // The web server may still be writing after its response (Paymenter's invoice mail). SQLite then refuses a
    // read-then-write; a gateway repeats its message with the same reference, and so does this.
    $patient = fn (callable $call) => retry(5, $call, 200, fn ($e) => $e instanceof \Illuminate\Database\DeadlockException);
    $pay = fn (Invoice $invoice, string $ref, float $amount = 25.0) => $patient(fn () => ExtensionHelper::addPayment($invoice->id, "ItOnce$tag", $amount, null, "$ref-$tag"));
    $feeCategory = Category::create(['name' => "IT once $tag", 'slug' => "it-once-$tag"]);
    $feeServer = Server::create(['name' => "Once $tag", 'extension' => "ItMedia$tag", 'type' => 'server', 'enabled' => true]);
    $feeProduct = Product::create(['name' => "Once plan $tag", 'slug' => "once-$tag", 'category_id' => $feeCategory->id, 'server_id' => $feeServer->id]);
    $feePlan = $feeProduct->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']);
    $feePlan->prices()->create(['currency_code' => $money, 'price' => 9.0]);

    // Settings.
    served(!Fee::read()['enabled'] && !Fee::open(), 'one-time access is off by default');
    DB::table('properties')->insert(['key' => Payments::KEY, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop paid access', 'created_at' => now(), 'updated_at' => now(),
        'value' => json_encode(['mode' => 'limited', 'fee' => '12.50', 'currency' => $money, 'terms' => 'Old', 'hold_minutes' => 30, 'settle_hours' => 24, 'gateways' => [$gate], 'version' => 3])]);
    served(Fee::read() === ['enabled' => false, 'fee' => '12.50', 'currency' => $money, 'terms' => 'Old', 'version' => 0] && !Fee::open(), 'a fee of the first version is a draft that stays off');
    $product = ['mode' => 'on', 'products' => [(int) $feeProduct->id], 'capacity' => 'shared', 'limits' => [], 'multiple' => false,
        'terms' => 'Product terms', 'hold_minutes' => 30, 'settle_hours' => 24, 'gateways' => [$gate]];
    Auth::setUser($feeAdmin);
    $saveProduct = function (array $changes, ?int $places) use (&$product, $seats, $patient): void {
        $product = $changes + $product;
        $patient(fn () => Payments::save($product, $places, Payments::read()['version'], $seats->pools()['premium']['version']));
    };
    $saveFee = fn (array $changes = [], ?int $places = null, ?int $days = null, ?int $version = null) => $patient(fn () => Fee::save($changes + ['enabled' => true, 'fee' => '25', 'currency' => $money, 'terms' => 'Fee terms'],
        $places, $days, $version ?? Fee::read()['version'], $seats->pools()[Fee::POOL]['version']));
    $saveProduct([], 1);
    $before = DB::table('properties')->where('key', Payments::KEY)->value('value');
    $premiumBefore = $seats->pools()['premium'];
    foreach (['a missing fee' => ['fee' => ''], 'a zero fee' => ['fee' => '0.00'], 'a negative fee' => ['fee' => '-5'], 'an unknown currency' => ['currency' => 'ZZZ']] as $what => $bad) {
        $fails(fn () => $saveFee($bad), "$what is refused");
    }
    Auth::setUser($users['staff']);
    $fails(fn () => $saveFee(), 'a seller cannot configure one-time access');
    Auth::setUser($feeAdmin);
    $saveFee([], 2);
    $fails(fn () => $saveFee([], 9, null, 0), 'a stale settings form is refused');
    served(Fee::open() && Payments::open() && $before === DB::table('properties')->where('key', Payments::KEY)->value('value') && $seats->pools()['premium'] === $premiumBefore,
        'turning on one-time access leaves the product settings and places as they were');

    // The portal, over HTTP: both offers, the confirmed amount, one invoice.
    $page = $get('', '/shop-access/buy')->body();
    served(str_contains($page, 'data-buy-once') && str_contains($page, 'data-buy-total="25.00"') && str_contains($page, 'data-buy-product="' . $feeProduct->id . '"')
        && !str_contains($page, 'shop-access/buy/one-time'), 'a guest sees both offers and cannot confirm before signing in');
    $first = $buyer('first');
    $jar = $browser($first);
    [$page, $form] = $offerForm($jar);
    served($form !== '' && str_contains($page->body(), 'Fee terms'), 'a verified customer can confirm the amount and terms');
    served($refused($post($jar, $form, []), '/shop-access/buy') && $refused($post($jar, $form . '0', ['accept' => '1']), '/shop-access/buy')
        && $invoicesOf($first)->isEmpty(), 'no invoice without accepted terms or with a forged link');
    $thief = $buyer('thief');
    served($refused($post($browser($thief), $form, ['accept' => '1']), '/shop-access/buy') && $invoicesOf($thief)->isEmpty(), 'an offer works only for its own account');
    $saveFee(['fee' => '30'], 2);
    served($refused($post($jar, $form, ['accept' => '1']), '/shop-access/buy') && $invoicesOf($first)->isEmpty(), 'a changed amount must be confirmed again');
    $saveFee([], 2);
    [, $form] = $offerForm($jar);
    $bought = $post($jar, $form, ['accept' => '1']);
    $invoice = $invoicesOf($first)->sole();
    $seat = $seatOf($invoice->id);
    served(str_contains((string) $bought->header('Location'), '/invoices/') && $seat->pool === Fee::POOL && $seat->state === 'reserved' && $seat->scope === ''
        && Order::where('user_id', $first->id)->doesntExist() && $invoice->items()->sole()->reference_type === null, 'the confirmation holds a place and opens one native invoice without an order');
    $post($jar, $form, ['accept' => '1']);
    served($invoicesOf($first)->count() === 1 && str_contains((string) $get($jar, '/shop-access/buy')->header('Location'), '/invoices/'), 'a second click and a new visit return to the same invoice');
    served(!$allowed($first) && $seats->available('premium') === 1 && $seats->available(Fee::POOL) === 1, 'an unpaid invoice opens nothing and uses no premium place');
    PremiumAccess::choose($first, (int) $feeProduct->id);
    Auth::setUser($first);
    $fails(fn () => DB::transaction(fn () => Order::create(['user_id' => $first->id, 'currency_code' => $money])->services()->create(['user_id' => $first->id, 'currency_code' => $money,
        'product_id' => $feeProduct->id, 'plan_id' => $feePlan->id, 'price' => 9, 'quantity' => 1])), 'an open one-time payment blocks buying access with a product as well');
    Auth::setUser($feeAdmin);
    served(Payments::paymentRefusal($invoice, "gateway-$otherGate") !== null && Payments::paymentRefusal($invoice, 'credit') !== null && Payments::paymentRefusal($invoice, "gateway-$gate") === null,
        'only an accepted gateway may take the fee');
    $pay($invoice, 'first', 10.0);
    served(!$allowed($first), 'part of the fee opens nothing');
    $pay($invoice, 'first-rest', 15.0);
    served($allowed($first) && $seatOf($invoice->id)->state === 'active' && $seatOf($invoice->id)->expires_at === null, 'the whole fee opens the shop until revoked');
    $pay($invoice, 'first-rest', 15.0);
    (new Payments)->reconcile();
    served($allowed($first) && DB::table('paywarr_admission_seats')->where('user_id', $first->id)->count() === 1, 'a repeated gateway message changes nothing');
    served(!Fee::eligible($first) && !Payments::eligible($first) && $get($jar, '/cart')->status() === 200, 'an admitted customer shops normally and cannot pay twice');

    // Two customers, one place, at the same moment; then one customer clicking twice.
    $race = function (array $requests) use ($base, $get): void {
        $ready = array_map(function (array $r) use ($get) {
            $view = $get($r[0], '/dashboard');
            preg_match('/name="csrf-token" content="([^"]+)"/', (string) $view->body(), $m);

            return [$GLOBALS['itWithCookies']($r[0], $view), $r[1], $m[1] ?? ''];
        }, $requests);
        Http::pool(fn (Pool $pool) => array_map(fn ($r) => $pool->withHeaders(['Cookie' => $r[0]])->withoutRedirecting()->asForm()->post($base . $r[1], ['accept' => '1', '_token' => $r[2]]), $ready));
    };
    [$left, $right, $twice] = [$buyer('left'), $buyer('right'), $buyer('twice')];
    $jars2 = array_map($browser, [$left, $right]);
    $race([[$jars2[0], $offerForm($jars2[0])[1]], [$jars2[1], $offerForm($jars2[1])[1]]]);
    $held = DB::table('paywarr_admission_seats')->whereIn('user_id', [$left->id, $right->id])->where('state', 'reserved')->count();
    served($held === 1 && $invoicesOf($left)->count() + $invoicesOf($right)->count() === 1 && $seats->available(Fee::POOL) === 0, 'two customers at once: exactly one gets the last place and an invoice');
    served(!Fee::open() && !str_contains($get('', '/shop-access/buy')->body(), 'data-buy-once') && Payments::open(), 'a full one-time pool hides only its own offer');
    $saveFee([], 4);
    $jar2 = $browser($twice);
    $form2 = $offerForm($jar2)[1];
    $race([[$jar2, $form2], [$browser($twice), $form2]]);
    served($invoicesOf($twice)->count() === 1, 'the same customer twice at once gets one invoice');
    $saveProduct(['mode' => 'off'], 1);
    $portal = $get('', '/shop-access')->body();
    $page = $get('', '/shop-access/buy')->body();
    served(str_contains($portal, 'data-buy-entry') && str_contains($page, 'data-buy-once') && !str_contains($page, 'data-buy-product'), 'one-time access alone is sold without products');
    $saveProduct(['mode' => 'on'], 1);
    $saveFee(['enabled' => false], 4);
    $page = $get('', '/shop-access/buy')->body();
    served(!str_contains($page, 'data-buy-once') && str_contains($page, 'data-buy-product'), 'product access alone shows no fee');
    $open = $invoicesOf($twice)->sole();
    $pay($open, 'twice');
    served($allowed($twice) && $allowed($first), 'switching off keeps access and lets an open payment finish');
    $saveFee([], 5, 30);

    // Validity, release and buying again; refunds; revocation; late money and staff review.
    $timed = $buyer('timed');
    $start = fn ($user) => Fee::start($user, Fee::offer($user)['token'], 'Shop access');
    $invoice = $start($timed);
    $pay($invoice, 'timed');
    served(abs((int) $seatOf($invoice->id)->expires_at - time() - 30 * 86400) < 60, 'limited access gets its end date from the payment');
    $free = $seats->available(Fee::POOL);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['expires_at' => time() - 1]);
    served(!$allowed($timed), 'ended access closes at once, before the scheduler');
    (new Payments)->reconcile();
    served($seats->available(Fee::POOL) === $free + 1 && $seatOf($invoice->id)->release_reason === 'expired' && $invoice->fresh()->status === 'paid', 'the place is free again and the invoice stays');
    $again = $start($timed);
    served($again->id !== $invoice->id && $seatOf($again->id)->state === 'reserved', 'ended access can be bought again');
    $pay($again, 'again');
    $seats->release(Store::key($timed->email), 'revoked');
    (new Payments)->reconcile();
    served(!$allowed($timed) && $seatOf($again->id)->state === 'released', 'a released place stays closed although it was paid');
    $refund = $buyer('refund');
    $invoice = $start($refund);
    $pay($invoice, 'refund');
    // Fixture an existing unrelated subscription without invoking an external
    // media provider. Refunding shop access must not mutate it or its order.
    $existingOrder = Order::withoutEvents(fn () => Order::create(['user_id' => $refund->id, 'currency_code' => $money]));
    $existingService = Service::withoutEvents(fn () => $existingOrder->services()->create([
        'user_id' => $refund->id, 'currency_code' => $money, 'product_id' => $feeProduct->id,
        'plan_id' => $feePlan->id, 'price' => 9, 'quantity' => 1, 'status' => 'active',
    ]));
    $existingService->refresh();
    served($existingService->status === 'active', 'unrelated service fixture starts active');
    $serviceBefore = $existingService->getRawOriginal();
    $orderBefore = $existingOrder->fresh()->getRawOriginal();
    $slotsBeforeRefund = $seats->available(Fee::POOL);
    $productSlotsBeforeRefund = $seats->available('premium');
    $nativeBeforeRefund = $invoice->transactions()->count();
    (new Payments)->resolve((int) $seatOf($invoice->id)->id, 'refund');
    served(!$allowed($refund) && $seatOf($invoice->id)->release_reason === 'refunded', 'staff end a refunded place');
    (new Payments)->reconcile();
    served($seats->available(Fee::POOL) === $slotsBeforeRefund + 1
        && $seats->available('premium') === $productSlotsBeforeRefund, 'refund releases precisely the one-time place');
    served($existingService->fresh()->getRawOriginal() === $serviceBefore
        && $existingOrder->fresh()->getRawOriginal() === $orderBefore, 'refund and reconciliation preserve the unrelated active subscription and order');
    served($invoice->fresh()->status === 'paid' && $invoice->transactions()->count() === $nativeBeforeRefund,
        'staff recording the refund does not initiate a payout or change native invoice history');
    $late = $buyer('late');
    $invoice = $start($late);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['reserved_until' => time() - 1]);
    (new Payments)->reconcile();
    served($seatOf($invoice->id)->release_reason === 'abandoned' && $invoice->fresh()->status === 'cancelled', 'an abandoned payment frees its place');
    $pay($invoice, 'late');
    served($seatOf($invoice->id)->state === 'review' && !$allowed($late) && !Fee::eligible($late), 'late money goes to review, never to access');
    (new Payments)->resolve((int) $seatOf($invoice->id)->id, 'grant');
    served($allowed($late) && $seatOf($invoice->id)->pool === Fee::POOL, 'staff can grant it into a free one-time place');
    $banned = $buyer('banned');
    $admit($banned, true);
    $unverified = $buyer('unverified');
    $unverified->forceFill(['email_verified_at' => null])->save();
    served(!Fee::eligible($banned) && !Fee::eligible($unverified->fresh()) && !Fee::eligible($feeAdmin), 'revoked, unverified and staff accounts cannot buy');
    $fails(fn () => $start($banned), 'a revoked account cannot start a payment directly');
    $setMode(null);
    $fails(fn () => $start($buyer('public')), 'nothing is sold in a public shop');
    $setMode('"invite"');

    // Tax, as Paymenter prices a product.
    $tax = TaxRate::create(['name' => "IT $tag", 'rate' => 25, 'country' => 'all']);
    config(['settings.tax_enabled' => true, 'settings.tax_type' => 'exclusive']);
    $taxed = $buyer('taxed');
    $offer = Fee::offer($taxed);
    $invoice = $start($taxed);
    served($offer['total'] === '31.25' && $offer['tax'] === '6.25' && (float) $invoice->items()->sole()->price === 31.25, 'exclusive tax is added to the fee');
    $tax->delete();
    config(['settings.tax_enabled' => false]);

    // Registration through Paymenter's own form, only while the offer is open.
    Auth::setUser($feeAdmin);
    $saveFee([], 20);
    $page = $get('', '/shop-access/buy');
    preg_match('/name="_token" value="([^"]+)"/', $page->body(), $m);
    $guestJar = $GLOBALS['itWithCookies']('', $page);
    $reg = Http::withHeaders(['Cookie' => $guestJar])->withoutRedirecting()->asForm()->post($base . '/shop-access/buy/register', ['_token' => $m[1] ?? '', 'access' => Fee::POOL]);
    $guestJar = $GLOBALS['itWithCookies']($guestJar, $reg);
    served($refused($reg, '/register') && $get($guestJar, '/register')->status() === 200, 'a new customer can register to pay the fee');
    Auth::setUser($feeAdmin);
    $saveFee(['enabled' => false], 20);
    served($refused($get($guestJar, '/register'), '/shop-access'), 'registration closes with the offer');
} finally {
    Auth::forgetUser();
    if (isset($tax)) {
        $tax->delete();
    }
    $ids = array_map(fn ($u) => $u->id, $feeMade['users']);
    $invoices = DB::table('invoices')->whereIn('user_id', $ids)->pluck('id');
    foreach (['invoice_transactions', 'invoice_items', 'invoice_snapshots'] as $table) {
        if (DB::getSchemaBuilder()->hasTable($table)) {
            DB::table($table)->whereIn('invoice_id', $invoices)->delete();
        }
    }
    DB::table('invoices')->whereIn('id', $invoices)->delete();
    DB::table('services')->whereIn('user_id', $ids)->delete();
    DB::table('orders')->whereIn('user_id', $ids)->delete();
    DB::table('paywarr_admission_seats')->delete();
    DB::table('paywarr_admission_pools')->update(['capacity' => null, 'validity_days' => null]);
    $feeRows()->delete();
    DB::table('properties')->where('model_type', 'paywarr')->where('key', 'like', PremiumAccess::CHOICE . '%')->delete();
    if (isset($feePlan)) {
        $feePlan->prices()->delete();
        $feePlan->delete();
    }
    foreach ([$feeProduct ?? null, $feeServer ?? null, $feeCategory ?? null] as $row) {
        $row?->delete();
    }
    if (isset($feeAdmin)) {
        $feeAdmin->forceFill(['role_id' => null])->save();
    }
    DB::table('extensions')->whereIn('id', $feeMade['gateways'])->delete();
    $setMode('"invite"');
}
echo "ADMISSION-ONETIME-INTEGRATION-OK\n";
