<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

/** Non-transferable percentage rewards consumed by the existing invoice hook. */
final class RewardWallet
{
    /** Read wallets and the original single calendar discount. */
    public static function read(?array $stored): array
    {
        $rewards = $stored['rewards'] ?? ($stored === null ? [] : [$stored]);
        if (! is_array($rewards)) {
            return [];
        }

        return array_values(array_filter($rewards, fn ($reward) => is_array($reward)
            && (int) ($reward['percent'] ?? 0) >= 1 && (int) $reward['percent'] <= 100
            && (int) ($reward['until'] ?? 0) > 0));
    }

    public static function state(array $reward, int $now): string
    {
        return isset($reward['used_at']) ? 'used' : ((int) $reward['until'] <= $now ? 'expired' : 'waiting');
    }

    /** Highest eligible reward, with earliest expiration first on a tie. */
    public static function next(array $rewards, int $now): ?int
    {
        $next = null;
        foreach ($rewards as $index => $reward) {
            if (self::state($reward, $now) !== 'waiting') {
                continue;
            }

            if ($next === null || [(int) $reward['percent'], -(int) $reward['until']] > [(int) $rewards[$next]['percent'], -(int) $rewards[$next]['until']]) {
                $next = $index;
            }
        }

        return $next;
    }

    public static function award(array $rewards, int $percent, int $until, int $now, bool $queue): array
    {
        $reward = ['percent' => $percent, 'until' => $until];
        if ($queue) {
            $rewards = array_map(fn (array $saved) => ['queued' => true] + $saved, $rewards);
            $rewards[] = $reward + ['queued' => true];

            return $rewards;
        }

        // Legacy wins compete only with other legacy wins.
        $next = self::next(array_filter($rewards, fn (array $saved) => empty($saved['queued'])), $now);
        if ($next === null) {
            $rewards[] = $reward;
        } else {
            $rewards[$next] = Calendar::betterDiscount($rewards[$next], $percent, $until, $now);
        }

        return $rewards;
    }

    public static function forInvoice(array $rewards, int $invoiceId, int $now): ?int
    {
        foreach ($rewards as $reward) {
            if ((int) ($reward['invoice_id'] ?? 0) === $invoiceId && isset($reward['used_at'])) {
                return null;
            }
        }

        return self::next($rewards, $now);
    }
}
