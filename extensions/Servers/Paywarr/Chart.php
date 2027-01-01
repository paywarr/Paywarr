<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/** What every line chart in the admin is drawn with. Colors are the page's own: --pw-chart-1 to -4 (Paywarr Console), or the panel's. */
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
    public static function line(array $values, float $top, bool $area = false): string
    {
        $path = '';
        $part = [];
        foreach ([...$values, null] as $i => $value) {
            if ($value !== null) {
                $part[] = [$i + .5, round(100 * (1 - max(0, $value) / $top), 2)];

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
}
