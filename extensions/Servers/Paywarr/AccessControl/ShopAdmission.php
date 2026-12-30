<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

/**
 * Admission decision only: does not create accounts, grant media access or
 * authorize checkout on its own. Existing Paymenter and Discord checks apply.
 */
final class ShopAdmission
{
    /**
     * Admission must come from trusted persisted account state, never request
     * input. Null means unavailable; 'none' means a successful read found no
     * admission. Grandfathering must be explicit, not inferred from a service.
     */
    public static function decision(?string $mode, bool $loggedIn, bool $staff, bool $verified, ?string $admission): string
    {
        if ($mode === null || $mode === 'public') {
            return 'allow';
        }
        if (!in_array($mode, ['application', 'invite'], true)) {
            return 'unavailable';
        }
        $entry = $mode === 'application' ? 'apply' : 'invite_required';
        if (!$loggedIn) {
            return $entry;
        }
        if ($staff) {
            return 'allow';
        }

        return match ($admission) {
            'approved' => $verified ? 'allow' : 'verify_email',
            'grandfathered' => 'allow',
            'none' => $entry,
            'pending', 'invited' => 'pending',
            'declined', 'revoked' => 'denied',
            default => 'unavailable',
        };
    }
}
