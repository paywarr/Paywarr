<?php

// Subscriptions laid out on one line of days. Only arithmetic: nothing is read here, so every design draws the same days.
// Each row: start and end in days from today (null: no end), len (days of a period, 0: does not repeat), stops (the day it
// stops when nobody pays, or null), late (its end has passed and it is not paid), ends (it will not be renewed).
// Returns the days shown and, for each row, bars and pins as percent of the width.
// $most: how many days ahead are shown at most; what ends later runs to the edge and is marked "far".
return function (array $rows, int $most = 92): array {
    $ends = array_map(fn (array $row): int => max((int) $row['end'], (int) ($row['stops'] ?? 0)), array_filter($rows, fn (array $row): bool => $row['end'] !== null));
    $far = min($most, max(38, ($ends ? max($ends) : 0) + 9));
    $from = -(int) round($far * .16);
    $days = $far - $from;
    // Where a day begins. Today's own half is what the needle stands on.
    $x = fn (int $day): float => round((max($from, min($far, $day)) - $from) / $days * 100, 3);
    $now = round($x(0) + 50 / $days, 3);

    foreach ($rows as &$row) {
        $bars = $pins = [];
        if ($row['end'] !== null && $row['late']) {
            $stops = $row['stops'] ?? 0;
            $bars[] = ['late', $x($row['end']), max(1.0, round($x(max($stops, 0)) - $x($row['end']), 3))];
            if ($row['stops'] !== null && $row['stops'] >= 0) {
                $pins[] = [$x($row['stops']), 'stops', $row['stops']];
            }
        } elseif ($row['end'] !== null) {
            $start = $x($row['start'] ?? $from);
            if ($start < $now) {
                $bars[] = ['used', $start, round($now - $start, 3)];
            }
            $bars[] = ['left', $now, max(.5, round($x($row['end']) - $now, 3))];
            if ($row['end'] < $far) {
                $pins[] = [$x($row['end']), $row['ends'] || !$row['len'] ? 'ends' : 'renews', $row['end']];
                if (!$row['ends'] && $row['len']) {
                    $bars[] = ['next', $x($row['end']), round(100 - $x($row['end']), 3)];
                    // Room for a word between two marks, or the later ones are left out.
                    for ($day = $row['end'] + $row['len'], $last = $x($row['end']); $day < $far; $day += $row['len']) {
                        if ($x($day) - $last > 9 && $x($day) < 96) {
                            $pins[] = [$last = $x($day), 'renews', $day];
                        }
                    }
                }
            }
        }
        $row += ['bars' => $bars, 'pins' => $pins, 'far' => $row['end'] !== null && !$row['late'] && $row['end'] >= $far];
    }
    unset($row);

    return ['from' => $from, 'to' => $far, 'days' => $days + 1, 'now' => $now, 'rows' => $rows, 'x' => $x];
};
