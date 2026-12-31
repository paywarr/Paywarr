<?php

namespace Paymenter\Extensions\Others\PaywarrStats;

use Paymenter\Extensions\Servers\Paywarr\PlaySource;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;

/**
 * Conservative recovery of fragmented Silo playback chains from Tracearr.
 * Only join consecutive, non-overlapping rows with evidence that the same
 * account, profile, device and item resumed at the previous media position.
 * A new play, a seek/restart or an ambiguous row is left alone.
 *
 * The source history remains intact. Run after fetching/cap checks and before
 * aggregation; do not use the normalized count to decide if pagination ended.
 */
final class PlaybackSessions
{
    private const MAX_GAP_SECONDS = 30;

    private const POSITION_TOLERANCE_MS = 15000;

    public static function tracearr(array $rows, ?PlaySource $source = null, ?SiloClient $silo = null, string $mapping = '', array $silos = []): array
    {
        // Several Silo servers: each answers for the one in Tracearr that is certain to be it.
        foreach ($source !== null ? array_filter($silos, fn ($one) => $one['linked']) : [] as $one) {
            $rows = ($one['names'][0] ?? '') === '' ? $rows : self::excludeVerifiedExpirations($rows, $source, $one['client'], $one['names'][0]);
        }
        if ($source !== null && $silo !== null && !$silos) {
            $rows = self::excludeVerifiedExpirations($rows, $source, $silo, $mapping);
        }

        $ordered = array_reverse(array_values($rows));
        // Stable ordering for rows without timestamps or with equal starts.
        usort($ordered, static fn ($a, $b) => self::timestamp($a, 'started_at') <=> self::timestamp($b, 'started_at'));
        $result = [];
        $last = [];
        $merged = false;
        foreach ($ordered as $row) {
            $key = self::key($row);
            if ($key !== null && isset($last[$key])) {
                $index = $last[$key];
                if (self::continues($result[$index], $row)) {
                    $previous = $result[$index];
                    $previous['stopped_at'] = $row['stopped_at'];
                    $previous['duration_ms'] = (int) $previous['duration_ms'] + (int) $row['duration_ms'];
                    $previous['progress_ms'] = $row['progress_ms'];
                    $previous['percent_complete'] = $row['percent_complete'] ?? min(100, 100 * $row['progress_ms'] / $row['total_duration_ms']);
                    $previous['watched'] = !empty($row['watched']);
                    $previous['segment_count'] = (int) ($previous['segment_count'] ?? 1) + (int) ($row['segment_count'] ?? 1);
                    $result[$index] = $previous;
                    $merged = true;

                    continue;
                }
            }
            if ($key !== null) {
                $last[$key] = count($result);
            }
            $result[] = $row;
        }

        return $merged ? array_reverse($result) : $rows;
    }

    /** Silo measured no playback; a stale position at EOF is not a new play. */
    public static function expiredWithoutPlayback(array $row): bool
    {
        return ($row['measured'] ?? false) === true
            && ($row['completed'] ?? false) === true
            && ($row['end_reason'] ?? '') === 'expired'
            && is_numeric($row['played_seconds'] ?? null)
            && (float) $row['played_seconds'] === 0.0
            && is_numeric($row['duration_seconds'] ?? null)
            && is_numeric($row['start_position_seconds'] ?? null)
            && (float) $row['duration_seconds'] > 0
            && (float) $row['start_position_seconds'] >= (float) $row['duration_seconds'];
    }

    /** Silo's native summary counts every attempt that ended within its own window. */
    public static function nativeSiloPlayCount(array $summary, array $rows): int
    {
        $count = (int) ($summary['plays'] ?? 0);
        $since = self::siloInstant($summary['since'] ?? null);
        $last = self::siloInstant($summary['last_played_at'] ?? null);
        if ($count <= 0 || $since === null || $last === null || $last < $since) {
            return $count;
        }

        $excluded = [];
        foreach ($rows as $row) {
            if (!self::expiredWithoutPlayback($row) || ($row['session_id'] ?? '') === '') {
                continue;
            }

            $end = self::siloInstant($row['ended_at'] ?? null);
            if ($end !== null && $end >= $since && $end <= $last) {
                $excluded[(string) $row['session_id']] = true;
            }
        }

        // If the two snapshots disagree, retain the provider's count.
        return count($excluded) <= $count ? $count - count($excluded) : $count;
    }

    private static function siloInstant(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /** Do not infer zero actual playback from a Tracearr wall-time value. */
    private static function possibleExpiration(array $row): bool
    {
        return strtolower((string) ($row['server_type'] ?? '')) === 'silo'
            && ($row['state'] ?? '') === 'stopped'
            && !empty($row['watched'])
            && (int) ($row['segment_count'] ?? 0) === 1
            && is_numeric($row['progress_ms'] ?? null)
            && is_numeric($row['total_duration_ms'] ?? null)
            && (float) $row['total_duration_ms'] > 0
            && (float) $row['progress_ms'] === (float) $row['total_duration_ms']
            && (string) ($row['rating_key'] ?? '') !== ''
            && (string) ($row['user']['server_user_id'] ?? '') !== ''
            && self::timestamp($row, 'started_at') > 0
            && self::timestamp($row, 'stopped_at') > 0;
    }

    /**
     * Tracearr may report an expired Silo session as watched with its entire
     * lifetime as viewing time. Only discard rows corroborated by the native
     * account's history. No title-only matching, no blanket short-play filter.
     * If mapping, API access or matching is ambiguous, preserve source data.
     */
    private static function excludeVerifiedExpirations(array $rows, PlaySource $source, SiloClient $silo, string $mapping): array
    {
        $suspects = array_filter($rows, self::possibleExpiration(...));
        if (!$suspects) {
            return $rows;
        }
        try {
            $servers = array_values(array_filter($source->servers(), static fn ($server) =>
                strtolower((string) ($server['server_type'] ?? '')) === 'silo'
                && ($mapping === '' || strcasecmp(trim((string) ($server['server_name'] ?? '')), $mapping) === 0)));
            if (count($servers) !== 1 || ($serverId = (string) ($servers[0]['server_id'] ?? '')) === '') {
                return $rows;
            }
            $accounts = [];
            foreach ($source->users() as $identity) {
                foreach ($identity['accounts'] ?? [] as $account) {
                    if ((string) ($account['server_id'] ?? '') !== $serverId) {
                        continue;
                    }
                    $local = (string) ($account['server_user_id'] ?? '');
                    $external = (string) ($account['external_user_id'] ?? '');
                    if ($local !== '' && $external !== '') {
                        $accounts[$local] = $external;
                    }
                }
            }
        } catch (\Throwable) {
            return $rows;
        }

        $byAccount = [];
        foreach ($suspects as $index => $row) {
            if ((string) ($row['server_id'] ?? '') !== $serverId) {
                continue;
            }
            $external = $accounts[(string) $row['user']['server_user_id']] ?? null;
            if ($external !== null) {
                $byAccount[$external][$index] = $row;
            }
        }
        foreach ($byAccount as $account => $plays) {
            $since = min(array_map(static fn ($row) => self::timestamp($row, 'started_at'), $plays)) - 2;
            try {
                $native = $silo->history((string) $account, 10000, $since);
            } catch (\Throwable) {
                continue;
            }
            $byItem = [];
            foreach ($native as $row) {
                $item = (string) ($row['media_item_id'] ?? '');
                $start = self::timestamp($row, 'started_at');
                if ($item !== '' && $start > 0) {
                    $byItem[$item][$start][] = $row;
                }
            }
            $matches = [];
            $claimed = [];
            foreach ($plays as $index => $row) {
                $start = self::timestamp($row, 'started_at');
                $end = self::timestamp($row, 'stopped_at');
                $platform = strtolower(trim((string) ($row['platform'] ?? '')));
                $candidates = [];
                for ($second = $start - 2; $second <= $start + 2; $second++) {
                    foreach ($byItem[(string) $row['rating_key']][$second] ?? [] as $candidate) {
                        $nativeEnd = self::timestamp($candidate, 'ended_at');
                        $nativePlatform = strtolower(trim((string) ($candidate['device_platform'] ?? '')));
                        if ($nativeEnd > 0 && abs($end - $nativeEnd) <= 2
                            && $platform !== '' && $platform === $nativePlatform) {
                            $candidates[] = $candidate;
                        }
                    }
                }
                if (count($candidates) !== 1) {
                    continue;
                }
                $candidate = $candidates[0];
                $id = (string) ($candidate['session_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $claimed[$id] = ($claimed[$id] ?? 0) + 1;
                if (self::expiredWithoutPlayback($candidate)) {
                    $matches[$index] = $id;
                }
            }
            foreach ($matches as $index => $id) {
                if ($claimed[$id] === 1) {
                    unset($rows[$index]);
                }
            }
        }

        return array_values($rows);
    }

    private static function timestamp(array $row, string $field): int
    {
        return strtotime((string) ($row[$field] ?? '')) ?: 0;
    }

    private static function key(array $row): ?string
    {
        // Other media servers already have their own chain semantics. Expand
        // only after reproducing fragmentation for those sources.
        if (strtolower((string) ($row['server_type'] ?? '')) !== 'silo') {
            return null;
        }
        $parts = [
            (string) ($row['server_id'] ?? ''),
            (string) ($row['user']['server_user_id'] ?? ''),
            (string) ($row['profile'] ?? ''),
            (string) ($row['media_type'] ?? ''),
            (string) ($row['rating_key'] ?? ''),
            trim((string) ($row['device'] ?? '')),
            (string) ($row['player'] ?? ''),
            (string) ($row['platform'] ?? ''),
            (string) ($row['product'] ?? ''),
        ];
        if ($parts[0] === '' || $parts[1] === '' || $parts[3] === '' || $parts[4] === '' || $parts[5] === '') {
            return null;
        }

        return json_encode($parts, JSON_INVALID_UTF8_SUBSTITUTE) ?: null;
    }

    private static function continues(array $previous, array $next): bool
    {
        $end = self::timestamp($previous, 'stopped_at');
        $start = self::timestamp($next, 'started_at');
        $nextEnd = self::timestamp($next, 'stopped_at');
        $previousStart = self::timestamp($previous, 'started_at');
        if (!$previousStart || $end <= $previousStart || $nextEnd <= $start
            || $start < $end || $start - $end > self::MAX_GAP_SECONDS || !empty($previous['watched'])) {
            return false;
        }
        foreach (['duration_ms', 'progress_ms', 'total_duration_ms'] as $field) {
            if (!is_numeric($previous[$field] ?? null) || !is_numeric($next[$field] ?? null)) {
                return false;
            }
        }
        $oldPosition = (int) $previous['progress_ms'];
        $position = (int) $next['progress_ms'];
        $duration = (int) $next['duration_ms'];
        $total = (int) $next['total_duration_ms'];
        if ($total <= 0 || $total !== (int) $previous['total_duration_ms'] || $oldPosition <= 0
            || $oldPosition >= $total || $position <= $oldPosition || $position > $total
            || (int) $previous['duration_ms'] <= 0 || $duration <= 0
            || $duration > ($nextEnd - $start) * 1000 + self::POSITION_TOLERANCE_MS) {
            return false;
        }

        // Tracearr exposes end position and watched time, not the initial
        // position. Infer continuity only when these agree closely.
        return abs(($position - $duration) - $oldPosition) <= self::POSITION_TOLERANCE_MS;
    }
}
