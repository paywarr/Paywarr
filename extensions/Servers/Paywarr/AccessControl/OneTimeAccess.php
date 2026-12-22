<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Classes\Price;
use App\Classes\Settings;
use App\Models\Currency;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\User;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One-time Access: a fee for shop admission, without a product or service.
 * Independent of Product Access (PremiumAccess): its own switch, terms, limit
 * and validity (the 'onetime' pool). Gateways and payment windows are shared
 * with it (AdmissionPayments::read).
 *
 * Paymenter's own invoice and payment page take the money; the line has no
 * reference, so Paymenter provisions nothing. AdmissionPayments settles it
 * with the state machine of every admission payment.
 */
final class OneTimeAccess
{
    public const KEY = 'shop_admission:onetime';

    public const POOL = 'onetime';

    /** @return array{enabled:bool, fee:string, currency:string, terms:string, version:int} */
    public static function read(bool $lock = false): array
    {
        $query = self::row(self::KEY);
        $value = ($lock ? $query->lockForUpdate() : $query)->value('value');
        if ($value === null) {
            // A fee of the first version is a draft here: it stays off until staff turn it on.
            $old = json_decode((string) self::row(AdmissionPayments::KEY)->value('value'), true);
            $old = is_array($old) && !array_key_exists('products', $old) ? $old : [];

            return ['enabled' => false, 'fee' => (string) ($old['fee'] ?? ''), 'currency' => (string) ($old['currency'] ?? ''),
                'terms' => (string) ($old['terms'] ?? ''), 'version' => 0];
        }
        $data = json_decode((string) $value, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_int($data['version'] ?? null) || $data['version'] < 1) {
            throw new DomainException('Invalid one-time access settings.');
        }

        return self::validate($data) + ['version' => $data['version']];
    }

    private static function row(string $key): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key);
    }

    private static function validate(array $data): array
    {
        [$enabled, $fee, $currency, $terms] = [$data['enabled'] ?? null, $data['fee'] ?? null, $data['currency'] ?? null, $data['terms'] ?? null];
        if (!is_bool($enabled) || !is_string($fee) || !is_string($currency) || !is_string($terms) || strlen($terms) > 4000 || preg_match('//u', $terms) !== 1
            || ($fee !== '' && preg_match('/\A\d{1,8}(\.\d{1,2})?\z/', $fee) !== 1)) {
            throw new DomainException('Enter the fee as an amount, for example 25.00.');
        }
        if ($enabled && ((float) $fee <= 0 || !Currency::query()->whereKey($currency)->exists())) {
            throw new DomainException('One-time access needs a fee and a currency.');
        }

        return ['enabled' => $enabled, 'fee' => $fee === '' ? '' : number_format((float) $fee, 2, '.', ''), 'currency' => $currency, 'terms' => trim($terms)];
    }

    /** Saves the offer with the limit and validity of its pool. Turning it off keeps grants and open payments. */
    public static function save(array $settings, ?int $capacity, ?int $days, int $version, int $poolVersion): void
    {
        if (!AdmissionSettings::canConfigure()) {
            throw new DomainException('Configuration denied.');
        }
        $settings = self::validate($settings);
        DB::transaction(function () use ($settings, $capacity, $days, $version, $poolVersion): void {
            // Same lock order as start(): the shared payment settings, this offer, the pool.
            $gateways = AdmissionPayments::read(true)['gateways'];
            if (self::read(true)['version'] !== $version) {
                throw new DomainException('One-time access settings changed. Refresh and try again.');
            }
            if ($settings['enabled'] && ($gateways === [] || Gateway::whereIn('id', $gateways)->count() !== count($gateways))) {
                throw new DomainException('One-time access needs at least one gateway.');
            }
            $data = ['value' => json_encode($settings + ['version' => $version + 1], JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($version === 0) {
                DB::table('properties')->insert($data + ['key' => self::KEY, 'model_type' => 'paywarr', 'model_id' => 0,
                    'name' => 'Shop one-time access', 'created_at' => now()]);
            } else {
                self::row(self::KEY)->update($data);
            }
            (new AdmissionSeats)->configure(self::POOL, $capacity, $days, $poolVersion);
            AdmissionSettings::audit('onetime.' . ($settings['enabled'] ? 'on' : 'off'), null, $version + 1);
        });
    }

    /** Whether it is on sale right now: on, a private shop, an accepted gateway and a free place. */
    public static function open(): bool
    {
        try {
            return self::onSale() && (new AdmissionSeats)->hasRoom(self::POOL);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether $user may pay the fee: verified, not impersonated, without access
     * now, and with no place, open payment or payment review of either model.
     * Invitations, declines and revocations are for staff; ended access may be bought again.
     */
    public static function eligible(User $user): bool
    {
        if (!$user->hasVerifiedEmail() || (app()->bound('request') && request()->hasSession() && session()->has('impersonating'))) {
            return false;
        }
        $store = new AdmissionStore;
        $seats = new AdmissionSeats;
        $identity = AdmissionStore::key((string) $user->email);
        if ($seats->liveAny($identity) !== null || (new StorefrontAccess($store))->decide($user) === 'allow'
            || DB::table('paywarr_admission_seats')->where('identity', $identity)->where('state', 'review')->exists()) {
            return false;
        }

        return match ($store->forUser((int) $user->id, (string) $user->email)) {
            'none', 'pending' => true,
            'approved' => $seats->status($identity) === 'expired',
            default => false,
        };
    }

    /**
     * What the customer sees and pays: the fee with Paymenter's own tax rules,
     * as a product price, so the page, the invoice and its PDF agree. 'token'
     * binds the account, amount, terms, validity and settings revisions.
     */
    public static function offer(?User $user): array
    {
        $settings = self::read();
        $payment = AdmissionPayments::read();
        $rate = $user !== null && config('settings.tax_enabled', false) ? (Settings::tax($user) ?: null) : null;
        $price = new Price(['price' => (float) $settings['fee'], 'currency' => Currency::query()->findOrFail($settings['currency'])], apply_exclusive_tax: true, tax: $rate ?? 0);
        $bound = ['kind' => 'fee', 'fee' => $settings['fee'], 'currency' => $settings['currency'], 'total' => number_format((float) $price->price, 2, '.', ''),
            'tax' => number_format((float) $price->tax, 2, '.', ''), 'tax_rate' => (string) ($rate->rate ?? 0), 'user_id' => (int) $user?->id,
            'identity' => $user === null ? '' : AdmissionStore::key((string) $user->email), 'terms' => $settings['terms'], 'terms_hash' => hash('sha256', $settings['terms']),
            'validity_days' => (new AdmissionSeats)->pools()[self::POOL]['validity_days'], 'gateways' => $payment['gateways'],
            'settings_version' => $settings['version'], 'payment_version' => $payment['version']];

        return $bound + ['token' => hash('sha256', json_encode($bound, JSON_THROW_ON_ERROR)), 'total_text' => $price->formatted->price, 'tax_text' => $price->formatted->tax];
    }

    /**
     * Holds one place and creates its one invoice for the offer the customer
     * confirmed ($token), or returns the open payment: a retry or a second tab
     * never makes another invoice. Anything that changed meanwhile refuses.
     */
    public static function start(User $user, string $token, string $description): Invoice
    {
        return DB::transaction(function () use ($user, $token, $description): Invoice {
            // Lock order: the customer (as Paymenter's checkout), the settings, then the pool. The first statement writes
            // (nothing changes): SQLite then waits for another purchase instead of failing on a stale read.
            User::query()->whereKey($user->id)->toBase()->update(['updated_at' => DB::raw('updated_at')]);
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $payment = AdmissionPayments::read(true);
            self::read(true);
            $seats = new AdmissionSeats;
            $now = time();

            return $seats->allocate(self::POOL, function () use ($fresh, $payment, $token, $description, $seats, $now): Invoice {
                (new AdmissionPayments)->expireHolds($now, self::POOL);
                if (($open = AdmissionPayments::openAttempt($fresh)) !== null) {
                    return Invoice::findOrFail($open->invoice_id);
                }
                if (!self::onSale() || !self::eligible($fresh)) {
                    throw new DomainException('One-time access is unavailable.');
                }
                $offer = self::offer($fresh);
                if (!hash_equals($offer['token'], $token)) {
                    throw new DomainException('The offer changed.');
                }
                $invoice = Invoice::create(['user_id' => $fresh->id, 'currency_code' => $offer['currency'], 'due_at' => now(), 'status' => 'pending']);
                $invoice->items()->create(['description' => $description, 'quantity' => 1, 'price' => $offer['total']]);
                unset($offer['token'], $offer['total_text'], $offer['tax_text']);
                $seats->insert($offer['identity'], (int) $fresh->id, self::POOL, 'reserved', 'payment', $now, ['reserved_until' => $now + $payment['hold_minutes'] * 60,
                    'invoice_id' => $invoice->id, 'terms' => json_encode($offer + ['settle_until' => $now + $payment['settle_hours'] * 3600], JSON_THROW_ON_ERROR)]);

                return $invoice;
            }, $now);
        }, 3);
    }

    /** On sale apart from its free places, which allocate() checks under the pool lock. */
    private static function onSale(): bool
    {
        return in_array((new AdmissionStore)->mode(), ['application', 'invite'], true) && self::read()['enabled'] && AdmissionPayments::read()['gateways'] !== [];
    }
}
