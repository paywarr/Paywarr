<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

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

        return $this->complete(hash('sha256', $token));
    }

    public function redeemRegistered(): bool
    {
        return $this->complete(null);
    }

    private function complete(?string $digest): bool
    {
        try {
            $actor = Auth::user();
            if (!$actor instanceof User || (int) $actor->id < 1 || session()->has('impersonating')) {
                return false;
            }

            return DB::transaction(function () use ($actor, $digest): bool {
                // Use fresh native identity evidence, not the cached session model.
                // Native checkout also locks the user row before creating an order.
                $user = User::query()->lockForUpdate()->find((int) $actor->id);
                if ($user === null || $user->email_verified_at === null
                    || !in_array($this->store->mode(), ['application', 'invite'], true)) {
                    return false;
                }

                $id = (int) $user->id;
                $proof = $digest ?? $this->store->registrationDigest($id);
                if ($proof === null) {
                    return false;
                }

                $email = AdmissionWorkflow::email($user->email);
                $record = $this->store->find($email);
                if ($record === null) {
                    return false;
                }

                $next = AdmissionWorkflow::redeemDigest($record, $email, $id, true, $proof, time());

                // Store binds the account and consumes the invitation together.
                // Existing or revoked account bindings cannot be overridden.
                // The invitation's reserved ordinary seat becomes the account's grant (refused if it lapsed and the pool is full).
                // Before the record changes, so the one-time seat backfill still sees the open invitation.
                (new AdmissionSeats)->activateInvitation(AdmissionStore::key($email), (int) $user->id, time());
                if (!$this->store->replace($record, $next)) {
                    throw new StaleAdmission;
                }
                $this->store->forgetRegistration($id);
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
