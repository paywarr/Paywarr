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
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionGuard;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionOnboarding;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionPayments as Payments;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\OfferChanged;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionSeats as Seats;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\StorefrontAccess;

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
$extra = ['currency' => null, 'tax' => null];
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
    $sales = ['mode' => 'limited', 'fee' => '12.50', 'currency' => $currency, 'tax' => 'none', 'terms' => "Terms $tag",
        'hold_minutes' => 30, 'settle_hours' => 24, 'gateways' => [$gateway]];
    Payments::save($sales, 5, 30, 0, $seats->pools()['premium']['version']);
    $buy = fn (User $user) => (new Payments)->start($user, Payments::offer($user), 'Shop access');
    $save = fn (array $changes, ?int $cap = 5, ?int $days = 30) => Payments::save($changes + $sales, $cap, $days, Payments::read()['version'], $seats->pools()['premium']['version']);

    // 4b. Native tax parity: Paymenter's tax rules, the same on the offer and the native invoice (first: Paymenter caches the rate per request).
    $taxed = $person('taxed');
    $extra['tax'] = DB::table('tax_rates')->insertGetId(['name' => "IT VAT $tag", 'rate' => 25, 'country' => 'all', 'created_at' => now(), 'updated_at' => now()]);
    config(['settings.tax_enabled' => true, 'settings.tax_type' => 'exclusive']);
    $offer = Payments::offer($taxed);
    pay_ok($offer['tax_rate'] === '25.00' && $offer['tax'] === '3.13' && $offer['total'] === '15.63', 'the offer applies Paymenter\'s exclusive tax to the fee');
    $invoice = $buy($taxed);
    pay_ok((string) $invoice->items()->value('price') === '15.63' || (float) $invoice->items()->value('price') === 15.63, 'the native invoice charges the offered total');
    pay_ok(number_format((float) Invoice::find($invoice->id)->formattedTotal->tax, 2, '.', '') === $offer['tax'], 'the native invoice shows the same tax as the offer');
    config(['settings.tax_type' => 'inclusive']);
    $inclusive = Payments::quote($taxed, Payments::read());
    pay_ok($inclusive['total'] === '12.50' && $inclusive['tax'] === '2.50', 'inclusive tax is part of the fee, as for native prices');
    config(['settings.tax_enabled' => false]);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['reserved_until' => time() - 1]);
    (new Payments)->reconcile();

    // 4a. What was shown is what can be invoiced.
    $shopper = $person('shopper');
    $shown = Payments::offer($shopper);
    $save(['terms' => "Changed terms $tag"]);
    pay_ok(refused(fn () => (new Payments)->start($shopper, $shown, 'Shop access')), 'changed terms refuse an offer shown before');
    $shown = Payments::offer($shopper);
    $save([], 5, 60);
    pay_ok(refused(fn () => (new Payments)->start($shopper, $shown, 'Shop access')), 'a changed validity refuses the old offer');
    $extra['currency'] = 'XT' . strtoupper(substr($tag, 0, 1));
    DB::table('currencies')->insert(['code' => $extra['currency'], 'name' => 'IT currency', 'prefix' => '', 'suffix' => '', 'format' => '1,000.00']);
    $shown = Payments::offer($shopper);
    $save(['currency' => $extra['currency']]);
    try {
        (new Payments)->start($shopper, $shown, 'Shop access');
        $why = null;
    } catch (Throwable $e) {
        $why = $e;
    }
    pay_ok($why instanceof OfferChanged, 'the same amount in another currency refuses the old offer');
    $save(['currency' => $currency]);
    $shown = Payments::offer($shopper);
    pay_ok(refused(fn () => (new Payments)->start($shopper, ['total' => '1.00'] + $shown, 'Shop access')), 'a tampered offer refuses');
    pay_ok(refused(fn () => (new Payments)->start($shopper, ['until' => time() - 1] + $shown, 'Shop access')), 'an expired offer refuses');
    $inFlight = (new Payments)->start($shopper, $shown, 'Shop access');
    $save(['mode' => 'off']);
    pay_ok((new Payments)->start($shopper, $shown, 'Shop access')->id === $inFlight->id, 'an attempt in flight stays resumable after the offer changed');
    $late = $person('afteroff');
    pay_ok(refused(fn () => (new Payments)->start($late, $shown, 'Shop access')) && refused(fn () => (new Payments)->start($late, Payments::offer($late), 'Shop access')),
        'with sales off nothing new is invoiced');
    $save(['mode' => 'limited']);
    DB::table('paywarr_admission_seats')->where('invoice_id', $inFlight->id)->update(['reserved_until' => time() - 1]);
    (new Payments)->reconcile();
    $sales = Payments::read();
    unset($sales['version']);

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
    pay_ok($renewal->id !== $invoice->id, 'access again needs a new fee on a new invoice');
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
    DB::table('paywarr_admission_pools')->where('pool', 'premium')->update(['capacity' => 5]);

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
    DB::table('extensions')->whereIn('id', $gatewayIds)->delete();
    $prop(Seats::BACKFILLED)->delete();
    config(['settings.tax_enabled' => false]);
    if ($extra['tax']) {
        DB::table('tax_rates')->where('id', $extra['tax'])->delete();
    }
    if ($extra['currency']) {
        DB::table('currencies')->where('code', $extra['currency'])->delete();
    }
}
echo "ADMISSION-PAYMENTS-INTEGRATION-OK\n";
