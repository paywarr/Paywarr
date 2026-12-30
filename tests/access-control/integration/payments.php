<?php

declare(strict_types=1);

// Paid shop access: terminal payment states and the premium capacity invariant
// (review of #153). Real Paymenter invoices and payments on SQLite and MariaDB.

use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionOnboarding;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionPayments as Payments;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\PremiumAccess;
use App\Models\Category;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionSeats as Seats;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Paywarr\AccessControl\StorefrontAccess;

function pay_ok(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
    echo "  ok    $what\n";
}

if (!function_exists('refused')) {
    function refused(callable $fn): bool
    {
        try {
            $fn();

            return false;
        } catch (Throwable) {
            return true;
        }
    }
}

Payments::register();
AdmissionGuard::register();
$tag = bin2hex(random_bytes(4));
$store = new Store;
$seats = new Seats;
$prop = fn (string $key) => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key);
$users = [];
$person = function (string $name, ?int $role = null) use ($tag, &$users): User {
    return $users[] = User::forceCreate(['first_name' => 'IT', 'last_name' => $name, 'email' => "pay-$name-$tag@example.com",
        'password' => bcrypt(bin2hex(random_bytes(16))), 'role_id' => $role, 'email_verified_at' => now()]);
};
$decide = fn (User $user) => (new StorefrontAccess($store))->decide($user->fresh());
$seat = fn (int $invoiceId) => DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->first();
$reviews = fn (int $invoiceId) => DB::table('properties')->where('name', 'Shop access event')
    ->where('value', 'like', '%payment.review%')->where('value', 'like', '%' . DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->value('identity') . '%')->count();
$gatewayIds = [];
$made = ['servers' => [], 'products' => [], 'category' => null];
$legacy = function (User $user) use ($store): void {
    $token = bin2hex(random_bytes(32));
    $at = time() - 86400;
    $invited = Flow::invite('invite', null, $user->email, 1, $token, $at, $at + 3600);
    $store->create($invited) || throw new RuntimeException('invite');
    $store->replace($invited, Flow::redeem($invited, $user->email, (int) $user->id, true, $token, $at)) || throw new RuntimeException('redeem');
};

try {
    DB::table('paywarr_admission_seats')->delete();
    $prop(Store::MODE_KEY)->delete();
    DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop admission mode',
        'value' => json_encode('invite'), 'created_at' => now(), 'updated_at' => now()]);
    $currency = DB::table('currencies')->value('code') ?? throw new RuntimeException('currency fixture');
    $gatewayIds[] = $gateway = DB::table('extensions')->insertGetId(['name' => "IT pay $tag", 'extension' => "ItPay$tag", 'type' => 'gateway',
        'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $admin = $person('admin', 1);
    Auth::setUser($admin);
    $prop(Payments::KEY)->delete();
    // Premium Access V2: Paymenter products of two services (Paymenter servers; any extension, named by staff).
    $category = Category::create(['name' => "IT premium $tag", 'slug' => "it-premium-$tag"]);
    $made['category'] = $category;
    $service = function (string $name) use ($tag, $category, $currency, &$made): array {
        $server = Server::create(['name' => "$name $tag", 'extension' => "ItMedia$tag", 'type' => 'server', 'enabled' => true]);
        $made['servers'][] = $server;
        $product = Product::create(['name' => "$name plan $tag", 'slug' => strtolower("$name-$tag"), 'category_id' => $category->id, 'server_id' => $server->id]);
        $made['products'][] = $product;
        $plan = $product->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']);
        $plan->prices()->create(['currency_code' => $currency, 'price' => 12.50]);
        $free = $product->plans()->create(['name' => 'Free', 'type' => 'free']);

        return ['server' => $server, 'product' => $product, 'plan' => $plan, 'free' => $free];
    };
    $plex = $service('Plex');
    $jelly = $service('Jellyfin');
    $loose = Product::create(['name' => "Loose $tag", 'slug' => "loose-$tag", 'category_id' => $category->id, 'server_id' => $plex['server']->id]);
    $made['products'][] = $loose;
    $sales = ['mode' => 'on', 'products' => [(int) $plex['product']->id, (int) $jelly['product']->id], 'capacity' => 'shared', 'limits' => [], 'multiple' => false,
        'terms' => "Terms $tag", 'hold_minutes' => 30, 'settle_hours' => 24, 'gateways' => [$gateway]];
    // Paid access is off by default; a V1 fee setting reads as off and keeps its places.
    pay_ok(Payments::read()['mode'] === 'off', 'Premium Access is off by default');
    $prop(Payments::KEY)->delete();
    DB::table('properties')->insert(['key' => Payments::KEY, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop paid access', 'created_at' => now(), 'updated_at' => now(),
        'value' => json_encode(['mode' => 'limited', 'fee' => '12.50', 'currency' => $currency, 'terms' => 'V1', 'hold_minutes' => 30, 'settle_hours' => 24, 'gateways' => [$gateway], 'version' => 3])]);
    $v1 = Payments::read();
    pay_ok($v1['mode'] === 'off' && $v1['version'] === 3 && $v1['gateways'] === [$gateway] && $v1['products'] === [], 'V1 settings read as off with their gateways and revision kept');
    Payments::save($sales, 5, 3, $seats->pools()['premium']['version']);
    // By reference: later steps change $sales and every save starts from the current settings.
    $save = function (array $changes, ?int $cap = 5) use (&$sales, $seats): void {
        Payments::save($changes + $sales, $cap, Payments::read()['version'], $seats->pools()['premium']['version']);
    };
    pay_ok(refused(fn () => $save(['products' => [(int) $loose->id + 100000]])), 'only existing products of a service can be offered');

    /**
     * Paymenter's checkout as Cart::checkout writes it (order, invoice, service, invoice line), as the
     * signed-in customer: the same model events the native checkout fires. The browser test uses the real cart.
     */
    $checkout = function (User $user, array $what, ?object $plan = null) use ($currency, $admin): Invoice {
        $plan ??= $what['plan'];
        Auth::setUser($user);
        try {
            return DB::transaction(function () use ($user, $what, $plan, $currency): Invoice {
                $order = Order::create(['user_id' => $user->id, 'currency_code' => $currency]);
                $invoice = Invoice::create(['user_id' => $user->id, 'due_at' => now()->addDays(7), 'currency_code' => $currency]);
                $price = $plan->type === 'free' ? 0 : 12.50;
                $service = $order->services()->create(['user_id' => $user->id, 'currency_code' => $currency, 'product_id' => $what['product']->id,
                    'plan_id' => $plan->id, 'price' => $price, 'quantity' => 1]);
                $invoice->items()->create(['reference_id' => $service->id, 'reference_type' => Service::class, 'price' => $price, 'quantity' => 1, 'description' => 'IT']);

                return $invoice;
            });
        } finally {
            Auth::setUser($admin);
        }
    };
    $choose = fn (User $user, array $what) => PremiumAccess::choose($user, (int) $what['product']->id) ?? throw new RuntimeException('choice refused');
    $buy = function (User $user, ?array $what = null) use ($checkout, $choose, $plex): Invoice {
        $choose($user, $what ?? $plex);

        return $checkout($user, $what ?? $plex);
    };

    // V2: choice, eligibility, capacity per service, several services, service lifecycle.
    $shopper = $person('shopper');
    pay_ok(refused(fn () => $checkout($shopper, $plex)), 'a premium product cannot be checked out without choosing it on the access page');
    $choose($shopper, $plex);
    pay_ok(refused(fn () => $checkout($shopper, $jelly)), 'another offered product cannot replace the accepted product');
    $save(['terms' => "Changed terms $tag"]);
    $sales['terms'] = "Changed terms $tag";
    pay_ok(refused(fn () => $checkout($shopper, $plex)), 'changed terms refuse a choice made before');
    pay_ok(refused(fn () => $checkout($shopper, ['product' => $loose, 'plan' => $plex['plan']])) && Order::where('user_id', $shopper->id)->doesntExist(),
        'a product that is not on offer stays closed to a customer who is not admitted');
    $choose($shopper, $plex);
    pay_ok(refused(fn () => $checkout($shopper, $plex, $plex['free'])), 'a free plan never buys a place');
    $first = $checkout($shopper, $plex);
    $s = $seat($first->id);
    pay_ok($s !== null && $s->state === 'reserved' && $s->scope === Seats::scope((int) $plex['server']->id) && (int) $s->service_id === (int) Service::where('order_id', Order::where('user_id', $shopper->id)->value('id'))->value('id'),
        'the native checkout reserves a place of the chosen service for exactly its service and invoice');
    pay_ok(json_decode((string) $s->terms, true)['price'] === '12.50', 'the place keeps the invoice line Paymenter wrote');
    pay_ok(refused(fn () => $buy($shopper, $jelly)), 'one service at a time unless several are allowed');
    ExtensionHelper::addPayment($first->id, "ItPay$tag", 12.50, null, "first-$tag");
    pay_ok($seat($first->id)->state === 'active' && $decide($shopper) === 'allow' && $store->forUser((int) $shopper->id, $shopper->email) === 'approved',
        'the confirmed payment opens the shop');
    pay_ok(Service::find($s->service_id)->status !== 'cancelled', 'Paymenter keeps provisioning the paid service');
    pay_ok(refused(fn () => $buy($shopper, $jelly)), 'a customer with one service cannot buy a second while several are not allowed');
    $save(['multiple' => true]);
    $sales['multiple'] = true;
    $second = $buy($shopper, $jelly);
    ExtensionHelper::addPayment($second->id, "ItPay$tag", 12.50, null, "second-$tag");
    pay_ok($seat($second->id)->state === 'active' && DB::table('paywarr_admission_seats')->where('live_identity', Store::key($shopper->email))->count() === 2,
        'with several services allowed a customer holds a place in each');
    $more = $checkout($shopper, $plex);
    pay_ok($seat($more->id) === null, 'more of a service the customer already holds is an ordinary purchase without a new place');
    Service::find($s->service_id)->update(['status' => 'cancelled']);
    (new Payments)->reconcile();
    pay_ok($seat($first->id)->state === 'released' && $seat($first->id)->release_reason === 'service-ended' && $decide($shopper) === 'allow',
        'a cancelled service frees its place; the other service keeps the shop open');
    Service::find($seat($second->id)->service_id)->delete();
    (new Payments)->reconcile();
    pay_ok($seat($second->id)->state === 'released' && $decide($shopper) !== 'allow', 'when the last bought service ends the shop closes again');

    // Capacity per service: a full service refuses inside the checkout; another stays open.
    $save(['capacity' => 'service', 'limits' => [(string) $plex['server']->id => 1, (string) $jelly['server']->id => null]], null);
    $sales['capacity'] = 'service';
    $sales['limits'] = [(string) $plex['server']->id => 1, (string) $jelly['server']->id => null];
    $p1 = $person('plexone');
    $hold1 = $buy($p1);
    $p2 = $person('plextwo');
    pay_ok(refused(fn () => $buy($p2)) && Order::where('user_id', $p2->id)->doesntExist(), 'a full service refuses and rolls the whole checkout back');
    $catalog = PremiumAccess::catalog();
    pay_ok($catalog[(int) $plex['server']->id]['full'] && $catalog[(int) $jelly['server']->id]['free'] === null && Payments::open(), 'the catalog shows the full service and the open one');
    $j2 = $buy($p2, $jelly);
    pay_ok($seat($j2->id)->state === 'reserved', 'another service with room still sells');
    // Ordinary customers are not touched: an admitted customer buys an offered product without a place.
    $ordinaryMember = $person('ordinary');
    $legacy($ordinaryMember);
    $plain = $checkout($ordinaryMember, $plex);
    pay_ok($seat($plain->id) === null, 'a customer admitted by an invitation buys offered products as before, without a place');
    foreach ([$hold1, $j2] as $open) {
        DB::table('paywarr_admission_seats')->where('invoice_id', $open->id)->update(['reserved_until' => time() - 1]);
    }
    (new Payments)->reconcile();
    pay_ok($seat($hold1->id)->release_reason === 'abandoned' && Service::find($seat($hold1->id)->service_id)->status === 'cancelled',
        'an abandoned purchase cancels its unpaid service and frees the place');
    // Revocation ends every bought place.
    $both = $person('both');
    $b1 = $buy($both);
    ExtensionHelper::addPayment($b1->id, "ItPay$tag", 12.50, null, "both1-$tag");
    $b2 = $buy($both, $jelly);
    ExtensionHelper::addPayment($b2->id, "ItPay$tag", 12.50, null, "both2-$tag");
    $seats->release(Store::key($both->email), 'revoked');
    pay_ok($seat($b1->id)->state === 'released' && $seat($b2->id)->state === 'released' && $decide($both) !== 'allow', 'a revocation releases the places of every service');
    $save(['capacity' => 'shared', 'limits' => [], 'multiple' => false], 5);
    $sales = Payments::read();
    unset($sales['version']);

    // Preserved V1 places: a one-time fee on a line without a product settles as before.
    $veteran = $person('v1buyer');
    $v1Invoice = Invoice::create(['user_id' => $veteran->id, 'currency_code' => $currency, 'due_at' => now(), 'status' => 'pending']);
    $v1Invoice->items()->create(['description' => 'Shop access', 'quantity' => 1, 'price' => '12.50']);
    $seats->insert(Store::key($veteran->email), (int) $veteran->id, 'premium', 'reserved', 'payment', time(), ['reserved_until' => time() + 600, 'invoice_id' => $v1Invoice->id,
        'terms' => json_encode(['fee' => '12.50', 'currency' => $currency, 'tax_type' => 'none', 'tax_rate' => '0.00', 'tax' => '0.00', 'total' => '12.50', 'user_id' => (int) $veteran->id,
            'identity' => Store::key($veteran->email), 'terms_hash' => hash('sha256', 'V1'), 'validity_days' => 30, 'gateways' => [$gateway], 'settings_version' => 3, 'terms' => 'V1', 'settle_until' => time() + 3600])]);
    ExtensionHelper::addPayment($v1Invoice->id, "ItPay$tag", 12.50, null, "v1-$tag");
    pay_ok($seat($v1Invoice->id)->state === 'active' && $seat($v1Invoice->id)->expires_at !== null && $decide($veteran) === 'allow', 'an open V1 fee payment is still granted with its own validity after the upgrade');

    $paid = function (int $invoiceId, string $ref) use ($tag): void {
        ExtensionHelper::addPayment($invoiceId, "ItPay$tag", 12.50, null, "$ref-$tag");
    };

    // 1. Consumed money never becomes a "late" payment again.
    $finite = $person('finite');
    $invoice = $buy($finite);
    $paid($invoice->id, 'finite');
    pay_ok($seat($invoice->id)->state === 'active' && $decide($finite) === 'allow', 'a finite paid grant is active');
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['expires_at' => time() - 1]);
    (new Payments)->reconcile();
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'released' && $seat($invoice->id)->release_reason === 'expired', 'an expired paid grant stays released over two reconciles (no false review)');
    pay_ok($reviews($invoice->id) === 0 && $decide($finite) !== 'allow', 'no review is opened for consumed money and access stays ended');
    pay_ok(refused(fn () => (new Payments)->resolve((int) $seat($invoice->id)->id, 'grant')), 'consumed money cannot be granted again');
    $renewal = $buy($finite);
    pay_ok($renewal->id !== $invoice->id, 'access again needs a new purchase on a new invoice');
    DB::table('paywarr_admission_seats')->where('invoice_id', $renewal->id)->update(['reserved_until' => time() - 1]);

    $revoked = $person('revoked');
    $invoice = $buy($revoked);
    $paid($invoice->id, 'revoked');
    $seats->release(Store::key($revoked->email), 'staff');
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'released' && $reviews($invoice->id) === 0, 'a manually released paid grant stays closed');

    $refunded = $person('refunded');
    $invoice = $buy($refunded);
    $paid($invoice->id, 'refunded');
    (new Payments)->resolve((int) $seat($invoice->id)->id, 'refund');
    (new Payments)->reconcile();
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'released' && $reviews($invoice->id) === 0 && $decide($refunded) !== 'allow',
        'a refund recorded by staff stays closed although the gateway still reports the payment');

    $late = $person('late');
    $invoice = $buy($late);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['reserved_until' => time() - 1]);
    (new Payments)->reconcile();
    $paid($invoice->id, 'late');
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'review' && $reviews($invoice->id) === 1, 'a genuine late payment on a never-granted invoice reaches review exactly once');
    (new Payments)->resolve((int) $seat($invoice->id)->id, 'refunded');
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'released' && $reviews($invoice->id) === 1, 'a resolved late payment stays closed');

    // Cancellation frees a place, not the duty to review a late provider settlement.
    $cancelled = $person('cancelled');
    $cancelledInvoice = $buy($cancelled);
    $cancelledInvoice->update(['status' => 'cancelled']);
    (new Payments)->reconcile();
    pay_ok($seat($cancelledInvoice->id)->state === 'released' && $seat($cancelledInvoice->id)->resolved_at === null,
        'a cancelled never-granted invoice releases capacity but can still receive late money');
    $paid($cancelledInvoice->id, 'cancelled-late');
    (new Payments)->reconcile();
    pay_ok($seat($cancelledInvoice->id)->state === 'review' && $reviews($cancelledInvoice->id) === 1 && $decide($cancelled) !== 'allow',
        'a provider payment after cancellation reaches review exactly once');
    $version = (int) $seat($cancelledInvoice->id)->version;
    pay_ok(refused(fn () => (new Payments)->resolve((int) $seat($cancelledInvoice->id)->id, 'refunded', $version - 1)),
        'a stale payment-review action cannot close the attempt');
    (new Payments)->resolve((int) $seat($cancelledInvoice->id)->id, 'refunded', $version);
    (new Payments)->reconcile();
    pay_ok($seat($cancelledInvoice->id)->state === 'released' && $reviews($cancelledInvoice->id) === 1, 'a resolved cancellation stays closed');

    // 2. Premium holds count until reconciled; money after the hard deadline is never a silent grant.
    DB::table('paywarr_admission_seats')->where('pool', 'premium')->whereIn('state', ['reserved', 'active'])
        ->update(['state' => 'released', 'live_identity' => null, 'release_reason' => 'test', 'released_at' => time(), 'granted_at' => time()]);
    $pool = $seats->pools()['premium'];
    DB::table('paywarr_admission_pools')->where('pool', 'premium')->update(['capacity' => 1]);
    $holder = $person('holder');
    $invoice = $buy($holder);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['reserved_until' => time() - 1]);
    pay_ok($seats->available('premium') === 0 && !Payments::open(), 'an overdue, unreconciled premium hold still counts (no free place shown that cannot be allocated)');
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['created_at' => now()->subDays(3),
        'terms' => json_encode(['settle_until' => time() - 1] + json_decode((string) $seat($invoice->id)->terms, true))]);
    $paid($invoice->id, 'deadline');
    pay_ok($seat($invoice->id)->state === 'review' && $decide($holder) !== 'allow', 'a callback after the settlement deadline, before the scheduler, goes to review');
    pay_ok($seats->available('premium') === 1, 'the reviewed payment frees its place; the count matches what can be allocated');
    // The last place: a paid review against a fresh hold. Exactly one of them gets it.
    $racer = $person('racer');
    $hold = $buy($racer);
    pay_ok(refused(fn () => (new Payments)->resolve((int) $seat($invoice->id)->id, 'grant')), 'staff cannot grant a reviewed payment into a place another attempt holds');
    DB::table('paywarr_admission_seats')->where('invoice_id', $hold->id)->update(['reserved_until' => time() - 1]);
    ExtensionHelper::addPayment($hold->id, "ItPay$tag", 1.00, null, "proc-$tag", \App\Enums\InvoiceTransactionStatus::Processing);
    (new Payments)->reconcile();
    pay_ok($seat($hold->id)->state === 'reserved' && $seats->available('premium') === 0, 'a processing payment keeps its hold within the settlement window');
    $terms = json_decode((string) $seat($hold->id)->terms, true);
    pay_ok((int) $seat($hold->id)->reserved_until <= (int) $terms['settle_until'], 'a hold is never extended beyond the settlement window');
    // Provider observations precede the native succeeded transaction. Use real
    // gateway migrations but synthetic local records; no network or credit.
    DB::table('paywarr_admission_pools')->where('pool', 'premium')->update(['capacity' => 5]);
    foreach (['btc', 'xmr'] as $network) {
        $customer = $person('hold-' . $network);
        $cryptoInvoice = $buy($customer);
        $id = (int) $cryptoInvoice->id;
        $common = ['invoice_id' => $id, 'gateway_id' => $gateway, 'order_id' => bin2hex(random_bytes(16)),
            'currency' => $currency, 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()];
        if ($network === 'btc') {
            $table = 'paywarr_btcpay_attempts';
            DB::table($table)->insert($common + ['environment' => 'live', 'store_id' => 'fixture-store',
                'server_url' => 'https://btc.example', 'price' => '12.50', 'provider_id' => 'fixture-' . $tag,
                'observation_json' => json_encode(['first_received_at' => time(), 'payments' => [['confirmations' => 0]]])]);
        } else {
            $table = 'paywarr_monero_live_attempts';
            DB::table($table)->insert(array_replace($common, ['network' => 'mainnet', 'endpoint' => 'https://xmr.example',
                'wallet_identity' => str_repeat('a', 64), 'created_height' => 100, 'fiat_price' => '12.50',
                'fiat_rate' => '100', 'rate_at' => time(), 'atomic_amount' => 125000000000,
                'expires_at' => time() + 1800, 'state' => 'confirming',
                'first_seen_at' => time(), 'observed_tx_hash' => str_repeat('b', 64)]));
        }
        DB::table('paywarr_admission_seats')->where('invoice_id', $id)->update(['reserved_until' => time() - 1]);
        pay_ok(!$cryptoInvoice->transactions()->exists(), "$network fixture has no native payment");
        $seats->allocate('premium', fn () => (new Payments)->expireHolds(time()));
        pay_ok($seat($id)->state === 'reserved' && $cryptoInvoice->fresh()->status === 'pending',
            "$network observed funds survive allocation cleanup");
        pay_ok((new Payments)->settle($id) === 'reserved' && $decide($customer) !== 'allow',
            "$network observed funds extend the hold without granting access");
        $deadline = (int) json_decode((string) $seat($id)->terms, true)['settle_until'];
        pay_ok((int) $seat($id)->reserved_until > time() && (int) $seat($id)->reserved_until <= $deadline,
            "$network extension stays within the hard deadline");
        pay_ok((new Payments)->settle($id, $deadline + 1) === 'review' && $cryptoInvoice->fresh()->status === 'pending'
            && $decide($customer) !== 'allow', "$network past deadline goes to review without cancelling or granting");
        DB::table($table)->where('invoice_id', $id)->delete();
    }

    // A created checkout without money is not a receipt. A later observation
    // must not silently grant a place that has already been released.
    $lateCustomer = $person('late-btc');
    $lateInvoice = $buy($lateCustomer);
    DB::table('paywarr_btcpay_attempts')->insert(['invoice_id' => $lateInvoice->id, 'gateway_id' => $gateway,
        'order_id' => bin2hex(random_bytes(16)), 'currency' => $currency, 'state' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        'environment' => 'live', 'store_id' => 'fixture-store', 'server_url' => 'https://btc.example',
        'price' => '12.50', 'provider_id' => 'late-' . $tag, 'observation_json' => json_encode(['payments' => []])]);
    DB::table('paywarr_admission_seats')->where('invoice_id', $lateInvoice->id)->update(['reserved_until' => time() - 1]);
    pay_ok((new Payments)->settle((int) $lateInvoice->id) === 'released' && $lateInvoice->fresh()->status === 'cancelled',
        'an empty crypto checkout does not keep a place');
    DB::table('paywarr_btcpay_attempts')->where('invoice_id', $lateInvoice->id)
        ->update(['observation_json' => json_encode(['first_received_at' => time(), 'payments' => [['confirmations' => 0]]])]);
    pay_ok((new Payments)->settle((int) $lateInvoice->id) === 'review' && $decide($lateCustomer) !== 'allow',
        'late crypto observation after cancellation is reviewed without granting');
    DB::table('paywarr_btcpay_attempts')->where('invoice_id', $lateInvoice->id)->delete();

    // 3. Only the offer's gateways, before money moves; staff-entered money is never proof.
    $other = DB::table('extensions')->insertGetId(['name' => "IT other $tag", 'extension' => "ItOther$tag", 'type' => 'gateway',
        'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $gatewayIds[] = $other;
    $chooser = $person('chooser');
    $attempt = Invoice::find($buy($chooser)->id);
    pay_ok(Payments::paymentRefusal($attempt, 'credit') !== null, 'account credit is refused before payment');
    pay_ok(Payments::paymentRefusal($attempt, "gateway-$other") !== null, 'a gateway outside the offer is refused before payment');
    pay_ok(Payments::paymentRefusal($attempt, "gateway-$gateway") === null, 'the offer\'s gateway may pay');
    pay_ok(Payments::paymentRefusal($attempt, 'saved-method-of-someone-else') !== null, 'an unknown saved method is refused');
    // The native pay call itself (Paymenter's Livewire invoice page): a gateway outside the offer never starts a payment.
    Auth::setUser($chooser);
    $component = \Livewire\Livewire::actingAs($chooser)->test(\App\Livewire\Invoices\Show::class, ['invoice' => $attempt]);
    $component->set('selectedMethod', "gateway-$other")->call('processPayment');
    $component->set('selectedMethod', 'credit')->call('processPayment');
    pay_ok(DB::table('invoice_transactions')->where('invoice_id', $attempt->id)->doesntExist() && $seat($attempt->id)->state === 'reserved',
        'the native pay dialog refuses another gateway and credit before any payment starts');
    Auth::setUser($admin);
    $ordinary = Invoice::create(['user_id' => $chooser->id, 'currency_code' => $currency, 'due_at' => now(), 'status' => 'pending']);
    pay_ok(Payments::paymentRefusal($ordinary, 'credit') === null && Payments::paymentRefusal($ordinary, "gateway-$other") === null, 'ordinary invoices are not touched');
    pay_ok(!Payments::markManual((int) $attempt->id, $chooser, false) && !Payments::markManual((int) $attempt->id, $admin, true), 'customers and console work are not staff entries');
    pay_ok(Payments::markManual((int) $attempt->id, $admin, false), 'a transaction saved by staff in the admin panel marks the attempt');
    $paid($attempt->id, 'manual');
    pay_ok($seat($attempt->id)->state === 'review' && $decide($chooser) !== 'allow', 'money on a staff-marked attempt goes to review');
    // Exercise the real model observer, not just markManual() in isolation. Simulate
    // Paymenter's non-console admin request; no outer DB transaction protects event ordering.
    $manualBuyer = $person('manual-web');
    $manualInvoice = $buy($manualBuyer);
    $consoleFlag = new ReflectionProperty(app(), 'isRunningInConsole');
    $oldConsole = $consoleFlag->getValue(app());
    try {
        $consoleFlag->setValue(app(), false);
        Auth::setUser($admin);
        \App\Models\InvoiceTransaction::create(['invoice_id' => $manualInvoice->id, 'gateway_id' => $gateway,
            'amount' => 12.50, 'transaction_id' => "manual-web-$tag", 'status' => \App\Enums\InvoiceTransactionStatus::Succeeded]);
    } finally {
        $consoleFlag->setValue(app(), $oldConsole);
    }
    pay_ok($seat($manualInvoice->id)->manual_at !== null && $seat($manualInvoice->id)->state === 'review'
        && $decide($manualBuyer) !== 'allow' && $store->forUser((int) $manualBuyer->id, $manualBuyer->email) !== 'approved',
        'a real staff model write cannot grant admission before the manual marker is set');
    $plain = $person('plain');
    $attempt = Invoice::find($buy($plain)->id);
    ExtensionHelper::addPayment($attempt->id, "ItPay$tag", 12.50, null, null);
    pay_ok($seat($attempt->id)->state === 'review', 'a payment without a provider reference is not proof');
    DB::table('paywarr_admission_seats')->where('invoice_id', $attempt->id)->update(['state' => 'released', 'resolved_at' => time(), 'live_identity' => null]);
    pay_ok(Payments::paymentRefusal(Invoice::find($attempt->id), "gateway-$gateway") !== null, 'a closed attempt cannot be paid');

    // 1b. A grant whose money changes afterwards pauses for a person.
    $edited = $person('edited');
    $invoice = $buy($edited);
    $paid($invoice->id, 'edited');
    ExtensionHelper::addPayment($invoice->id, "ItPay$tag", 5.00, null, "extra-$tag");
    pay_ok($seat($invoice->id)->state === 'review' && $decide($edited) !== 'allow', 'an excess settlement on a grant goes to review and pauses access');
    (new Payments)->resolve((int) $seat($invoice->id)->id, 'grant');
    pay_ok($decide($edited) === 'allow' && $seat($invoice->id)->granted_at !== null, 'staff can accept the paused grant as it was');
    (new Payments)->reconcile();
    pay_ok($seat($invoice->id)->state === 'active', 'an accepted grant is not reopened by the next reconcile');

    // 5. Exact places, stale forms, used codes, the purchase boundary, missing invoices, the first limit.
    $member = $person('member');
    $legacy($member);
    $seats->grant('ordinary', Store::key($member->email), (int) $member->id, 'test', time());
    $old = $seats->live(Store::key($member->email));
    $seats->releaseExact((int) $old->id, (int) $old->version);
    $record = $store->find($member->email);
    $store->maintain($member->email, $record['version'], 'renew');
    pay_ok(refused(fn () => $seats->releaseExact((int) $old->id, (int) $old->version)) && $decide($member) === 'allow', 'a stale release of an old place does not touch the new grant');
    pay_ok(refused(fn () => $store->maintain($member->email, $record['version'], 'release')), 'a stale release form is refused');
    $record = $store->find($member->email);
    $store->maintain($member->email, $record['version'], 'release');
    pay_ok(refused(fn () => $store->maintain($member->email, $record['version'], 'renew')), 'a stale renew form is refused');
    $premiumMember = $person('premiummember');
    $invoice = $buy($premiumMember);
    $paid($invoice->id, 'pm');
    $s = $seat($invoice->id);
    $seats->releaseExact((int) $s->id, (int) $s->version);
    $record = $store->find($premiumMember->email);
    $store->maintain($premiumMember->email, $record['version'], 'renew');
    pay_ok($seats->live(Store::key($premiumMember->email))->pool === 'premium', 'renewing a paid customer keeps them in the premium pool');

    $invited = $person('invited');
    $token = bin2hex(random_bytes(32));
    $record = Flow::invite('invite', null, $invited->email, (int) $admin->id, $token, time(), time() + 3600);
    $store->create($record) || throw new RuntimeException('invite');
    $seats->reserveInvitation(Store::key($invited->email), time() + 3600, time());
    $seats->release(Store::key($invited->email), 'test');
    Auth::setUser($invited);
    pay_ok(!(new AdmissionOnboarding($store))->redeem($token), 'a code whose place was released does not take a new place');
    Auth::setUser($admin);

    // The purchase boundary: a checkout that passed the admission check and a staff release never both commit.
    $GLOBALS['itCurrency'] = $currency;
    AdmissionGuard::register();
    $buyer = $person('boundary');
    $legacy($buyer);
    $seats->grant('ordinary', Store::key($buyer->email), (int) $buyer->id, 'test', time());
    $target = $seats->live(Store::key($buyer->email));
    config(['database.connections.it_release' => config('database.connections.' . config('database.default'))]);
    $conn = DB::connection('it_release');
    DB::connection()->getDriverName() === 'sqlite' ? $conn->getPdo()->exec('PRAGMA busy_timeout = 300') : $conn->statement('SET SESSION innodb_lock_wait_timeout = 1');
    $bought = $released = false;
    Auth::setUser($buyer);
    DB::beginTransaction();
    try {
        AdmissionGuard::check((int) $buyer->id, AdmissionGuard::ORDER);
        try {
            Auth::setUser($admin);
            (new Seats('it_release'))->releaseExact((int) $target->id, (int) $target->version);
            $released = true;
        } catch (Throwable) {
            DB::disconnect('it_release');
        }
        Auth::setUser($buyer);
        Order::create(['user_id' => $buyer->id, 'currency_code' => $currency]);
        DB::commit();
        $bought = true;
    } catch (Throwable) {
        DB::rollBack();
    }
    DB::disconnect('it_release');
    Auth::setUser($admin);
    pay_ok(!($bought && $released) && ($bought || $released), 'a purchase and a release of the same account never both commit across the check');
    Order::where('user_id', $buyer->id)->delete();

    $gone = $person('gone');
    $missing = $buy($gone);
    $next = $person('next');
    $follow = $buy($next);
    DB::table('invoice_items')->where('invoice_id', $missing->id)->delete();
    DB::table('invoices')->where('id', $missing->id)->delete();
    DB::table('paywarr_admission_seats')->where('invoice_id', $follow->id)->update(['reserved_until' => time() - 1]);
    pay_ok((new Payments)->reconcile() === 0, 'reconcile survives a deleted native invoice');
    pay_ok($seat($missing->id)->release_reason === 'invoice-missing' && $seat($follow->id)->release_reason === 'abandoned', 'the missing invoice closes its attempt and the next attempt is still reconciled');

    // Upgrade: the first limit counts every existing customer before it refuses anyone.
    DB::table('paywarr_admission_seats')->delete();
    $prop(Seats::BACKFILLED)->delete();
    $veterans = [$person('vet1'), $person('vet2')];
    foreach ($veterans as $veteran) {
        $legacy($veteran);
    }
    $seats->configure('ordinary', 1, null, $seats->pools()['ordinary']['version']);
    pay_ok($seats->available('ordinary') === 0 && array_sum($seats->occupancy('ordinary')) >= 2, 'the first limit is enforced only after existing customers were counted');
    pay_ok($decide($veterans[0]) === 'allow' && $decide($veterans[1]) === 'allow', 'existing customers keep access under the first limit');
} finally {
    Auth::forgetUser();
    $ids = array_map(fn ($u) => $u->id, $users);
    $invoices = DB::table('invoices')->whereIn('user_id', $ids)->pluck('id');
    foreach (['paywarr_btcpay_attempts', 'paywarr_monero_live_attempts'] as $table) {
        DB::table($table)->whereIn('invoice_id', $invoices)->delete();
    }
    DB::table('invoice_transactions')->whereIn('invoice_id', $invoices)->delete();
    DB::table('invoice_items')->whereIn('invoice_id', $invoices)->delete();
    if (DB::getSchemaBuilder()->hasTable('invoice_snapshots')) {
        DB::table('invoice_snapshots')->whereIn('invoice_id', $invoices)->delete();
    }
    DB::table('invoices')->whereIn('id', $invoices)->delete();
    DB::table('paywarr_admission_seats')->delete();
    DB::table('paywarr_admission_pools')->update(['capacity' => null, 'validity_days' => null]);
    DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->whereIn('key', [Payments::KEY, Store::MODE_KEY])->delete();
    foreach ($users as $user) {
        $prop(Store::key($user->email))->delete();
        $prop(Store::userKey((int) $user->id))->delete();
        $user->delete();
    }
    $services = DB::table('services')->whereIn('user_id', $ids)->pluck('id');
    DB::table('services')->whereIn('id', $services)->delete();
    DB::table('orders')->whereIn('user_id', $ids)->delete();
    DB::table('properties')->where('model_type', 'paywarr')->where('key', 'like', PremiumAccess::CHOICE . '%')->delete();
    foreach (array_reverse($made['products']) as $product) {
        DB::table('prices')->whereIn('plan_id', $product->plans()->pluck('id'))->delete();
        $product->plans()->delete();
        $product->delete();
    }
    foreach ($made['servers'] as $server) {
        $server->delete();
    }
    $made['category']?->delete();
    DB::table('extensions')->whereIn('id', $gatewayIds)->delete();
    $prop(Seats::BACKFILLED)->delete();
}
echo "ADMISSION-PAYMENTS-INTEGRATION-OK\n";
