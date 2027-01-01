<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Closure;

/** What every chart in the admin is drawn with; parts/chart.blade.php shows it. Colors are the page's own: --pw-chart-1 to -4 (Paywarr Console), or the panel's. */
class Chart
{
    /** A round number at or above the highest. */
    public static function top(array $values): float
    {
        $max = max([0, ...array_filter($values, fn ($value) => $value !== null)]);
        if ($max <= 0) {
            return 1;
        }
        $step = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $times) {
            if ($max <= $times * $step) {
                return $times * $step;
            }
        }

        return 10 * $step;
    }

    /**
     * An SVG path over a box as wide as there are values and 100 high: straight from one to the next, so that nothing is drawn
     * that was not counted, and broken where there is none (null).
     */
    public static function line(array $values, float $top, bool $area = false, float $bottom = 0): string
    {
        $path = '';
        $part = [];
        foreach ([...$values, null] as $i => $value) {
            if ($value !== null) {
                $part[] = [$i + .5, self::down($value, $top, $bottom)];

                continue;
            }
            if ($part) {
                $points = implode('L', array_map(fn (array $at) => "$at[0] $at[1]", $part));
                $path .= $area ? 'M' . $part[0][0] . ' 100L' . $points . 'L' . end($part)[0] . ' 100Z' : "M$points" . (count($part) === 1 ? 'h.01' : '');
            }
            $part = [];
        }

        return $path;
    }

    /** How far down the box a value is, in percent. */
    private static function down(float $value, float $top, float $bottom = 0): float
    {
        return round(100 * (1 - (max($bottom, $value) - $bottom) / ($top - $bottom)), 2);
    }

    /**
     * Where a line's scale begins and ends. From zero when the values reach down near it; else just around them, because a
     * change of 2% can't be seen from zero. Bars always begin at zero. @return array{float, float}
     */
    public static function range(array $values): array
    {
        $known = array_filter($values, fn ($value) => $value !== null);
        [$low, $high] = $known ? [min($known), max($known)] : [0, 0];
        if ($low <= 0 || $low < $high / 2) {
            return [0, self::top($values)];
        }
        // Never closer than 4% of the value, or a change of nothing would look like one.
        $step = self::top([max($high - $low, $high * .04) / 2]);
        $bottom = max(0, floor($low / $step) * $step);

        return [$bottom, $bottom + 2 * $step * max(1, ceil(($high - $bottom) / (2 * $step)))];
    }

    /**
     * Days in bars of $size days, counted from the last one; what is left over goes with the first. A bar whose days were not
     * all counted says so, and one without any is a gap.
     *
     * @param  array<string, ?float>  $days
     * @return list<array{from: string, to: string, value: ?float, counted: int, days: int}>
     */
    public static function group(string $how, array $days, int $size): array
    {
        $first = $size + count($days) % $size;
        $groups = count($days) <= $size ? [$days] : [array_slice($days, 0, $first, true), ...array_chunk(array_slice($days, $first, null, true), $size, true)];

        return array_map(fn (array $group) => ['from' => array_key_first($group), 'to' => array_key_last($group), 'value' => DailyFigures::whole($how, $group),
            'counted' => count(array_filter($group, fn ($value) => $value !== null)), 'days' => count($group)], array_values(array_filter($groups)));
    }

    /** What a stacked bar is filled with: its parts from below, with a hair of the card between them. */
    public static function stack(array $parts): string
    {
        $at = 0;
        $stops = [];
        foreach ($parts as [$place, , $share]) {
            $color = $place === 'rest' ? 'var(--i-soft)' : 'var(--i-' . ($place === 1 ? 'chart' : $place) . ')';
            $stops[] = $color . ' ' . ($at ? "calc($at% + 1px)" : '0') . ' ' . ($at + $share >= 99.9 ? '100%' : 'calc(' . ($at = round($at + $share, 2)) . '% - 1px)');
            if (!str_ends_with(end($stops), ' 100%')) {
                $stops[] = "var(--i-card) calc($at% - 1px) calc($at% + 1px)";
            }
        }

        return 'linear-gradient(to top,' . implode(',', $stops) . ')';
    }

    /**
     * A chart for parts/chart.blade.php. A point: at (said in full), tick (under the chart), value (null: not counted), and when
     * there is one before, down (drawn below zero), note, key (what a click opens, and its first day), to (its last),
     * and parts (what a bar is stacked of, from below: place, name, share of the bar, what it says).
     *
     * @param  list<array<string, mixed>>  $points
     * @param  Closure(?float): string  $say
     */
    public static function plot(array $points, Closure $say, bool $line = false): array
    {
        $of = fn (string $what) => array_map(fn (array $point) => $point[$what] ?? null, $points);
        [$values, $before, $down] = [$of('value'), $of('before'), $of('down')];
        $n = count($points);
        [$bottom, $top] = $line ? self::range([...$values, ...$before]) : [0, self::top([...$values, ...$before, ...$down])];
        $below = array_filter($down) !== [];
        $gaps = [];
        foreach ($values as $i => $value) {
            if ($value === null) {
                $last = array_key_last($gaps);
                if ($last !== null && $gaps[$last][1] === $i - 1) {
                    $gaps[$last][1] = $i;
                } else {
                    $gaps[] = [$i, $i];
                }
            }
        }
        $every = $n <= 8 ? 1 : (int) ceil($n / 6);

        return ['form' => $line ? 'line' : 'bars', 'n' => $n, 'gaps' => $gaps, 'below' => $below, 'compared' => array_filter($before, fn ($value) => $value !== null) !== [],
            'points' => array_map(fn (array $point) => ['at' => $point['at'], 'say' => $say($point['value']), 'before' => isset($point['before']) ? $say($point['before']) : null,
                'down' => isset($point['down']) ? $say($point['down']) : null, 'note' => $point['note'] ?? null, 'part' => isset($point['note']) && !isset($point['down']), 'key' => $point['key'] ?? null, 'to' => $point['to'] ?? null, 'parts' => $point['parts'] ?? null,
                'y' => $point['value'] === null ? null : self::down($point['value'], $top, $bottom), 'was' => isset($point['before']) ? self::down($point['before'], $top, $bottom) : null,
                'low' => isset($point['down']) ? round(100 * $point['down'] / $top, 2) : null], $points),
            'line' => $line ? self::line($values, $top, false, $bottom) : '', 'area' => $line && $bottom == 0 ? self::line($values, $top, true) : '',
            'before' => $line ? self::line($before, $top, false, $bottom) : '',
            'scale' => $below ? [$say($top), $say(0), $say($top)] : [$say($top), $say(($top + $bottom) / 2), $say($bottom)],
            'axis' => array_values(array_filter(array_map(fn (int $i) => ($n - 1 - $i) % $every === 0 && ($points[$i]['tick'] ?? '') !== '' ? [$i, $points[$i]['tick']] : null, array_keys($points))))];
    }
}
