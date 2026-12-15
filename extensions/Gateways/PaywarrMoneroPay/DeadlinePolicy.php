<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

final class DeadlinePolicy
{
    /** A deadline limits first observation, not the time needed to unlock a matching transfer. */
    public static function canFinish(int $expiry,int $now,?int $firstSeen,?string $pinnedTx,string $currentTx): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/',$currentTx)) { return false; }
        if ($firstSeen===null && $pinnedTx===null) { return $now<$expiry; }
        return $firstSeen!==null && $firstSeen>0 && $firstSeen<=$now && $firstSeen<$expiry &&
            $pinnedTx!==null && hash_equals($pinnedTx,$currentTx);
    }
}
