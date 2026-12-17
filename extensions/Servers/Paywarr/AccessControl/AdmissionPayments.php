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

    /** Session key of the offers shown to the customer (AdmissionPayments::offer), by nonce. */
    public const OFFERS = 'paywarr.admission_offers';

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
        if (function_exists('Livewire\\on')) {
            self::guardPaymentDialog();
        }
        // Mark staff entries before the native created/updated observers can settle an invoice,
        // including an autocommit write outside a Paymenter checkout transaction.
        InvoiceTransaction::saving(static function (InvoiceTransaction $transaction): void {
            self::markManual((int) $transaction->invoice_id, Auth::user(), app()->runningInConsole());
        });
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

    /** Paymenter's native invoice page (Livewire) for admission invoices. */
    private static function guardPaymentDialog(): void
    {
        // Before money moves: only the offer's gateways, no credit, no lapsed or closed attempt.
        \Livewire\on('call', static function ($component, $method, ...$rest): void {
            if (!$component instanceof \App\Livewire\Invoices\Show || $method !== 'processPayment') {
                return;
            }
            $refusal = self::paymentRefusal($component->invoice, is_string($component->selectedMethod) ? $component->selectedMethod : null);
            if ($refusal !== null) {
                $component->selectedMethod = null;
                $component->notify($refusal, 'error');
                foreach ($rest as $argument) {
                    // Livewire's "return early" callback: processPayment does not run.
                    if ($argument instanceof \Closure) {
                        $argument(null);

                        return;
                    }
                }
                throw new DisplayException($refusal);
            }
        });
        // The pay dialog lists only the offer's gateways and no saved methods of other gateways.
        \Livewire\on('render', static function ($component, ...$rest): void {
            if (!$component instanceof \App\Livewire\Invoices\Show) {
                return;
            }
            $terms = self::attemptTerms((int) $component->invoice->id);
            if ($terms === null) {
                return;
            }
            try {
                $store = \Livewire\store($component);
                $allowed = fn ($gateway) => in_array((int) $gateway->id, $terms['gateways'], true);
                $store->push('computedProperties', array_values(array_filter(\App\Helpers\ExtensionHelper::getCheckoutGateways(
                    $component->invoice->total, $component->invoice->currency_code, 'invoice', $component->invoice->items), $allowed)), 'gateways');
                $store->push('computedProperties', array_values(array_filter(\App\Helpers\ExtensionHelper::getBillingAgreementGateways(), $allowed)), 'paymentMethods');
                $store->push('computedProperties', Auth::user()?->billingAgreements()->whereIn('gateway_id', $terms['gateways'])->with('gateway')->get() ?? collect(), 'savedPaymentMethods');
            } catch (Throwable $e) {
                // The list is a convenience; the call hook above is the boundary.
                report($e);
            }
        });
    }

    /**
     * A transaction saved in a web request by staff who manage invoices (the
     * admin panel) marks its admission attempt: such money is never proof of
     * payment. Gateways report without a staff session; console work is
     * Paymenter's own (renewals, commands).
     */
    public static function markManual(int $invoiceId, mixed $actor, bool $console): bool
    {
        if ($console || !$actor instanceof User || !($actor->hasPermission('admin.invoices.update') || $actor->hasPermission('admin.invoices.create'))) {
            return false;
        }

        return DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->whereNull('manual_at')->update(['manual_at' => time()]) === 1;
    }

    /** @return array{mode:string, fee:string, currency:string, terms:string, hold_minutes:int, settle_hours:int, gateways:list<int>, version:int} */
    public static function read(bool $lock = false): array
    {
        $query = self::row();
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['value']);
        if ($row === null) {
            return ['mode' => 'off', 'fee' => '0.00', 'currency' => '', 'terms' => '',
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
        if (!isset(self::MODES[$mode]) || !is_string($data['terms'] ?? null)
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

        // Tax follows Paymenter's own settings (AdmissionPayments::quote); there is no separate tax setting here.
        return ['mode' => $mode, 'fee' => $fee, 'currency' => $currency, 'terms' => trim($data['terms']),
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

        $identity = AdmissionStore::key((string) $user->email);
        // A payment waiting for a staff decision is settled first: no second fee meanwhile.
        if ($seats->live($identity) !== null || DB::table('paywarr_admission_seats')->where('identity', $identity)->where('state', 'review')->exists()) {
            return false;
        }

        return match ($status) {
            'none', 'pending' => true,
            'approved' => $seats->status($identity) === 'expired',
            default => false,
        };
    }

    /**
     * The amount the customer pays: the staff fee with Paymenter's own tax
     * rules (Settings::tax for this customer, tax_enabled, tax_type), exactly
     * as a native product price, so the portal, the invoice, its PDF and the
     * receipt agree. Exclusive tax is added to the fee; inclusive tax is part of it.
     *
     * @return array{fee:string, currency:string, tax_type:string, tax_rate:string, tax:string, total:string}
     */
    public static function quote(?User $user, ?array $settings = null): array
    {
        $settings ??= self::read();
        $rate = null;
        if (config('settings.tax_enabled', false) && $user !== null) {
            $rate = Settings::tax($user) ?: null;
        }
        $currency = \App\Models\Currency::query()->find($settings['currency']);
        $price = new \App\Classes\Price(['price' => (float) $settings['fee'], 'currency' => $currency], apply_exclusive_tax: true, tax: $rate ?? 0);

        return ['fee' => $settings['fee'], 'currency' => $settings['currency'],
            'tax_type' => $rate === null ? 'none' : (string) config('settings.tax_type', 'inclusive'),
            'tax_rate' => number_format((float) ($rate->rate ?? 0), 2, '.', ''),
            'tax' => number_format((float) $price->tax, 2, '.', ''), 'total' => number_format((float) $price->price, 2, '.', '')];
    }

    /**
     * The offer the customer sees and confirms: amount, currency, tax, terms,
     * validity, gateways and the settings revision, bound to the account and
     * valid for a short time. Kept in the server-side session; the form only
     * carries its nonce. start() takes it and compares it with a fresh offer
     * under the locks, so nothing the customer did not see can be invoiced.
     */
    public static function offer(User $user): array
    {
        $settings = self::read();

        return self::quote($user, $settings) + ['user_id' => (int) $user->id, 'identity' => AdmissionStore::key((string) $user->email),
            'terms' => $settings['terms'], 'terms_hash' => hash('sha256', $settings['terms']),
            'validity_days' => (new AdmissionSeats)->pools()['premium']['validity_days'], 'gateways' => $settings['gateways'],
            'settings_version' => $settings['version'], 'until' => time() + 1800];
    }

    /** The fields of an offer that must not change between showing and invoicing. */
    private static function binding(array $offer): array
    {
        return array_intersect_key($offer, array_flip(['fee', 'currency', 'tax_type', 'tax_rate', 'tax', 'total', 'user_id', 'identity',
            'terms_hash', 'validity_days', 'gateways', 'settings_version']));
    }

    /**
     * Reserves a premium seat and creates its one invoice for the confirmed
     * $offer, or returns the open attempt (a retry or a second tab never makes
     * a second invoice or seat). A changed or expired offer refuses.
     */
    public function start(User $user, array $offer, string $description): Invoice
    {
        if (($open = self::openAttempt($user)) !== null) {
            return Invoice::findOrFail($open->invoice_id);
        }
        if ((int) ($offer['user_id'] ?? 0) !== (int) $user->id || (int) ($offer['until'] ?? 0) < time()) {
            throw new OfferChanged;
        }
        $now = time();
        $seats = new AdmissionSeats;

        return DB::transaction(function () use ($user, $offer, $now, $seats, $description): Invoice {
            // Lock order: the customer, the sales settings, then the pool (Payments::save: settings, then pool).
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $settings = self::read(true);
            if ($settings['mode'] === 'off' || !in_array((new AdmissionStore)->mode(), ['application', 'invite'], true) || !$fresh->hasVerifiedEmail()) {
                throw new DomainException('Paid access is unavailable.');
            }

            return $seats->allocate('premium', function () use ($fresh, $settings, $offer, $now, $seats, $description): Invoice {
                $this->expireHolds($now);
                if (($open = self::openAttempt($fresh)) !== null) {
                    return Invoice::findOrFail($open->invoice_id);
                }
                $current = ['terms' => $settings['terms'], 'gateways' => $settings['gateways'], 'settings_version' => $settings['version'],
                    'terms_hash' => hash('sha256', $settings['terms']), 'validity_days' => $seats->pools()['premium']['validity_days'],
                    'user_id' => (int) $fresh->id, 'identity' => AdmissionStore::key((string) $fresh->email)] + self::quote($fresh, $settings);
                if (self::binding($current) != self::binding($offer) || self::binding($offer) === []) {
                    throw new OfferChanged;
                }
                if (!self::eligible($fresh)) {
                    throw new DomainException('Paid access is unavailable.');
                }
                $invoice = Invoice::create(['user_id' => $fresh->id, 'currency_code' => $current['currency'], 'due_at' => now(), 'status' => 'pending']);
                $invoice->items()->create(['description' => $description, 'quantity' => 1, 'price' => $current['total']]);
                $terms = self::binding($current) + ['terms' => $settings['terms'], 'settle_until' => $now + $settings['settle_hours'] * 3600];
                $seats->insert($current['identity'], (int) $fresh->id, 'premium', 'reserved', 'payment', $now, ['reserved_until' => $now + $settings['hold_minutes'] * 60,
                    'invoice_id' => $invoice->id, 'terms' => json_encode($terms, JSON_THROW_ON_ERROR)]);

                return $invoice;
            }, $now);
        }, 3);
    }

    /** The snapshot terms of an admission invoice, or null for any other invoice. */
    public static function attemptTerms(int $invoiceId): ?array
    {
        $terms = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->value('terms');

        return $terms === null ? null : json_decode((string) $terms, true, 8, JSON_THROW_ON_ERROR);
    }

    /**
     * Before Paymenter starts a payment on an admission invoice: null to go
     * ahead, else the customer-facing refusal. Only an open attempt before its
     * deadline, only the offer's gateways (also saved methods), never credit.
     * Ordinary invoices are not touched.
     */
    public static function paymentRefusal(Invoice $invoice, ?string $method): ?string
    {
        $seat = DB::table('paywarr_admission_seats')->where('invoice_id', $invoice->id)->first();
        if ($seat === null) {
            return null;
        }
        $copy = AdmissionCopy::texts();
        $terms = json_decode((string) $seat->terms, true);
        if ($seat->state !== 'reserved' || time() > (int) ($terms['settle_until'] ?? 0) || (int) $seat->reserved_until <= time()) {
            return $copy['buy_unavailable'];
        }
        if ($method === null) {
            // Nothing chosen: Paymenter's dialog does nothing either.
            return null;
        }
        if ($method === 'credit') {
            return $copy['buy_no_credit'];
        }
        $gateway = str_starts_with($method, 'gateway-') ? (int) substr($method, 8)
            : (int) (Auth::user()?->billingAgreements()->where('ulid', $method)->value('gateway_id') ?? 0);

        return in_array($gateway, $terms['gateways'] ?? [], true) ? null : $copy['buy_gateway'];
    }

    /**
     * The invoice's verified payment, from its own transactions in a fresh read:
     * 'paid' (exactly the snapshot, allowed gateways with a provider reference,
     * owner and currency match), 'partial' (some allowed money, less than due),
     * 'none', or 'mismatch' (anything else: credit, unknown gateway, staff-entered
     * transactions, overpayment, edited invoice).
     */
    public static function verify(Invoice $invoice, object $seat): string
    {
        $terms = json_decode((string) $seat->terms, true, 8, JSON_THROW_ON_ERROR);
        $items = $invoice->items()->get();
        $cents = fn ($amount) => (int) round((float) $amount * 100);
        $succeeded = $invoice->transactions()->where('status', InvoiceTransactionStatus::Succeeded)->get();
        if ($seat->manual_at !== null && $succeeded->isNotEmpty()) {
            return 'mismatch';
        }
        if ((int) $invoice->user_id !== (int) $seat->user_id || $invoice->currency_code !== $terms['currency']
            || $items->count() !== 1 || $cents($items[0]->price) !== $cents($terms['total']) || (int) $items[0]->quantity !== 1
            || $items[0]->reference_type !== null) {
            return 'mismatch';
        }
        $allowed = $succeeded->filter(fn ($t) => !$t->is_credit_transaction && in_array((int) $t->gateway_id, $terms['gateways'], true)
            && is_string($t->transaction_id) && $t->transaction_id !== '');
        if ($allowed->count() !== $succeeded->count()) {
            return 'mismatch';
        }
        $paid = $allowed->sum(fn ($t) => $cents($t->amount));

        return match (true) {
            $paid === $cents($terms['total']) => 'paid',
            $paid > $cents($terms['total']) => 'mismatch',
            $paid > 0 => 'partial',
            default => 'none',
        };
    }

    /** The invoice's money as it stands: what staff accepted when they kept a paused grant. */
    public static function fingerprint(Invoice $invoice): string
    {
        $rows = $invoice->transactions()->orderBy('id')->get()->map(fn ($t) => $t->id . ':' . number_format((float) $t->amount, 2, '.', '') . ':'
            . ($t->status instanceof \BackedEnum ? $t->status->value : (string) $t->status) . ':' . (int) $t->gateway_id . ':' . (int) $t->is_credit_transaction);

        return hash('sha256', $invoice->status . '|' . $invoice->currency_code . '|' . $invoice->items()->get()->map(fn ($i) => $i->price . 'x' . $i->quantity)->implode(',') . '|' . $rows->implode(','));
    }

    /**
     * The one state machine of a payment attempt; idempotent. Payment events,
     * the scheduler and staff all come here. Lock order as checkout: the
     * customer, the premium pool, the invoice, the seat, then the admission.
     * Returns the seat's state afterwards, or null for any other invoice.
     */
    public function settle(int $invoiceId, ?int $now = null): ?string
    {
        $now ??= time();
        $owner = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->value('user_id');
        if ($owner === null) {
            return null;
        }
        $seats = new AdmissionSeats;

        return DB::transaction(function () use ($invoiceId, $owner, $now, $seats): string {
            User::query()->lockForUpdate()->find((int) $owner);

            return $seats->allocate('premium', fn () => $this->transition($invoiceId, $now, $seats), $now, false);
        }, 3);
    }

    private function transition(int $invoiceId, int $now, AdmissionSeats $seats): string
    {
        $seat = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->lockForUpdate()->first();
        $invoice = Invoice::query()->lockForUpdate()->find($invoiceId);
        $terms = json_decode((string) $seat->terms, true, 8, JSON_THROW_ON_ERROR);
        $update = fn (array $values) => DB::table('paywarr_admission_seats')->where('id', $seat->id)->update($values + $seats->touch());
        $review = function (string $why) use ($update, $seats, $seat): string {
            $update(['state' => 'review', 'live_identity' => null, 'release_reason' => $why]);
            $seats->audit('payment.review.' . $why, $seat->identity);

            return 'review';
        };
        $close = function (string $why, bool $terminal = true) use ($update, $seats, $seat, $now): string {
            $update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => $why, 'resolved_at' => $terminal ? $now : null]);
            $seats->audit('payment.' . $why, $seat->identity);

            return 'released';
        };
        // Terminal: money used for a grant, refunded or written off. Never settled, reviewed or granted again.
        if ($seat->resolved_at !== null || $seat->granted_at !== null && $seat->state === 'released') {
            return (string) $seat->state;
        }
        if ($invoice === null) {
            // A deleted native invoice: the attempt ends; a grant made from it ends too (fail closed).
            return $seat->state === 'review' ? 'review' : $close('invoice-missing');
        }
        $paid = self::verify($invoice, $seat);
        $deadline = (int) ($terms['settle_until'] ?? 0);

        if ($seat->state === 'reserved') {
            if ($paid === 'paid' && $invoice->status === 'paid') {
                if ($now > $deadline) {
                    return $review('late');
                }
                $user = User::query()->find($seat->user_id);
                $granted = $user !== null && AdmissionStore::key((string) $user->email) === $seat->identity
                    && (new AdmissionStore)->grantPurchase((string) $user->email, (int) $user->id, $now);
                if (!$granted) {
                    // Revoked, declined or a changed address since the attempt: a person decides (refund).
                    return $review('conflict');
                }
                $days = $terms['validity_days'] ?? null;
                // The reserved place becomes the grant: the pool's count does not change.
                $update(['state' => 'active', 'reserved_until' => null, 'granted_at' => $now, 'expires_at' => $days === null ? null : $now + (int) $days * 86400]);
                $seats->audit('payment.grant', $seat->identity);

                return 'active';
            }
            if ($paid === 'mismatch' || $invoice->status === 'paid') {
                // Marked paid without the money (manual or credit), or money that does not match.
                return $review('mismatch');
            }
            if ($invoice->status === 'cancelled') {
                // An externally payable invoice can still receive money after cancellation.
                // Release capacity now but keep never-granted attempts eligible for late-payment review.
                return $paid === 'none' ? $close('cancelled', false) : $review('cancelled');
            }
            if ((int) $seat->reserved_until > $now) {
                return 'reserved';
            }
            if ($invoice->transactions()->where('status', InvoiceTransactionStatus::Processing)->exists() && $now < $deadline) {
                // A pending crypto or bank payment keeps the place, never beyond the declared settlement window.
                $update(['reserved_until' => min($deadline, $now + 3600)]);

                return 'reserved';
            }
            if ($paid !== 'none') {
                // Part of the money arrived and the hold is over: a person refunds or completes it.
                return $review('partial');
            }
            $this->cancel($invoice);
            $update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => 'abandoned']);
            $seats->audit('payment.abandoned', $seat->identity);

            return 'released';
        }
        if ($seat->state === 'released' && $paid !== 'none') {
            // Paid after the attempt lapsed, was cancelled or sales stopped, never granted: review, once.
            return $review('late');
        }
        if ($seat->state === 'active') {
            if ($invoice->status === 'paid' && ($paid === 'paid' || ($terms['accepted'] ?? null) === self::fingerprint($invoice))) {
                return 'active';
            }
            if ($paid === 'mismatch') {
                // The grant's money no longer matches (edited invoice, extra or staff-entered transactions): access pauses for a person.
                return $review('changed');
            }
            // Refund, chargeback or a cancelled invoice: the paid grant ends; services, invoices and support stay.
            return $close('refunded');
        }

        return (string) $seat->state;
    }

    private function cancel(Invoice $invoice): void
    {
        if ($invoice->status === 'pending') {
            // Paymenter offers no payment for a cancelled invoice; a gateway that still settles it lands in review.
            $invoice->status = 'cancelled';
            $invoice->save();
        }
    }

    /**
     * Within an allocation of the premium pool (pool locked): attempts past
     * their hold with no money at all end now, so their places can be taken.
     * Anything with money or a pending payment is left to settle().
     */
    public function expireHolds(int $now): void
    {
        $overdue = DB::table('paywarr_admission_seats')->where('pool', 'premium')->where('state', 'reserved')
            ->whereNotNull('invoice_id')->where('reserved_until', '<=', $now)->limit(50)->get();
        foreach ($overdue as $seat) {
            $invoice = Invoice::query()->lockForUpdate()->find($seat->invoice_id);
            if ($invoice !== null && ($invoice->status === 'paid' || $invoice->transactions()->exists())) {
                continue;
            }
            if ($invoice !== null) {
                $this->cancel($invoice);
            }
            DB::table('paywarr_admission_seats')->where('id', $seat->id)->where('state', 'reserved')->update(['state' => 'released', 'live_identity' => null,
                'released_at' => $now, 'release_reason' => 'abandoned'] + (new AdmissionSeats)->touch());
            (new AdmissionSeats)->audit('payment.abandoned', $seat->identity);
        }
    }

    /**
     * Scheduler and on demand: lapsed invitations and grants, then every
     * attempt that is not closed, in chunks. One failing attempt (a deleted
     * invoice, a lock timeout) is reported and does not stop the others.
     */
    public function reconcile(?int $now = null): int
    {
        $now ??= time();
        $seats = new AdmissionSeats;
        $seats->allocate('ordinary', fn () => null, $now, false);
        $seats->allocate('premium', fn () => null, $now, false);
        $failed = 0;
        DB::table('paywarr_admission_seats')->where('pool', 'premium')->whereNotNull('invoice_id')->whereNull('resolved_at')
            ->where(fn ($q) => $q->whereIn('state', ['reserved', 'active'])->orWhere(fn ($q) => $q->where('state', 'released')->whereNull('granted_at')))
            ->orderBy('id')->chunkById(100, function ($chunk) use ($now, &$failed): void {
                foreach ($chunk as $seat) {
                    try {
                        $this->settle((int) $seat->invoice_id, $now);
                    } catch (Throwable $e) {
                        $failed++;
                        report($e);
                    }
                }
            });

        return $failed;
    }

    /**
     * Staff resolve a payment in review: 'grant' (a never-granted payment that
     * checks out exactly, before nothing else took the place; or a paused
     * grant whose change staff accept), 'refunded' (closed for good: refunded
     * or written off outside Paywarr). Or end a paid grant after a refund the
     * gateway did not report ('refund'). Money used once is never used again.
     */
    public function resolve(int $seatId, string $action, ?int $expectedVersion = null): void
    {
        if (!AdmissionSettings::canConfigure() || !in_array($action, ['grant', 'refunded', 'refund'], true)) {
            throw new DomainException('Permission required.');
        }
        $seats = new AdmissionSeats;
        $owner = DB::table('paywarr_admission_seats')->where('id', $seatId)->value('user_id');
        DB::transaction(function () use ($owner, $seatId, $action, $seats, $expectedVersion): void {
            if ($owner !== null) {
                User::query()->lockForUpdate()->find($owner);
            }
            $seats->allocate('premium', function () use ($seatId, $action, $seats, $expectedVersion): void {
                $seat = DB::table('paywarr_admission_seats')->where('id', $seatId)->lockForUpdate()->first();
                $now = time();
                if ($seat === null || $seat->pool !== 'premium' || $seat->invoice_id === null || $seat->resolved_at !== null
                    || ($expectedVersion !== null && (int) $seat->version !== $expectedVersion)) {
                    throw new DomainException('Refresh: this attempt is closed.');
                }
                $update = fn (array $values) => DB::table('paywarr_admission_seats')->where('id', $seat->id)->update($values + $seats->touch());
                if ($action === 'refund' && $seat->state === 'active') {
                    $update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => 'refunded', 'resolved_at' => $now]);
                    $seats->audit('payment.refunded', $seat->identity);

                    return;
                }
                if ($seat->state !== 'review') {
                    throw new DomainException('Refresh: this attempt changed.');
                }
                if ($action === 'refunded') {
                    $update(['state' => 'released', 'released_at' => $now, 'release_reason' => 'refunded', 'resolved_at' => $now]);
                    $seats->audit('payment.resolved.refunded', $seat->identity);

                    return;
                }
                $invoice = Invoice::query()->lockForUpdate()->find($seat->invoice_id);
                $user = User::query()->find($seat->user_id);
                if ($invoice === null || $user === null || AdmissionStore::key((string) $user->email) !== $seat->identity || $seats->live($seat->identity) !== null) {
                    throw new DomainException('This payment cannot be granted. Refund it instead.');
                }
                if ($seat->granted_at !== null) {
                    // A paused grant staff accept as it is: the same place again, with its original expiry.
                    if ($seat->expires_at !== null && (int) $seat->expires_at <= $now || !(new AdmissionStore)->grantPurchase((string) $user->email, (int) $user->id, $now)) {
                        throw new DomainException('This grant cannot be restored.');
                    }
                    $terms = json_decode((string) $seat->terms, true, 8, JSON_THROW_ON_ERROR);
                    $terms['accepted'] = self::fingerprint($invoice);
                    $update(['state' => 'active', 'live_identity' => $seat->identity, 'release_reason' => null, 'terms' => json_encode($terms, JSON_THROW_ON_ERROR)]);
                } else {
                    if (self::verify($invoice, $seat) !== 'paid' || !(new AdmissionStore)->grantPurchase((string) $user->email, (int) $user->id, $now)) {
                        throw new DomainException('This payment cannot be granted. Refund it instead.');
                    }
                    $days = json_decode((string) $seat->terms, true)['validity_days'] ?? null;
                    $update(['state' => 'active', 'live_identity' => $seat->identity, 'granted_at' => $now,
                        'expires_at' => $days === null ? null : $now + (int) $days * 86400, 'release_reason' => null]);
                }
                $seats->audit('payment.resolved.grant', $seat->identity);
            }, null, true);
        });
    }
}
