<?php

declare(strict_types=1);

// Paid shop access: terminal payment states and the premium capacity invariant
// (review of #153). Real Paymenter invoices and payments on SQLite and MariaDB.

use App\Helpers\ExtensionHelper;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionPayments as Payments;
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
    $buy = fn (User $user) => (new Payments)->start($user, '12.50', 'Shop access');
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

    // 2. Premium holds count until reconciled; money after the hard deadline is never a silent grant.
    DB::table('paywarr_admission_seats')->where('pool', 'premium')->whereIn('state', ['reserved', 'active'])
        ->update(['state' => 'released', 'live_identity' => null, 'release_reason' => 'test', 'released_at' => time(), 'granted_at' => time()]);
    $pool = $seats->pools()['premium'];
    DB::table('paywarr_admission_pools')->where('pool', 'premium')->update(['capacity' => 1]);
    $holder = $person('holder');
    $invoice = $buy($holder);
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['reserved_until' => time() - 1]);
    pay_ok($seats->available('premium') === 0 && !Payments::open(), 'an overdue, unreconciled premium hold still counts (no free place shown that cannot be allocated)');
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->update(['created_at' => now()->subDays(3)]);
    $paid($invoice->id, 'deadline');
    pay_ok($seat($invoice->id)->state === 'review' && $decide($holder) !== 'allow', 'a callback after the settlement deadline, before the scheduler, goes to review');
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
}
echo "ADMISSION-PAYMENTS-INTEGRATION-OK\n";
