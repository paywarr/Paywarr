<?php

// On which day something happens to each subscription, for the rows of calendar.php. Arithmetic only.
// Returns day (from today) => a list of [kind, row]; kind: pay (to be paid again), goes (a new free period), ends or stops.
return function (array $rows, int $from, int $to): array {
    $days = [];
    foreach ($rows as $row) {
        if ($row['end'] === null) {
            continue;
        }
        if ($row['late']) {
            // Already past its end: only the day it stops is left. No day when it has stopped.
            if ($row['stops'] !== null) {
                $days[max(0, $row['stops'])][] = ['stops', $row];
            }
            continue;
        }
        $repeats = $row['len'] > 0 && !$row['ends'];
        for ($at = $row['end']; $at <= $to; $at += $row['len']) {
            $days[$at][] = [$repeats ? ($row['amount'] > 0 ? 'pay' : 'goes') : 'ends', $row];
            if (!$repeats) {
                break;
            }
        }
    }

    return array_filter($days, fn (int $at): bool => $at >= $from && $at <= $to, ARRAY_FILTER_USE_KEY);
};
