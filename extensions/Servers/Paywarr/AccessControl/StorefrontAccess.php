<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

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
    public function __construct(private readonly AdmissionStore $store, private ?AdmissionSeats $seats = null) {}

    /** Staff who may sell for customers: they see and use the shop whatever the mode. */
    public const STAFF_PERMISSIONS = ['admin.orders.create', 'admin.services.create', 'admin.services.update'];

    /**
     * Whether the user may be served the restricted shop pages: 'allow' or
     * ShopAdmission's refusal. $lock reads the account binding FOR UPDATE
     * (only meaningful inside the purchase transaction).
     *
     * @param list<string> $staffPermissions
     */
    public function decide(?User $user, bool $lock = false, array $staffPermissions = self::STAFF_PERMISSIONS): string
    {
        $mode = $this->store->mode();
        if ($mode === 'public') {
            return 'allow';
        }
        if ($user === null) {
            return ShopAdmission::decision($mode, false, false, false, null);
        }
        if (self::staff($user, $staffPermissions)) {
            return ShopAdmission::decision($mode, true, true, true, null);
        }
        try {
            $admission = $this->store->forUser((int) $user->id, (string) $user->email, $lock);
            // An admission whose seat expired or was released no longer opens the shop (issue #151).
            if ($admission === 'approved' && ($this->seats ??= new AdmissionSeats)->status(AdmissionStore::key((string) $user->email)) !== null) {
                $admission = 'revoked';
            }
        } catch (Throwable) {
            $admission = 'unavailable';
        }

        return ShopAdmission::decision($mode, true, false, self::verified($user), $admission);
    }

    /**
     * At the purchase boundary (inside the order/service transaction): null
     * when the purchase may go ahead, else the refusal. The acting customer
     * and, when someone else owns what is created, that owner both need
     * admission (AdmissionGuard supplies the permissions for the actual operation).
     *
     * @param list<string> $staffPermissions
     */
    public function purchaseRefusal(?User $actor, ?User $owner, bool $lock = true, array $staffPermissions = self::STAFF_PERMISSIONS): ?string
    {
        foreach ([$actor, $owner] as $user) {
            if ($user === null) {
                continue;
            }
            $decision = $this->decide($user, $lock, $staffPermissions);
            if ($decision !== 'allow') {
                return $decision;
            }
        }

        return null;
    }

    /**
     * A Paymenter role holding one of $permissions (Paymenter's own
     * hasPermission, so '*' counts). Any other role is a customer here. During
     * impersonation Auth::user() is the customer, so the customer's admission applies.
     *
     * @param list<string> $permissions
     */
    public static function staff(User $user, array $permissions = self::STAFF_PERMISSIONS): bool
    {
        if ($user->role_id === null) {
            return false;
        }
        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    private static function verified(User $user): bool
    {
        return $user->hasVerifiedEmail();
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
