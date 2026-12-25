<?php

// The member's services for a dashboard: a row of records.php each, with what the media servers say of it in "media" (null for everything else).
// What is watched comes first, then what ends first. In a view: @php($mine = (require base_path('themes/paywarr/data/subscriptions.php'))())
return function (): array {
    $media = (require __DIR__ . '/media.php')();
    $overview = (require __DIR__ . '/overview.php')();
    $record = (require __DIR__ . '/records.php')['service'];
    $watch = array_map(fn (array $row): array => $record($row['service']) + ['media' => array_diff_key($row, ['service' => 1])], $media['services']);
    $rows = array_merge($watch, array_map(fn (array $row): array => $row + ['media' => null], array_filter($overview['renewals'], fn (array $row): bool => !in_array($row['url'], array_column($watch, 'url'), true))));
    $rank = fn (array $row): array => [$row['tone'] === 'success' ? 0 : 1, ($row['media']['servers'] ?? []) ? 0 : 1, ($row['media']['extra'] ?? false) ? 1 : 0, $row['days'] ?? PHP_INT_MAX];
    usort($rows, fn (array $a, array $b): int => $rank($a) <=> $rank($b));

    return $rows;
};
