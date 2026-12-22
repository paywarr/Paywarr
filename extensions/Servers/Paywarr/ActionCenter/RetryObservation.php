<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\ActionCenter;

/** Read-only projection of the last completed subscription retry run. */
final class RetryObservation
{
    /** @return array{state: string, finished_at: ?int, retried: ?int, failed: ?int} */
    public static function summarize(?array $summary, int $now): array
    {
        $unknown = ['state' => 'unknown', 'finished_at' => null, 'retried' => null, 'failed' => null];
        if ($summary === null) {
            return $unknown;
        }
        foreach (['started_at', 'finished_at', 'retried', 'failed'] as $key) {
            if (!is_int($summary[$key] ?? null) || $summary[$key] < 0) {
                return $unknown;
            }
        }
        if ($summary['started_at'] < 1 || $summary['finished_at'] < $summary['started_at'] || $summary['finished_at'] > $now) {
            return $unknown;
        }

        return [
            'state' => $now - $summary['finished_at'] > 7200 ? 'stale' : ($summary['failed'] > 0 ? 'attention' : 'observed_clear'),
            'finished_at' => $summary['finished_at'],
            'retried' => $summary['retried'],
            'failed' => $summary['failed'],
        ];
    }
}
