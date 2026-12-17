<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Wizarr\AccessControl;

use App\Models\User;
use Throwable;

/**
 * The runtime admission check for the storefront and for purchases. It reads
 * the protected mode and the account-bound admission (AdmissionStore::mode,
 * AdmissionStore::forUser) on every call, without a cache, and fails closed:
 * an unreadable mode or admission is 'unavailable', never 'allow'.
 * Existing Paymenter and Discord checks still apply on top of this.
 */
final class StorefrontAccess
{
    public function __construct(private readonly AdmissionStore $store) {}

    /** Whether the user may be served the restricted shop pages: 'allow' or ShopAdmission's refusal. */
    public function decide(?User $user): string
    {
        $mode = $this->store->mode();
        if ($mode === 'public') {
            return 'allow';
        }
        if ($user === null) {
            return ShopAdmission::decision($mode, false, false, false, null);
        }
        if (self::staff($user)) {
            return ShopAdmission::decision($mode, true, true, true, null);
        }
        try {
            $admission = $this->store->forUser((int) $user->id, (string) $user->email);
        } catch (Throwable) {
            $admission = 'unavailable';
        }

        return ShopAdmission::decision($mode, true, false, self::verified($user), $admission);
    }

    /**
     * At the purchase boundary (inside the order/service transaction): null
     * when the purchase may go ahead, else the refusal. The acting customer
     * and, when someone else owns what is created, that owner both need
     * admission. Staff (a Paymenter admin role, not while impersonating a
     * customer) and system work without an acting user are not restricted.
     */
    public function purchaseRefusal(?User $actor, ?User $owner): ?string
    {
        foreach ([$actor, $owner] as $user) {
            if ($user === null) {
                continue;
            }
            $decision = $this->decide($user);
            if ($decision !== 'allow') {
                return $decision;
            }
        }

        return null;
    }

    /** A Paymenter admin role. During impersonation Auth::user() is the customer, so the customer's admission applies. */
    public static function staff(User $user): bool
    {
        return $user->role_id !== null;
    }

    private static function verified(User $user): bool
    {
        return method_exists($user, 'hasVerifiedEmail') ? (bool) $user->hasVerifiedEmail() : $user->email_verified_at !== null;
    }

    /** What the customer is told: generic, so it does not reveal another account's state. */
    public static function message(string $decision): string
    {
        return match ($decision) {
            'verify_email' => 'Verify your email address before you buy.',
            'unavailable' => 'Purchases are paused right now. Please try again shortly.',
            default => 'This shop is for approved members. Your account cannot make new purchases.',
        };
    }
}
