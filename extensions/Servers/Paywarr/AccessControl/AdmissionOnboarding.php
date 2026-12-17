<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Internal invitation redemption boundary. Uses the existing Paymenter account,
 * never an email, verification flag or account ID supplied by the browser.
 * No route, registration, subscription or purchase is created here.
 */
final class AdmissionOnboarding
{
    public function __construct(private readonly AdmissionStore $store) {}

    /** A generic result for all failures; do not expose record existence or tokens. */
    public function redeem(string $token): bool
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return false;
        }

        try {
            $actor = Auth::user();
            if (!$actor instanceof User || (int) $actor->id < 1 || session()->has('impersonating')) {
                return false;
            }

            return DB::transaction(function () use ($actor, $token): bool {
                // Use fresh native identity evidence, not the cached session model.
                // Native checkout also locks the user row before creating an order.
                $user = User::query()->lockForUpdate()->find((int) $actor->id);
                if ($user === null || $user->email_verified_at === null
                    || !in_array($this->store->mode(), ['application', 'invite'], true)) {
                    return false;
                }

                $email = AdmissionWorkflow::email($user->email);
                $record = $this->store->find($email);
                if ($record === null) {
                    return false;
                }

                $next = AdmissionWorkflow::redeem($record, $email, (int) $user->id, true, $token, time());

                // Store binds the account and consumes the invitation together.
                // Existing or revoked account bindings cannot be overridden.
                if (!$this->store->replace($record, $next)) {
                    return false;
                }
                AdmissionSettings::audit('redeem', $email, $next['version']);

                return true;
            });
        } catch (Throwable) {
            // Expected conflicts, bad tokens, corrupt state or DB failures all
            // fail closed; never include email addresses or tokens in a response.
            return false;
        }
    }
}
