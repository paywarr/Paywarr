<?php

namespace Paymenter\Extensions\Others\PaywarrStats;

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

    public static function tracearr(array $rows): array
    {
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
