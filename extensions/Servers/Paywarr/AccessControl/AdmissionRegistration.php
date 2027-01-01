<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Opens native registration for a current invitation or an available premium selection.
 * An invitation grant contains only the address, digest and expiry,
 * never the secret. Registration does not redeem or approve the admission.
 */
final class AdmissionRegistration
{
    private const SESSION = 'paywarr.registration_grant';

    public const MESSAGE = 'Registration requires a valid shop invitation.';

    public static function start(string $email, string $token): bool
    {
        if (!self::sessionAvailable()) {
            return false;
        }
        session()->forget(self::SESSION);
        $store = new AdmissionStore;
        if (!in_array($store->mode(), ['application', 'invite'], true) || config('settings.registration_disabled')
            || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return false;
        }
        try {
            $email = AdmissionWorkflow::email($email);
            $digest = hash('sha256', $token);
            $record = $store->find($email);
            if (!self::matches($record, $digest)) {
                return false;
            }
            session()->regenerate();
            session()->forget(PremiumAccess::SESSION);
            session()->put(self::SESSION, ['email' => $email, 'digest' => $digest, 'until' => time() + 1800]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * For an address a sign-in service has verified (Discord): that proves the mailbox as the mailed code does.
     * Only an open invitation opens registration, and only for its own address.
     */
    public static function startVerified(string $email): bool
    {
        try {
            $store = new AdmissionStore;
            if (!self::sessionAvailable() || Auth::check() || config('settings.registration_disabled')
                || !in_array($store->mode(), ['application', 'invite'], true)) {
                return false;
            }
            $email = AdmissionWorkflow::email($email);
            $record = $store->find($email);
            if (!self::matches($record, (string) ($record['token_hash'] ?? ''))) {
                return false;
            }
            session()->put(self::SESSION, ['email' => $email, 'digest' => $record['token_hash'], 'until' => time() + 1800]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Only the native registration form collects and validates the address. */
    public static function startPurchase(bool $oneTime = false): bool
    {
        if (!self::sessionAvailable() || Auth::check() || config('settings.registration_disabled')) {
            return false;
        }
        try {
            $choice = $oneTime ? OneTimeAccess::POOL : PremiumAccess::choice(null);
            if ($choice === null || !($oneTime ? OneTimeAccess::open() : AdmissionPayments::open())) {
                return false;
            }
            session()->regenerate();
            if ($oneTime) {
                session()->forget(PremiumAccess::SESSION);
            }
            session()->put(self::SESSION, ['purchase' => $choice, 'until' => time() + 1800]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Every registration page load and every account insert rechecks protected storage. */
    public static function allows(?string $email = null): bool
    {
        $store = new AdmissionStore;
        $mode = $store->mode();
        if ($mode === 'public') {
            return true;
        }
        if (!in_array($mode, ['application', 'invite'], true) || config('settings.registration_disabled') || !self::sessionAvailable()) {
            return false;
        }
        try {
            $grant = session()->get(self::SESSION);
            if (!is_array($grant) || !is_int($grant['until'] ?? null) || $grant['until'] <= time()) {
                return false;
            }
            if (($grant['purchase'] ?? null) === OneTimeAccess::POOL) {
                return OneTimeAccess::open();
            }
            if (isset($grant['purchase'])) {
                return $grant['purchase'] === PremiumAccess::choice(null) && AdmissionPayments::open();
            }
            if (!is_string($grant['email'] ?? null) || !is_string($grant['digest'] ?? null)
                || ($email !== null && AdmissionWorkflow::email($email) !== $grant['email'])) {
                return false;
            }

            return self::matches($store->find($grant['email']), $grant['digest']);
        } catch (Throwable) {
            return false;
        }
    }

    /** Last line of defense: even a stale Livewire form or an alternative signup must pass. */
    public static function check(User $user): void
    {
        if ((new AdmissionStore)->mode() === 'public' || app()->runningInConsole()) {
            return;
        }
        $actor = Auth::user();
        if ($actor instanceof User && StorefrontAccess::staff($actor, ['admin.users.create'])
            && (!self::sessionAvailable() || !session()->has('impersonating'))) {
            return;
        }
        if ($actor === null && AdmissionGuard::apiKeyAllows(['admin.users.create'])) {
            return;
        }
        if ($actor !== null || $user->role_id !== null || !self::allows((string) $user->email)) {
            throw ValidationException::withMessages(['email' => self::MESSAGE]);
        }
        $email = AdmissionWorkflow::email((string) $user->email);
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => self::MESSAGE]);
        }
        $user->email = $email;
        if (!isset(session()->get(self::SESSION)['digest'])) {
            session()->forget(self::SESSION);
        }
    }

    /** After the insert the registration can be pinned to the actual account ID. */
    public static function bind(User $user): void
    {
        if (Auth::check() || $user->role_id !== null || !self::sessionAvailable()) {
            return;
        }
        $grant = session()->get(self::SESSION);
        if (!is_array($grant) || !is_string($grant['digest'] ?? null)) {
            return;
        }
        try {
            $store = new AdmissionStore;
            if (in_array($store->mode(), ['application', 'invite'], true) && self::allows((string) $user->email)) {
                $store->rememberRegistration((int) $user->id, $grant['digest']);
            }
        } catch (Throwable) {
            // The account still has to verify its email. Manual redemption remains available.
        } finally {
            session()->forget(self::SESSION);
        }
    }

    private static function matches(?array $record, string $digest): bool
    {
        return $record !== null && $record['state'] === 'invited' && $record['expires_at'] > time()
            && is_string($record['token_hash']) && hash_equals($record['token_hash'], $digest);
    }

    private static function sessionAvailable(): bool
    {
        return app()->bound('request') && request()->hasSession();
    }
}
