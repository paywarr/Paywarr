<?php

declare(strict_types=1);

// Shop admission capacity and paid admission (issue #151) on the real
// Paymenter database (SQLite or MariaDB) with this checkout's Paywarr and
// Paymenter's own invoices and payments. Cleans up its fixture.

use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionActions;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionOnboarding;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionPayments as Payments;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionRegistration;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionSeats as Seats;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionSettings;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionStore as Store;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionWorkflow as Flow;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\PoolFull;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\StorefrontAccess;

function seat_ok(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
    echo "  ok    $what\n";
}

function refused(callable $fn): bool
{
    try {
        $fn();

        return false;
    } catch (Throwable) {
        return true;
    }
}

Payments::register();
$tag = bin2hex(random_bytes(4));
$store = new Store;
$seats = new Seats;
$prop = fn (string $key) => DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key);
$setMode = function (string $mode) use ($prop): void {
    $prop(Store::MODE_KEY)->delete();
    DB::table('properties')->insert(['key' => Store::MODE_KEY, 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop admission mode',
        'value' => json_encode($mode), 'created_at' => now(), 'updated_at' => now()]);
};
$pool = fn (string $name, ?int $capacity, ?int $days = null) => DB::table('paywarr_admission_pools')->where('pool', $name)
    ->update(['capacity' => $capacity, 'validity_days' => $days]);
$users = [];
$person = function (string $name, bool $verified = true, ?int $role = null) use ($tag, &$users): User {
    return $users[] = User::forceCreate(['first_name' => 'IT', 'last_name' => $name, 'email' => "seat-$name-$tag@example.com",
        'password' => bcrypt(bin2hex(random_bytes(16))), 'role_id' => $role, 'email_verified_at' => $verified ? now() : null]);
};
// An account approved before capacity existed: a record and binding, no seat.
$legacy = function (User $user) use ($store): void {
    $token = bin2hex(random_bytes(32));
    $at = time() - 86400;
    $invited = Flow::invite('application', null, $user->email, 1, $token, $at, $at + 3600);
    $store->create($invited) || throw new RuntimeException('invite');
    $store->replace($invited, Flow::redeem($invited, $user->email, (int) $user->id, true, $token, $at)) || throw new RuntimeException('redeem');
};
$decide = fn (User $user) => (new StorefrontAccess($store))->decide($user->fresh());
$live = fn (User|string $who) => $seats->live(Store::key($who instanceof User ? $who->email : $who));
$created = ['gateway' => null, 'currency' => null];

try {
    seat_ok(DB::table('paywarr_admission_pools')->whereNull('capacity')->count() === 2, 'the migration seeds both pools unlimited (no capacity by default)');
    seat_ok(Payments::read()['mode'] === 'off', 'paid access is off by default');
    // A clean slate for the one-time backfill (earlier fixtures may have allocated).
    DB::table('paywarr_admission_seats')->delete();
    $prop(Seats::BACKFILLED)->delete();
    $setMode('application');

    // Migration of existing customers: approved accounts and open invitations keep their place.
    $old = [$person('old1'), $person('old2'), $person('old3')];
    foreach ($old as $user) {
        $legacy($user);
    }
    $openInvite = "seat-open-$tag@example.com";
    $store->create(Flow::invite('application', null, $openInvite, 1, bin2hex(random_bytes(32)), time(), time() + 3600)) || throw new RuntimeException('open invite');
    seat_ok($decide($old[0]) === 'allow', 'an approved customer with no seat yet keeps access before any allocation');
    $pool('ordinary', 1);
    $seats->allocate('ordinary', fn () => null, null, false);
    seat_ok(DB::table('paywarr_admission_seats')->where('source', 'grandfathered')->where('state', 'active')->count() >= 3,
        'the backfill gives every approved customer an active ordinary seat, even above a lower limit');
    seat_ok($live($openInvite)?->state === 'reserved', 'an open invitation keeps a reserved ordinary seat');
    $backfilled = DB::table('paywarr_admission_seats')->where('source', 'grandfathered')->count();
    seat_ok($seats->allocate('ordinary', fn () => null, null, false) === null && DB::table('paywarr_admission_seats')->where('source', 'grandfathered')->count() === $backfilled,
        'the backfill runs once (idempotent)');
    foreach ($old as $user) {
        seat_ok($decide($user) === 'allow', 'a retained customer stays approved over a lowered limit (#' . $user->id . ')');
    }
    seat_ok($seats->available('ordinary') === 0 && !$seats->hasRoom('ordinary'), 'a limit below the occupancy only stops new seats');

    // Full ordinary pool: the application form closes, invitations are refused.
    $form = DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', 'shop_admission:form');
    $form->delete();
    DB::table('properties')->insert(['key' => 'shop_admission:form', 'model_type' => 'paywarr', 'model_id' => 0, 'name' => 'Shop admission form',
        'value' => json_encode(['open' => true, 'questions' => [], 'version' => 1]), 'created_at' => now(), 'updated_at' => now()]);
    seat_ok(refused(fn () => AdmissionSettings::submit("seat-applicant-$tag@example.com", [], 1)), 'a full ordinary pool refuses a new application (stale form or direct POST)');
    $pool('ordinary', null);
    AdmissionSettings::submit("seat-applicant-$tag@example.com", [], 1);
    seat_ok($store->find("seat-applicant-$tag@example.com")['state'] === 'pending', 'with room the application goes through as pending (not a seat)');
    seat_ok($live("seat-applicant-$tag@example.com") === null, 'a pending application holds no seat');
    $pool('ordinary', 0);
    seat_ok($store->find("seat-applicant-$tag@example.com")['state'] === 'pending' && $store->pendingCount() >= 1, 'a pending application stays visible for review when the pool is full');

    // Staff decisions use the same pool.
    $admin = $person('admin', true, 1);
    Auth::setUser($admin);
    seat_ok(refused(fn () => AdmissionActions::decide('approve', "seat-applicant-$tag@example.com", 1, 7)), 'approving into a full pool is refused');
    seat_ok($store->find("seat-applicant-$tag@example.com")['state'] === 'pending', 'and the application stays pending');
    $pool('ordinary', array_sum($seats->occupancy('ordinary')) + 1);
    AdmissionActions::decide('approve', "seat-applicant-$tag@example.com", 1, 7);
    $first = $live("seat-applicant-$tag@example.com");
    seat_ok($first?->state === 'reserved' && $first->pool === 'ordinary', 'approval reserves an ordinary seat');
    $record = $store->find("seat-applicant-$tag@example.com");
    AdmissionActions::decide('resend', "seat-applicant-$tag@example.com", $record['version'], 7);
    seat_ok(DB::table('paywarr_admission_seats')->where('identity', Store::key("seat-applicant-$tag@example.com"))->count() === 1, 'a re-sent code keeps the same seat (no double count)');
    seat_ok(refused(fn () => AdmissionActions::decide('invite', "seat-direct-$tag@example.com", null, 7)), 'a direct invitation into a full pool is refused');
    $record = $store->find("seat-applicant-$tag@example.com");
    AdmissionActions::decide('revoke', "seat-applicant-$tag@example.com", $record['version'], 7);
    seat_ok($live("seat-applicant-$tag@example.com") === null, 'revoking an unused invitation releases its seat');
    AdmissionActions::decide('invite', "seat-direct-$tag@example.com", null, 7);
    seat_ok($live("seat-direct-$tag@example.com")?->source === 'invitation', 'the freed seat takes a direct invitation');

    // Redemption converts the reserved seat; ordinary validity applies; expiry ends access without touching anything else.
    $pool('ordinary', null, 30);
    $redeemer = $person('redeemer');
    $token = bin2hex(random_bytes(32));
    $invited = Flow::invite('application', null, $redeemer->email, (int) $admin->id, $token, time(), time() + 3600);
    $store->create($invited) || throw new RuntimeException('invite redeemer');
    $seats->reserveInvitation(Store::key($redeemer->email), time() + 3600, time());
    Auth::setUser($redeemer);
    seat_ok((new AdmissionOnboarding($store))->redeem($token), 'a customer redeems the invitation');
    $grant = $live($redeemer);
    seat_ok($grant?->state === 'active' && (int) $grant->user_id === $redeemer->id && (int) $grant->expires_at > time() + 29 * 86400, 'the seat becomes an active grant with the configured validity');
    DB::table('paywarr_admission_seats')->where('id', $grant->id)->update(['expires_at' => time() - 1]);
    seat_ok($decide($redeemer) === 'denied', 'an expired grant is refused on the next guarded request, before any reconcile');
    seat_ok($seats->occupancy('ordinary')['active'] === DB::table('paywarr_admission_seats')->where('pool', 'ordinary')->where('state', 'active')->count() - 1, 'counts exclude an expired grant');
    (new Payments)->reconcile();
    seat_ok(DB::table('paywarr_admission_seats')->where('id', $grant->id)->value('release_reason') === 'expired', 'reconcile releases it, audited as expired');
    seat_ok($store->forUser((int) $redeemer->id, $redeemer->email) === 'approved', 'expiry keeps the decision: no revocation of services, invoices or support');
    Auth::setUser($admin);
    $record = $store->find($redeemer->email);
    $store->maintain($redeemer->email, $record['version'], 'renew');
    seat_ok($decide($redeemer) === 'allow', 'staff renew an expired grant with a new seat');
    $record = $store->find($redeemer->email);
    $store->maintain($redeemer->email, $record['version'], 'release');
    seat_ok($decide($redeemer) === 'denied' && $live($redeemer) === null, 'staff release a place: access ends, the seat is free');
    $pool('ordinary', null, null);

    // Last ordinary seat, two connections: exactly one allocation.
    $taken = array_sum($seats->occupancy('ordinary'));
    $pool('ordinary', $taken + 1);
    config(['database.connections.it_seat' => config('database.connections.' . config('database.default'))]);
    $other = DB::connection('it_seat');
    DB::connection()->getDriverName() === 'sqlite' ? $other->getPdo()->exec('PRAGMA busy_timeout = 300') : $other->statement('SET SESSION innodb_lock_wait_timeout = 1');
    $race = new Seats('it_seat');
    $won = $lost = 0;
    DB::beginTransaction();
    $seats->reserveInvitation(Store::key("seat-race-a-$tag@example.com"), time() + 3600, time());
    try {
        $race->reserveInvitation(Store::key("seat-race-b-$tag@example.com"), time() + 3600, time());
        $won++;
    } catch (Throwable) {
        $lost++;
        DB::disconnect('it_seat');
    }
    DB::commit();
    $won++;
    seat_ok(refused(fn () => (new Seats('it_seat'))->reserveInvitation(Store::key("seat-race-b-$tag@example.com"), time() + 3600, time())),
        'after the first commits, the second sees the pool full');
    DB::disconnect('it_seat');
    seat_ok($lost === 1 && array_sum($seats->occupancy('ordinary')) === $taken + 1, 'the last seat under concurrent approval yields exactly one allocation');
    foreach (['a', 'b'] as $x) {
        $seats->release(Store::key("seat-race-$x-$tag@example.com"), 'test');
    }
    $pool('ordinary', null);
    // Unused invitations give their seat back after the code expires.
    DB::table('paywarr_admission_seats')->where('live_identity', Store::key("seat-direct-$tag@example.com"))->update(['reserved_until' => time() - 1]);
    $seats->allocate('ordinary', fn () => null, null, false);
    seat_ok($live("seat-direct-$tag@example.com") === null, 'an unused, expired invitation releases its seat');

    // Paid admission on Paymenter's invoices.
    $currency = DB::table('currencies')->value('code');
    if ($currency === null) {
        DB::table('currencies')->insert(['code' => 'XTS', 'name' => 'Test currency', 'prefix' => '', 'suffix' => ' XTS', 'format' => '1,000.00']);
        $currency = $created['currency'] = 'XTS';
    }
    $gateway = $created['gateway'] = DB::table('extensions')->insertGetId(['name' => "IT gateway $tag", 'extension' => "ItGateway$tag", 'type' => 'gateway',
        'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $other = DB::table('extensions')->insertGetId(['name' => "IT other $tag", 'extension' => "ItOther$tag", 'type' => 'gateway',
        'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $created['other'] = $other;
    // Premium Access is off by default; places bought before V2 (a fee on an invoice line without a product) keep settling.
    Auth::setUser($admin);
    seat_ok(Payments::read()['mode'] === 'off' && !Payments::open(), 'Premium Access is off by default and shows no buy entry');
    seat_ok(refused(fn () => Payments::save(['mode' => 'on', 'products' => [], 'gateways' => [$gateway]] + Payments::read(), 2, 0, $seats->pools()['premium']['version'])),
        'Premium Access cannot open without a product');
    $pool('premium', 2);
    // A V1 attempt as the V1 code wrote it: one fee line, a reserved premium place bound to that invoice.
    $attempt = function (User $user) use ($seats, $currency, $gateway, $tag): Invoice {
        return DB::transaction(function () use ($user, $seats, $currency, $gateway, $tag): Invoice {
            $invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'due_at' => now(), 'status' => 'pending']);
            $invoice->items()->create(['description' => 'Shop access', 'quantity' => 1, 'price' => '12.50']);
            $identity = Store::key($user->email);
            $seats->allocate('premium', fn () => $seats->insert($identity, (int) $user->id, 'premium', 'reserved', 'payment', time(), ['reserved_until' => time() + 1800,
                'invoice_id' => $invoice->id, 'terms' => json_encode(['fee' => '12.50', 'currency' => $currency, 'tax_type' => 'none', 'tax_rate' => '0.00', 'tax' => '0.00',
                    'total' => '12.50', 'user_id' => (int) $user->id, 'identity' => $identity, 'terms_hash' => hash('sha256', "Terms $tag"), 'validity_days' => null,
                    'gateways' => [$gateway], 'settings_version' => 1, 'terms' => "Terms $tag", 'settle_until' => time() + 86400])]));

            return $invoice;
        });
    };

    $buyer = $person('buyer');
    $unverified = $person('unverified', false);
    seat_ok(!Payments::eligible($unverified) && !Payments::eligible($old[0]) && Payments::eligible($buyer),
        'only a verified account that is not admitted may buy');
    $invoice = $attempt($buyer);
    $seat = DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->first();
    seat_ok($seat->state === 'reserved' && $seat->pool === 'premium' && $seat->scope === '' && (int) $seat->user_id === $buyer->id, 'a V1 premium seat is reserved for the exact invoice');
    seat_ok(!Payments::eligible($buyer), 'an open attempt blocks another purchase');
    seat_ok($decide($buyer) !== 'allow', 'a reservation alone grants nothing');

    // Credit is refused; a partial payment waits; the exact payment grants.
    seat_ok(refused(fn () => ExtensionHelper::addPayment($invoice->id, null, 12.50, null, null, InvoiceTransactionStatus::Succeeded, true)), 'account credit cannot pay an admission invoice');
    ExtensionHelper::addPayment($invoice->id, "ItGateway$tag", 5.00, null, "it-part-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('id', $seat->id)->value('state') === 'reserved' && $decide($buyer) !== 'allow', 'a partial payment grants nothing');
    ExtensionHelper::addPayment($invoice->id, "ItGateway$tag", 7.50, null, "it-rest-$tag", InvoiceTransactionStatus::Processing);
    seat_ok($decide($buyer) !== 'allow', 'a processing payment grants nothing');
    ExtensionHelper::addPayment($invoice->id, "ItGateway$tag", 7.50, null, "it-rest-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('id', $seat->id)->value('state') === 'active' && $decide($buyer) === 'allow',
        'the confirmed exact payment grants admission after commit');
    (new Payments)->settle((int) $invoice->id);
    (new Payments)->reconcile();
    seat_ok(DB::table('paywarr_admission_seats')->where('user_id', $buyer->id)->count() === 1 && $decide($buyer) === 'allow', 'repeated callbacks and reconciles are idempotent');
    seat_ok(!Payments::eligible($buyer), 'an admitted buyer cannot buy again');

    // The last premium seat: the entry closes; an open attempt can still be paid.
    $second = $person('second');
    $third = $person('third');
    $invoice2 = $attempt($second);
    seat_ok($seats->available('premium') === 0, 'with the premium pool full no place is free');
    seat_ok(refused(fn () => $attempt($third)) && Invoice::where('user_id', $third->id)->doesntExist(), 'a new attempt is refused and rolled back when the pool is full');
    seat_ok((int) Payments::openAttempt($second)?->invoice_id === $invoice2->id, 'the open attempt stays resumable');
    seat_ok(AdmissionRegistration::startPurchase("seat-new-$tag@example.com") === false, 'purchase registration stays closed while Premium Access is off');
    // Abandoned: the hold lapses with no payment; the invoice is cancelled and the seat freed.
    DB::table('paywarr_admission_seats')->where('invoice_id', $invoice2->id)->update(['reserved_until' => time() - 1]);
    (new Payments)->reconcile();
    seat_ok(Invoice::find($invoice2->id)->status === 'cancelled' && DB::table('paywarr_admission_seats')->where('invoice_id', $invoice2->id)->value('release_reason') === 'abandoned',
        'an abandoned checkout is cancelled and releases its seat');
    seat_ok($seats->available('premium') === 1, 'the place frees again');
    // Late payment after release: review, never a silent extra seat.
    ExtensionHelper::addPayment($invoice2->id, "ItGateway$tag", 12.50, null, "it-late-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice2->id)->value('state') === 'review' && $decide($second) !== 'allow',
        'a late payment after release goes to manual review');
    Auth::setUser($admin);
    (new Payments)->resolve((int) DB::table('paywarr_admission_seats')->where('invoice_id', $invoice2->id)->value('id'), 'grant');
    seat_ok($decide($second) === 'allow', 'staff can grant a reviewed payment when a seat is free');

    // Wrong gateway (not allowed) or overpayment: review; wrong owner cannot appear (the seat is bound to its account).
    $pool('premium', null);
    $invoice3 = $attempt($third);
    ExtensionHelper::addPayment($invoice3->id, "ItOther$tag", 12.50, null, "it-other-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice3->id)->value('state') === 'review' && $decide($third) !== 'allow',
        'a payment through a gateway that is not allowed goes to review');
    $fourth = $person('fourth');
    $invoice4 = $attempt($fourth);
    DB::table('invoice_items')->where('invoice_id', $invoice4->id)->update(['price' => '10.00']);
    ExtensionHelper::addPayment($invoice4->id, "ItGateway$tag", 12.50, null, "it-cur-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice4->id)->value('state') === 'review', 'an invoice whose amount differs from the snapshot goes to review');
    $fifth = $person('fifth');
    $invoice5 = $attempt($fifth);
    Invoice::find($invoice5->id)->update(['status' => 'paid']);
    (new Payments)->settle((int) $invoice5->id);
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice5->id)->value('state') === 'review' && $decide($fifth) !== 'allow',
        'a manual mark-paid without money grants nothing (review)');

    // Revocation during payment: the payment cannot grant.
    $sixth = $person('sixth');
    $invoice6 = $attempt($sixth);
    $applied = Flow::apply('application', true, $sixth->email, [], time());
    $store->create($applied) || throw new RuntimeException('apply');
    $store->replace($applied, Flow::decline($applied, (int) $admin->id, time())) || throw new RuntimeException('decline');
    ExtensionHelper::addPayment($invoice6->id, "ItGateway$tag", 12.50, null, "it-declined-$tag");
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice6->id)->value('state') === 'review' && $decide($sixth) !== 'allow',
        'a payment after a decline is not granted (review and refund)');

    // Refund or dispute: the gateway turns the transaction failed; paid access ends, the invoice stays.
    DB::table('invoice_transactions')->where('transaction_id', "it-rest-$tag")->first() || throw new RuntimeException('tx');
    ExtensionHelper::addPayment($invoice->id, "ItGateway$tag", 7.50, null, "it-rest-$tag", InvoiceTransactionStatus::Failed);
    seat_ok(DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->value('release_reason') === 'refunded' && $decide($buyer) !== 'allow',
        'a refund or chargeback reported by the gateway ends the paid access');
    seat_ok(Invoice::find($invoice->id) !== null && $store->forUser((int) $buyer->id, $buyer->email) === 'approved', 'the invoice and the account record are kept');

    // Premium Access stays off: grants and open attempts are kept.
    $seventh = $person('seventh');
    $invoice7 = $attempt($seventh);
    seat_ok(!Payments::open() && $decide($second) === 'allow' && (int) Payments::openAttempt($seventh)?->invoice_id === $invoice7->id,
        'with Premium Access off current grants and in-flight attempts are kept');
    ExtensionHelper::addPayment($invoice7->id, "ItGateway$tag", 12.50, null, "it-after-off-$tag");
    seat_ok($decide($seventh) === 'allow', 'an attempt in flight while Premium Access is off still completes');

    $audits = DB::table('properties')->where('name', 'Shop access event')->where('value', 'like', '%payment.%')->count();
    seat_ok($audits >= 5, 'payment decisions are audited');
    seat_ok(DB::table('properties')->where('name', 'Shop access event')->where('value', 'like', '%@%')->doesntExist(), 'audit entries hold no address');
} finally {
    Auth::forgetUser();
    $ids = array_map(fn ($u) => $u->id, $users);
    $invoices = DB::table('invoices')->whereIn('user_id', $ids)->pluck('id');
    DB::table('invoice_transactions')->whereIn('invoice_id', $invoices)->delete();
    DB::table('invoice_items')->whereIn('invoice_id', $invoices)->delete();
    DB::table('invoices')->whereIn('id', $invoices)->delete();
    DB::table('paywarr_admission_seats')->delete();
    DB::table('paywarr_admission_pools')->update(['capacity' => null, 'validity_days' => null]);
    DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)
        ->whereIn('key', [Seats::BACKFILLED, Payments::KEY, Store::MODE_KEY, 'shop_admission:form'])->delete();
    foreach ($users as $user) {
        $prop(Store::key($user->email))->delete();
        $prop(Store::userKey((int) $user->id))->delete();
        $user->delete();
    }
    foreach (["seat-open-$tag@example.com", "seat-applicant-$tag@example.com", "seat-direct-$tag@example.com"] as $email) {
        $prop(Store::key($email))->delete();
    }
    DB::table('extensions')->whereIn('id', array_filter([$created['gateway'], $created['other'] ?? null]))->delete();
    if ($created['currency']) {
        DB::table('currencies')->where('code', $created['currency'])->delete();
    }
}
echo "ADMISSION-SEATS-INTEGRATION-OK\n";
