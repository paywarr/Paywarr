<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Opens native registration for a guest holding the current invitation.
 * The session contains only the address, digest and a short-lived grant,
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
            session()->put(self::SESSION, ['email' => $email, 'digest' => $digest, 'until' => time() + 1800]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A new customer who chose to buy access: native registration for this
     * address while paid access is open. The account gets no admission;
     * buying it needs a verified address and a confirmed payment afterwards.
     */
    public static function startPurchase(string $email): bool
    {
        if (!self::sessionAvailable()) {
            return false;
        }
        session()->forget(self::SESSION);
        try {
            $email = AdmissionWorkflow::email($email);
            if (config('settings.registration_disabled') || !AdmissionPayments::open()
                || User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                return false;
            }
            session()->regenerate();
            session()->put(self::SESSION, ['email' => $email, 'digest' => 'purchase', 'until' => time() + 1800]);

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
            if (!is_array($grant) || !is_string($grant['email'] ?? null) || !is_string($grant['digest'] ?? null)
                || !is_int($grant['until'] ?? null) || $grant['until'] <= time()
                || ($email !== null && AdmissionWorkflow::email($email) !== $grant['email'])) {
                return false;
            }

            if ($grant['digest'] === 'purchase') {
                // Still open on submit: a full premium pool or sales turned off closes registration again.
                return AdmissionPayments::open();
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
        session()->forget(self::SESSION);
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
