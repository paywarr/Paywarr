<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use App\Classes\Settings;
use App\Enums\InvoiceTransactionStatus;
use App\Exceptions\DisplayException;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\User;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Optional paid shop admission (issue #151) on Paymenter's own invoices.
 *
 * A one-time fee, separate from any product: Paymenter's invoice, payment
 * page and gateways take the money; nothing here charges, stores card data or
 * creates an order or service. The invoice line has no reference, so
 * Paymenter's paid-invoice processing does nothing with it.
 *
 * Flow: a verified, signed-in customer who is not admitted confirms the final
 * amount; a premium seat is reserved (capacity checked under the pool lock)
 * and one invoice is created for exactly that seat, with the terms snapshot.
 * The seat turns into a grant only when the invoice's own succeeded
 * transactions, from an allowed gateway and not account credit, add up to
 * exactly the snapshot amount in its currency, for its owner. Everything else
 * (partial, wrong amount, late, after a revocation) waits or goes to staff
 * review; nothing is granted on a redirect or an unpaid invoice.
 */
final class AdmissionPayments
{
    public const KEY = 'shop_admission:sales';

    public const MODES = ['off' => 'Off', 'unlimited' => 'One-time fee, unlimited seats', 'limited' => 'One-time fee, limited premium seats'];

    public const TAX = ['none' => 'No tax', 'inclusive' => 'Tax included in the fee', 'exclusive' => 'Tax added to the fee'];

    private static bool $registered = false;

    /** Paymenter events: settlement after commit, refunds and failures on transaction updates, no account credit. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        $settle = static function (?int $invoiceId): void {
            if ($invoiceId === null) {
                return;
            }
            DB::afterCommit(static function () use ($invoiceId): void {
                try {
                    (new self)->settle($invoiceId);
                } catch (Throwable $e) {
                    // The hourly reconciliation retries; the payment itself is already recorded by Paymenter.
                    report($e);
                }
            });
        };
        Event::listen(\App\Events\Invoice\Paid::class, fn ($event) => $settle((int) $event->invoice->id));
        Event::listen(\App\Events\InvoiceTransaction\Created::class, fn ($event) => $settle((int) $event->invoiceTransaction->invoice_id));
        Event::listen(\App\Events\InvoiceTransaction\Updated::class, fn ($event) => $settle((int) $event->invoiceTransaction->invoice_id));
        // Account credit is refused before any balance is used (Paymenter's credit payment runs in one transaction).
        InvoiceTransaction::creating(static function (InvoiceTransaction $transaction): void {
            if ($transaction->is_credit_transaction && DB::table('paywarr_admission_seats')->where('invoice_id', $transaction->invoice_id)->exists()) {
                throw new DisplayException(AdmissionCopy::texts()['buy_no_credit']);
            }
        });
    }

    /** @return array{mode:string, fee:string, currency:string, tax:string, terms:string, hold_minutes:int, settle_hours:int, gateways:list<int>, version:int} */
    public static function read(bool $lock = false): array
    {
        $query = self::row();
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['value']);
        if ($row === null) {
            return ['mode' => 'off', 'fee' => '0.00', 'currency' => '', 'tax' => 'none', 'terms' => '',
                'hold_minutes' => 60, 'settle_hours' => 72, 'gateways' => [], 'version' => 0];
        }
        $data = json_decode((string) $row->value, true, 8, JSON_THROW_ON_ERROR);

        return self::validate(is_array($data) ? $data : []) + ['version' => is_int($data['version'] ?? null) && $data['version'] > 0 ? $data['version'] : throw new DomainException('Invalid paid access settings.')];
    }

    private static function row(): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::KEY);
    }

    /** Staff-chosen values only: the fee, currency and gateways must exist in Paymenter; nothing is assumed. */
    public static function validate(array $data): array
    {
        $mode = $data['mode'] ?? null;
        $fee = $data['fee'] ?? null;
        $currency = $data['currency'] ?? null;
        $gateways = $data['gateways'] ?? null;
        if (!isset(self::MODES[$mode]) || !isset(self::TAX[$data['tax'] ?? null]) || !is_string($data['terms'] ?? null)
            || strlen($data['terms']) > 4000 || preg_match('//u', $data['terms']) !== 1
            || !is_int($data['hold_minutes'] ?? null) || $data['hold_minutes'] < 5 || $data['hold_minutes'] > 1440
            || !is_int($data['settle_hours'] ?? null) || $data['settle_hours'] < 1 || $data['settle_hours'] > 720
            || !is_string($fee) || preg_match('/\A\d{1,10}\.\d{2}\z/', $fee) !== 1 || !is_string($currency)
            || !is_array($gateways) || !array_is_list($gateways) || array_filter($gateways, 'is_int') !== $gateways) {
            throw new DomainException('Invalid paid access settings.');
        }
        if ($mode !== 'off' && ((float) $fee <= 0 || $gateways === [] || !DB::table('currencies')->where('code', $currency)->exists()
            || Gateway::whereIn('id', $gateways)->count() !== count(array_unique($gateways)))) {
            throw new DomainException('Paid access needs a fee, an existing currency and at least one gateway.');
        }

        return ['mode' => $mode, 'fee' => $fee, 'currency' => $currency, 'tax' => $data['tax'], 'terms' => trim($data['terms']),
            'hold_minutes' => $data['hold_minutes'], 'settle_hours' => $data['settle_hours'], 'gateways' => array_values(array_unique($gateways))];
    }

    /**
     * Saves the paid access settings and the premium pool (limit, validity) together.
     * Turning sales off keeps current grants and open payment attempts.
     */
    public static function save(array $settings, ?int $premiumCapacity, ?int $validityDays, int $version, int $poolVersion): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Configuration denied.');
        }
        $settings = self::validate($settings);
        if ($settings['mode'] === 'limited' && $premiumCapacity === null) {
            throw new DomainException('A limited premium pool needs a number of seats.');
        }
        DB::transaction(function () use ($settings, $premiumCapacity, $validityDays, $version, $poolVersion): void {
            if (self::read(true)['version'] !== $version) {
                throw new DomainException('Paid access settings changed. Refresh and try again.');
            }
            $json = json_encode($settings + ['version' => $version + 1], JSON_THROW_ON_ERROR);
            if ($version === 0) {
                DB::table('properties')->insert(['key' => self::KEY, 'model_type' => 'paywarr', 'model_id' => 0,
                    'name' => 'Shop paid access', 'value' => $json, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                self::row()->update(['value' => $json, 'updated_at' => now()]);
            }
            (new AdmissionSeats)->configure('premium', $settings['mode'] === 'limited' ? $premiumCapacity : null, $validityDays, $poolVersion);
            AdmissionSettings::audit('sales.' . $settings['mode'], null, $version + 1);
        });
    }

    /** Whether paid access is offered at all right now (mode on, private shop, a premium seat free). */
    public static function open(): bool
    {
        try {
            return in_array((new AdmissionStore)->mode(), ['application', 'invite'], true)
                && self::read()['mode'] !== 'off' && (new AdmissionSeats)->hasRoom('premium');
        } catch (Throwable) {
            return false;
        }
    }

    /** The customer's open payment attempt (its invoice), whatever the pool's state: it can always be resumed. */
    public static function openAttempt(?User $user): ?object
    {
        if ($user === null) {
            return null;
        }

        return DB::table('paywarr_admission_seats')->where('user_id', $user->id)->where('pool', 'premium')
            ->where('state', 'reserved')->whereNotNull('invoice_id')->first();
    }

    /**
     * Whether $user may start buying: verified, not impersonated, not staff
     * acting as someone else, and not admitted (or holding an invitation, a
     * decline or a revocation, which need staff). An expired grant may buy again.
     */
    public static function eligible(User $user): bool
    {
        $store = new AdmissionStore;
        if (!$user->hasVerifiedEmail() || (app()->bound('request') && request()->hasSession() && session()->has('impersonating'))) {
            return false;
        }
        $status = $store->forUser((int) $user->id, (string) $user->email);
        $seats = new AdmissionSeats;

        return match ($status) {
            'none', 'pending' => $seats->live(AdmissionStore::key((string) $user->email)) === null,
            'approved' => $seats->status(AdmissionStore::key((string) $user->email)) === 'expired' && $seats->live(AdmissionStore::key((string) $user->email)) === null,
            default => false,
        };
    }

    /**
     * The amount the customer pays, from the staff settings and Paymenter's
     * tax rate for this customer. Shown before continuing and snapshotted.
     *
     * @return array{fee:string, currency:string, tax_treatment:string, tax_rate:string, tax:string, total:string}
     */
    public static function quote(?User $user, ?array $settings = null): array
    {
        $settings ??= self::read();
        $fee = (float) $settings['fee'];
        $rate = 0.0;
        if ($settings['tax'] !== 'none' && $user !== null && config('settings.tax_enabled', false)) {
            $tax = Settings::tax($user);
            $rate = $tax ? (float) $tax->rate : 0.0;
        }
        [$total, $tax] = match ($settings['tax']) {
            'exclusive' => [round($fee * (1 + $rate / 100), 2), round($fee * $rate / 100, 2)],
            'inclusive' => [$fee, round($fee - $fee / (1 + $rate / 100), 2)],
            default => [$fee, 0.0],
        };

        return ['fee' => $settings['fee'], 'currency' => $settings['currency'], 'tax_treatment' => $settings['tax'],
            'tax_rate' => number_format($rate, 2, '.', ''), 'tax' => number_format($tax, 2, '.', ''), 'total' => number_format($total, 2, '.', '')];
    }

    /**
     * Reserves a premium seat and creates its one invoice, or returns the open
     * attempt (a retry or a second tab never makes a second invoice or seat).
     * $shownTotal is the amount the customer confirmed; a changed price refuses.
     */
    public function start(User $user, string $shownTotal, string $description): Invoice
    {
        if (($open = self::openAttempt($user)) !== null) {
            return Invoice::findOrFail($open->invoice_id);
        }
        $settings = self::read();
        if ($settings['mode'] === 'off' || !in_array((new AdmissionStore)->mode(), ['application', 'invite'], true) || !self::eligible($user)) {
            throw new DomainException('Paid access is unavailable.');
        }
        $quote = self::quote($user, $settings);
        if ($quote['total'] !== $shownTotal) {
            throw new DomainException('The amount changed. Review it again.');
        }
        $now = time();
        $identity = AdmissionStore::key((string) $user->email);
        $seats = new AdmissionSeats;

        return DB::transaction(function () use ($user, $settings, $quote, $now, $identity, $seats, $description): Invoice {
            // Same lock order as Paymenter's checkout: the customer first, then the pool.
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            if (AdmissionStore::key((string) $fresh->email) !== $identity || !$fresh->hasVerifiedEmail()) {
                throw new DomainException('Account changed.');
            }

            return $seats->allocate('premium', function () use ($fresh, $settings, $quote, $now, $identity, $seats, $description): Invoice {
                $this->expireOverdue($now);
                if (($open = self::openAttempt($fresh)) !== null) {
                    return Invoice::findOrFail($open->invoice_id);
                }
                if ($seats->live($identity) !== null || !self::eligible($fresh)) {
                    throw new DomainException('Paid access is unavailable.');
                }
                $invoice = Invoice::create(['user_id' => $fresh->id, 'currency_code' => $quote['currency'], 'due_at' => now(), 'status' => 'pending']);
                $invoice->items()->create(['description' => $description, 'quantity' => 1, 'price' => $quote['total']]);
                $terms = $quote + ['validity_days' => $seats->pools()['premium']['validity_days'], 'terms' => $settings['terms'],
                    'gateways' => $settings['gateways'], 'settings_version' => $settings['version'], 'settle_hours' => $settings['settle_hours']];
                $seats->insert($identity, (int) $fresh->id, 'premium', 'reserved', 'payment', $now, ['reserved_until' => $now + $settings['hold_minutes'] * 60,
                    'invoice_id' => $invoice->id, 'terms' => json_encode($terms, JSON_THROW_ON_ERROR)]);

                return $invoice;
            }, $now);
        }, 3);
    }

    /**
     * The invoice's verified payment, from its own transactions in a fresh read:
     * 'paid' (exactly the snapshot, allowed gateways, owner and currency match),
     * 'partial' (some allowed money, less than due), 'none', or 'mismatch'
     * (anything else: credit, unknown gateway, overpayment, edited invoice).
     */
    public static function verify(Invoice $invoice, object $seat): string
    {
        $terms = json_decode((string) $seat->terms, true, 8, JSON_THROW_ON_ERROR);
        $items = $invoice->items()->get();
        if ((int) $invoice->user_id !== (int) $seat->user_id || $invoice->currency_code !== $terms['currency']
            || $items->count() !== 1 || (int) round((float) $items[0]->price * 100) !== (int) round((float) $terms['total'] * 100) || (int) $items[0]->quantity !== 1
            || $items[0]->reference_type !== null) {
            return 'mismatch';
        }
        $succeeded = $invoice->transactions()->where('status', InvoiceTransactionStatus::Succeeded)->get();
        $allowed = $succeeded->filter(fn ($t) => !$t->is_credit_transaction && in_array((int) $t->gateway_id, $terms['gateways'], true));
        if ($allowed->count() !== $succeeded->count()) {
            return 'mismatch';
        }
        $cents = (int) round($allowed->sum(fn ($t) => (float) $t->amount) * 100);
        $due = (int) round((float) $terms['total'] * 100);

        return match (true) {
            $cents === $due => 'paid',
            $cents > $due => 'mismatch',
            $cents > 0 => 'partial',
            default => 'none',
        };
    }

    /**
     * Idempotent: grants, waits, sends to review or (for a grant whose payment
     * no longer adds up: refund, chargeback, cancelled invoice) ends the grant.
     * Returns the seat's state afterwards, or null when the invoice is not an admission invoice.
     */
    public function settle(int $invoiceId, ?int $now = null): ?string
    {
        $now ??= time();
        $owner = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->value('user_id');
        if ($owner === null) {
            return null;
        }
        $seats = new AdmissionSeats;

        // Lock order as checkout and redemption: the customer, the pool, then the invoice.
        return DB::transaction(fn () => $this->settleLocked($invoiceId, (int) $owner, $now, $seats), 3);
    }

    private function settleLocked(int $invoiceId, int $owner, int $now, AdmissionSeats $seats): string
    {
        User::query()->lockForUpdate()->find($owner);

        return $seats->allocate('premium', function () use ($invoiceId, $now, $seats): string {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            $seat = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->lockForUpdate()->first();
            $paid = self::verify($invoice, $seat);
            $update = fn (array $values) => DB::table('paywarr_admission_seats')->where('id', $seat->id)->update($values + ['updated_at' => now()]);

            if ($seat->state === 'reserved') {
                if ($paid === 'paid' && $invoice->status === 'paid') {
                    $user = User::query()->find($seat->user_id);
                    $granted = $user !== null && AdmissionStore::key((string) $user->email) === $seat->identity
                        && (new AdmissionStore)->grantPurchase((string) $user->email, (int) $user->id, $now);
                    if (!$granted) {
                        // Revoked, declined, another seat or a changed address since the attempt: a person decides (refund).
                        $update(['state' => 'review', 'live_identity' => null, 'release_reason' => 'conflict']);
                        $seats->audit('payment.review.conflict', $seat->identity);

                        return 'review';
                    }
                    $days = json_decode((string) $seat->terms, true)['validity_days'] ?? null;
                    $update(['state' => 'active', 'reserved_until' => null, 'granted_at' => $now, 'expires_at' => $days === null ? null : $now + (int) $days * 86400]);
                    $seats->audit('payment.grant', $seat->identity);

                    return 'active';
                }
                // Marked paid without the money (manual or credit), or money that does not match: a person decides.
                if ($paid === 'mismatch' || $invoice->status === 'paid') {
                    $update(['state' => 'review', 'live_identity' => null, 'release_reason' => 'mismatch']);
                    $seats->audit('payment.review.mismatch', $seat->identity);

                    return 'review';
                }

                return 'reserved';
            }
            if ($seat->state === 'released' && $paid !== 'none') {
                // Paid after the attempt lapsed or sales were turned off: never a silent extra seat.
                $update(['state' => 'review', 'release_reason' => 'late']);
                $seats->audit('payment.review.late', $seat->identity);

                return 'review';
            }
            if ($seat->state === 'active' && (in_array($paid, ['none', 'partial'], true) || $invoice->status !== 'paid')) {
                // Refund, chargeback or a cancelled invoice: the paid grant ends; services, invoices and support stay.
                $update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => 'refunded']);
                $seats->audit('payment.refunded', $seat->identity);

                return 'released';
            }

            return (string) $seat->state;
        }, $now, false);
    }

    /**
     * Payment attempts past their hold: still processing within the settlement
     * window keeps the seat; paid settles; untouched is cancelled and released;
     * money short of the amount goes to review. Runs under the premium pool lock.
     */
    public function expireOverdue(int $now): void
    {
        $overdue = DB::table('paywarr_admission_seats')->where('pool', 'premium')->where('state', 'reserved')
            ->whereNotNull('invoice_id')->where('reserved_until', '<=', $now)->get();
        foreach ($overdue as $seat) {
            $invoice = Invoice::query()->lockForUpdate()->find($seat->invoice_id);
            $terms = json_decode((string) $seat->terms, true);
            $window = strtotime((string) $seat->created_at) + (int) ($terms['settle_hours'] ?? 0) * 3600;
            if ($invoice === null) {
                $this->lapse($seat, 'abandoned', $now);
                continue;
            }
            if ($invoice->transactions()->where('status', InvoiceTransactionStatus::Processing)->exists() && $now < $window) {
                // A pending crypto or bank payment: the seat stays held, at most until the settlement window ends.
                DB::table('paywarr_admission_seats')->where('id', $seat->id)->update(['reserved_until' => min($window, $now + 3600), 'updated_at' => now()]);
                continue;
            }
            if ($invoice->status === 'paid' || self::verify($invoice, $seat) !== 'none') {
                $this->settle((int) $invoice->id, $now);
                if (DB::table('paywarr_admission_seats')->where('id', $seat->id)->value('state') === 'reserved') {
                    // Part of the money arrived and the hold is over: the seat is not kept; a person refunds or completes it.
                    DB::table('paywarr_admission_seats')->where('id', $seat->id)->update(['state' => 'review', 'live_identity' => null, 'release_reason' => 'partial', 'updated_at' => now()]);
                    (new AdmissionSeats)->audit('payment.review.partial', $seat->identity);
                }
                continue;
            }
            if ($invoice->status === 'pending') {
                // Paymenter no longer offers payment for a cancelled invoice; a gateway that still settles it lands in review.
                $invoice->status = 'cancelled';
                $invoice->save();
            }
            $this->lapse($seat, 'abandoned', $now);
        }
    }

    private function lapse(object $seat, string $reason, int $now): void
    {
        DB::table('paywarr_admission_seats')->where('id', $seat->id)->where('state', 'reserved')
            ->update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => $reason, 'updated_at' => now()]);
        (new AdmissionSeats)->audit('payment.' . $reason, $seat->identity);
    }

    /** Hourly and on demand: lapsed attempts, late or refunded payments, lapsed ordinary seats. */
    public function reconcile(?int $now = null): void
    {
        $now ??= time();
        $seats = new AdmissionSeats;
        $seats->allocate('ordinary', fn () => null, $now, false);
        $seats->allocate('premium', fn () => $this->expireOverdue($now), $now, false);
        foreach (DB::table('paywarr_admission_seats')->where('pool', 'premium')->whereIn('state', ['active', 'released', 'reserved'])
            ->whereNotNull('invoice_id')->pluck('invoice_id') as $invoiceId) {
            $this->settle((int) $invoiceId, $now);
        }
    }

    /**
     * Staff resolve a payment in review: 'grant' (the payment checks out and a
     * seat is free: the admission is granted), or 'refunded' (the money was
     * returned outside Paywarr; the attempt is closed). Or end a paid grant
     * after a refund the gateway did not report ('refund').
     */
    public function resolve(int $seatId, string $action): void
    {
        if (!AdmissionSettings::canConfigure() || !in_array($action, ['grant', 'refunded', 'refund'], true)) {
            throw new DomainException('Permission required.');
        }
        $seats = new AdmissionSeats;
        $owner = DB::table('paywarr_admission_seats')->where('id', $seatId)->value('user_id');
        DB::transaction(function () use ($owner, $seatId, $action, $seats): void {
            if ($owner !== null) {
                User::query()->lockForUpdate()->find($owner);
            }
            $seats->allocate('premium', function () use ($seatId, $action, $seats): void {
            $seat = DB::table('paywarr_admission_seats')->where('id', $seatId)->lockForUpdate()->first();
            $now = time();
            if ($seat === null || $seat->pool !== 'premium' || $seat->invoice_id === null) {
                throw new DomainException('Unknown attempt.');
            }
            if ($action === 'refund' && $seat->state === 'active') {
                $seats->release($seat->identity, 'refunded', $now);

                return;
            }
            if ($seat->state !== 'review') {
                throw new DomainException('Refresh: this attempt changed.');
            }
            if ($action === 'refunded') {
                DB::table('paywarr_admission_seats')->where('id', $seat->id)->update(['state' => 'released', 'released_at' => $now, 'release_reason' => 'refunded', 'updated_at' => now()]);
                $seats->audit('payment.review.refunded', $seat->identity);

                return;
            }
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($seat->invoice_id);
            $user = User::query()->find($seat->user_id);
            if (self::verify($invoice, $seat) !== 'paid' || $user === null || AdmissionStore::key((string) $user->email) !== $seat->identity
                || $seats->live($seat->identity) !== null || !(new AdmissionStore)->grantPurchase((string) $user->email, (int) $user->id, $now)) {
                throw new DomainException('This payment cannot be granted. Refund it instead.');
            }
            $days = json_decode((string) $seat->terms, true)['validity_days'] ?? null;
            DB::table('paywarr_admission_seats')->where('id', $seat->id)->update(['state' => 'active', 'live_identity' => $seat->identity,
                'granted_at' => $now, 'expires_at' => $days === null ? null : $now + (int) $days * 86400, 'release_reason' => null, 'updated_at' => now()]);
            $seats->audit('payment.review.grant', $seat->identity);
        }, null, true);
        });
    }
}
