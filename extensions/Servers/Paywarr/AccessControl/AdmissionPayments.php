<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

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
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Premium Access: optional paid shop admission on Paymenter's own products,
 * invoices and gateways.
 *
 * V2 (PremiumAccess): staff choose Paymenter products; the services are the
 * products' Paymenter servers (Plex, Emby, Jellyfin, Silo or any other
 * connection, by its name). A customer who is not admitted chooses one, buys
 * it through Paymenter's own product page, cart and checkout, and a place of
 * that service is reserved inside the checkout transaction (capacity shared
 * by all services or per service). Paymenter provisions the service when the
 * invoice is paid, as for any order; the place turns into shop admission only
 * when the invoice's own succeeded transactions, from an allowed gateway and
 * not account credit, add up to exactly its one line, for its owner. The place
 * lives as long as the service: cancelling or deleting it frees the place.
 *
 * A one-time fee (OneTimeAccess, and places bought with the first version) is an
 * invoice line without a product; the same state machine settles it.
 */
final class AdmissionPayments
{
    public const KEY = 'shop_admission:sales';

    public const MODES = ['off' => 'Off', 'on' => 'On: customers may buy the products below'];

    public const CAPACITY = ['shared' => 'One limit for all services', 'service' => 'A limit per service'];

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

    /**
     * The settings; V1 settings (a one-time fee) read as off, since nothing is
     * chosen to sell yet. Their places and open payments are kept.
     *
     * @return array{mode:string, products:list<int>, capacity:string, limits:array<string,?int>, multiple:bool, terms:string, hold_minutes:int, settle_hours:int, gateways:list<int>, version:int}
     */
    public static function read(bool $lock = false): array
    {
        $query = self::row();
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['value']);
        $defaults = ['mode' => 'off', 'products' => [], 'capacity' => 'shared', 'limits' => [], 'multiple' => false, 'terms' => '',
            'hold_minutes' => 60, 'settle_hours' => 72, 'gateways' => []];
        if ($row === null) {
            return $defaults + ['version' => 0];
        }
        $data = json_decode((string) $row->value, true, 8, JSON_THROW_ON_ERROR);
        $data = is_array($data) ? $data : [];
        $version = is_int($data['version'] ?? null) && $data['version'] > 0 ? $data['version'] : throw new DomainException('Invalid paid access settings.');
        if (!array_key_exists('products', $data)) {
            // V1: a fee without products. Off until staff choose products; terms, hold and gateways carry over.
            $data = ['mode' => 'off'] + array_intersect_key($data, array_flip(['terms', 'hold_minutes', 'settle_hours', 'gateways'])) + $defaults;
        }

        return self::validate($data) + ['version' => $version];
    }

    private static function row(): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', self::KEY);
    }

    /** Staff-chosen values only: products with a server and gateways that exist in Paymenter; nothing is assumed. */
    public static function validate(array $data): array
    {
        $mode = $data['mode'] ?? null;
        $products = $data['products'] ?? null;
        $gateways = $data['gateways'] ?? null;
        $limits = $data['limits'] ?? [];
        $list = fn ($v) => is_array($v) && array_is_list($v) && array_filter($v, 'is_int') === $v;
        if (!isset(self::MODES[$mode]) || !isset(self::CAPACITY[$data['capacity'] ?? null]) || !is_bool($data['multiple'] ?? null)
            || !is_string($data['terms'] ?? null) || strlen($data['terms']) > 4000 || preg_match('//u', $data['terms']) !== 1
            || !is_int($data['hold_minutes'] ?? null) || $data['hold_minutes'] < 5 || $data['hold_minutes'] > 1440
            || !is_int($data['settle_hours'] ?? null) || $data['settle_hours'] < 1 || $data['settle_hours'] > 720
            || !$list($products) || !$list($gateways) || !is_array($limits)) {
            throw new DomainException('Invalid paid access settings.');
        }
        $products = array_values(array_unique($products));
        $servers = \App\Models\Product::query()->whereIn('id', $products)->whereNotNull('server_id')->pluck('server_id', 'id')->all();
        if ($mode !== 'off' && ($products === [] || count($servers) !== count($products) || $gateways === []
            || Gateway::whereIn('id', $gateways)->count() !== count(array_unique($gateways)))) {
            throw new DomainException('Premium Access needs at least one product of a service and at least one gateway.');
        }
        $clean = [];
        foreach (array_unique(array_map('intval', $servers)) as $server) {
            $limit = $limits[(string) $server] ?? $limits[$server] ?? null;
            if ($limit !== null && (!is_int($limit) || $limit < 0 || $limit > 1000000)) {
                throw new DomainException('Invalid paid access settings.');
            }
            $clean[(string) $server] = $limit;
        }

        // Prices, billing periods and tax are the products' own in Paymenter; nothing is priced here.
        return ['mode' => $mode, 'products' => $products, 'capacity' => $data['capacity'], 'limits' => $clean, 'multiple' => $data['multiple'],
            'terms' => trim($data['terms']), 'hold_minutes' => $data['hold_minutes'], 'settle_hours' => $data['settle_hours'],
            'gateways' => array_values(array_unique($gateways))];
    }

    /**
     * Saves Premium Access and the premium pool's shared limit together
     * ($sharedCapacity: null unlimited; per service the pool has no limit and
     * $settings['limits'] apply). Places live as long as their service.
     * Turning sales off keeps current grants and open payment attempts.
     */
    public static function save(array $settings, ?int $sharedCapacity, int $version, int $poolVersion): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Configuration denied.');
        }
        $settings = self::validate($settings);
        DB::transaction(function () use ($settings, $sharedCapacity, $version, $poolVersion): void {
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
            (new AdmissionSeats)->configure('premium', $settings['capacity'] === 'shared' ? $sharedCapacity : null, null, $poolVersion);
            AdmissionSettings::audit('sales.' . $settings['mode'] . '.' . $settings['capacity'], null, $version + 1);
        });
    }

    /** Whether paid access is offered at all right now (on, private shop, a service with a free place). */
    public static function open(): bool
    {
        try {
            if (!in_array((new AdmissionStore)->mode(), ['application', 'invite'], true) || ($settings = self::read())['mode'] === 'off') {
                return false;
            }
            foreach (PremiumAccess::catalog($settings) as $service) {
                if (!$service['full']) {
                    return true;
                }
            }

            return false;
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

        return DB::table('paywarr_admission_seats')->where('user_id', $user->id)->whereIn('pool', AdmissionSeats::PAID)
            ->where('state', 'reserved')->whereNotNull('invoice_id')->first();
    }

    /**
     * Whether $user may start buying (a place of service $serverId, or of any
     * service): verified, not impersonated, nothing in payment review, and not
     * admitted (or holding an invitation, a decline or a revocation, which
     * need staff). An expired grant may buy again. A customer admitted only by
     * bought places may buy another service when staff allow several; a
     * customer admitted otherwise simply uses the shop.
     */
    public static function eligible(User $user, ?int $serverId = null, ?array $settings = null): bool
    {
        $store = new AdmissionStore;
        if (!$user->hasVerifiedEmail() || (app()->bound('request') && request()->hasSession() && session()->has('impersonating'))) {
            return false;
        }
        $settings ??= self::read();
        $status = $store->forUser((int) $user->id, (string) $user->email);
        $seats = new AdmissionSeats;
        $identity = AdmissionStore::key((string) $user->email);
        // A payment waiting for a staff decision is settled first: no second purchase meanwhile; a V1 place is one place.
        if ($seats->live($identity) !== null || DB::table('paywarr_admission_seats')->where('identity', $identity)->where('state', 'review')->exists()) {
            return false;
        }
        $held = DB::table('paywarr_admission_seats')->where('live_identity', $identity)->where('scope', 'like', 'service:%')->pluck('scope')->all();
        if ($serverId !== null && in_array(AdmissionSeats::scope($serverId), $held, true)) {
            return false;
        }
        if ($held !== [] && !$settings['multiple']) {
            return false;
        }

        return match ($status) {
            'none', 'pending' => true,
            // Admitted only by bought places (all ended, or more services allowed); never an ordinary customer.
            'approved' => $seats->status($identity) === 'expired' || ($held !== [] && $settings['multiple']),
            default => false,
        };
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
        if (($terms['kind'] ?? 'fee') === 'product') {
            // One line for exactly the reserved service, as Paymenter's checkout wrote it (price with tax, quantity).
            $line = $items[0] ?? null;
            $due = $line === null ? 0 : $cents($line->price) * (int) $line->quantity;
            if ($items->count() !== 1 || $line->reference_type !== \App\Models\Service::class || (int) $line->reference_id !== (int) $seat->service_id
                || !isset($terms['price']) || $cents($line->price) !== $cents($terms['price']) || (int) $line->quantity !== (int) ($terms['quantity'] ?? 0)) {
                return 'mismatch';
            }
        } else {
            $due = $cents($terms['total']);
            if ($items->count() !== 1 || $cents($items[0]->price) !== $due || (int) $items[0]->quantity !== 1 || $items[0]->reference_type !== null) {
                return 'mismatch';
            }
        }
        if ((int) $invoice->user_id !== (int) $seat->user_id || $invoice->currency_code !== $terms['currency'] || $due <= 0) {
            return 'mismatch';
        }
        $allowed = $succeeded->filter(fn ($t) => !$t->is_credit_transaction && in_array((int) $t->gateway_id, $terms['gateways'], true)
            && is_string($t->transaction_id) && $t->transaction_id !== '');
        if ($allowed->count() !== $succeeded->count()) {
            return 'mismatch';
        }
        $paid = $allowed->sum(fn ($t) => $cents($t->amount));

        return match (true) {
            $paid === $due => 'paid',
            $paid > $due => 'mismatch',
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
     * customer, the place's pool, the invoice, the seat, then the admission.
     * Returns the seat's state afterwards, or null for any other invoice.
     */
    public function settle(int $invoiceId, ?int $now = null): ?string
    {
        $now ??= time();
        $place = DB::table('paywarr_admission_seats')->where('invoice_id', $invoiceId)->first(['user_id', 'pool']);
        if ($place?->user_id === null) {
            return null;
        }
        $seats = new AdmissionSeats;

        return DB::transaction(function () use ($invoiceId, $place, $now, $seats): string {
            User::query()->lockForUpdate()->find((int) $place->user_id);

            return $seats->allocate((string) $place->pool, fn () => $this->transition($invoiceId, $now, $seats), $now, false);
        }, 3);
    }

    /**
     * Provider attempts can record incoming money before Paymenter has a
     * native transaction. This is a hold/review signal only, never proof
     * of settlement or authority to grant access.
     */
    private static function cryptoReceiptObserved(Invoice $invoice): bool
    {
        if (Schema::hasTable('paywarr_btcpay_attempts')) {
            $attempts = DB::table('paywarr_btcpay_attempts')->where('invoice_id', $invoice->id)
                ->whereNotNull('provider_id')->get(['state', 'observation_json']);
            foreach ($attempts as $attempt) {
                $observation = json_decode((string) $attempt->observation_json, true);
                if (!empty($observation['first_received_at']) || !empty($observation['payments'])
                    || in_array($attempt->state, ['review_ready', 'crediting', 'credited'], true)) {
                    return true;
                }
            }
        }
        if (Schema::hasTable('paywarr_monero_live_attempts')
            && DB::table('paywarr_monero_live_attempts')->where('invoice_id', $invoice->id)
                ->whereNotNull('first_seen_at')->whereNotNull('observed_tx_hash')->exists()) {
            return true;
        }

        return Schema::hasTable('paywarr_crypto_attempts')
            && DB::table('paywarr_crypto_attempts')->where('invoice_id', $invoice->id)
                ->whereNotNull('provider_id')->whereIn('state', ['evidence_ready', 'crediting', 'credited'])->exists();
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
                return $paid === 'none' && !self::cryptoReceiptObserved($invoice) ? $close('cancelled', false) : $review('cancelled');
            }
            $cryptoObserved = self::cryptoReceiptObserved($invoice);
            if ($cryptoObserved && $now >= $deadline) {
                return $review('crypto-unsettled');
            }
            if ((int) $seat->reserved_until > $now) {
                return 'reserved';
            }
            if (($cryptoObserved || $invoice->transactions()->where('status', InvoiceTransactionStatus::Processing)->exists()) && $now < $deadline) {
                // A pending crypto or bank payment keeps the place, never beyond the declared settlement window.
                $update(['reserved_until' => min($deadline, $now + 3600)]);

                return 'reserved';
            }
            if ($paid !== 'none') {
                // Part of the money arrived and the hold is over: a person refunds or completes it.
                return $review('partial');
            }
            $this->cancel($invoice, $seat);
            $update(['state' => 'released', 'live_identity' => null, 'released_at' => $now, 'release_reason' => 'abandoned']);
            $seats->audit('payment.abandoned', $seat->identity);

            return 'released';
        }
        if ($seat->state === 'released' && ($paid !== 'none' || self::cryptoReceiptObserved($invoice))) {
            // Paid after the attempt lapsed, was cancelled or sales stopped, never granted: review, once.
            return $review('late');
        }
        if ($seat->state === 'active' && $seat->service_id !== null
            && in_array(\App\Models\Service::query()->whereKey($seat->service_id)->value('status') ?? 'deleted', ['cancelled', 'deleted'], true)) {
            // The bought service ended (cancelled, terminated or deleted): its place is free again.
            return $close('service-ended');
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

    private function cancel(Invoice $invoice, object $seat): void
    {
        if ($invoice->status === 'pending') {
            // Paymenter offers no payment for a cancelled invoice; a gateway that still settles it lands in review.
            $invoice->status = 'cancelled';
            $invoice->save();
        }
        $service = $seat->service_id === null ? null : \App\Models\Service::query()->find($seat->service_id);
        if ($service !== null && $service->status === \App\Models\Service::STATUS_PENDING) {
            // The unpaid order of an abandoned purchase ends with it; nothing was provisioned.
            $service->status = \App\Models\Service::STATUS_CANCELLED;
            $service->save();
        }
    }

    /**
     * Within an allocation of $pool (pool locked): attempts past
     * their hold with no money at all end now, so their places can be taken.
     * Anything with money or a pending payment is left to settle().
     */
    public function expireHolds(int $now, string $pool = 'premium'): void
    {
        $overdue = DB::table('paywarr_admission_seats')->where('pool', $pool)->where('state', 'reserved')
            ->whereNotNull('invoice_id')->where('reserved_until', '<=', $now)->limit(50)->get();
        foreach ($overdue as $seat) {
            $invoice = Invoice::query()->lockForUpdate()->find($seat->invoice_id);
            if ($invoice !== null && ($invoice->status === 'paid' || $invoice->transactions()->exists() || self::cryptoReceiptObserved($invoice))) {
                continue;
            }
            if ($invoice !== null) {
                $this->cancel($invoice, $seat);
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
        foreach (array_keys($seats->pools()) as $pool) {
            $seats->allocate($pool, fn () => null, $now, false);
        }
        $failed = 0;
        DB::table('paywarr_admission_seats')->whereIn('pool', AdmissionSeats::PAID)->whereNotNull('invoice_id')->whereNull('resolved_at')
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
        $place = DB::table('paywarr_admission_seats')->where('id', $seatId)->first(['user_id', 'pool']);
        if ($place === null || !in_array($place->pool, AdmissionSeats::PAID, true)) {
            throw new DomainException('Refresh: this attempt is closed.');
        }
        DB::transaction(function () use ($place, $seatId, $action, $seats, $expectedVersion): void {
            if ($place->user_id !== null) {
                User::query()->lockForUpdate()->find($place->user_id);
            }
            $seats->allocate((string) $place->pool, function () use ($place, $seatId, $action, $seats, $expectedVersion): void {
                $seat = DB::table('paywarr_admission_seats')->where('id', $seatId)->lockForUpdate()->first();
                $now = time();
                if ($seat === null || $seat->pool !== $place->pool || $seat->invoice_id === null || $seat->resolved_at !== null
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
                if ($invoice === null || $user === null || AdmissionStore::key((string) $user->email) !== $seat->identity || $seats->live($seat->identity, (string) $seat->scope) !== null
                    || ($seat->scope === '' && $seats->liveAny($seat->identity) !== null)) {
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
