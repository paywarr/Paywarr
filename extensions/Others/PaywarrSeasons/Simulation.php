<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A whole December with made-up customers, through the rules a real opening uses (Draw). It reads and writes
 * nothing: no database, no gifts, no stock. The same seed gives the same December.
 */
final class Simulation
{
    /**
     * @param  array<int, array<string, mixed>>  $plan
     * @param  array{customers: int, turnout: int, subscribers: int}  $who  turnout and subscribers in percent
     */
    public static function run(array $plan, array $rules, array $limits, array $who, int $seed): array
    {
        $dice = new Randomizer(new Mt19937($seed));
        $random = fn (int $min, int $max) => $dice->getInt($min, $max);
        $people = array_fill(0, max(1, min(5000, $who['customers'])), ['mine' => [], 'best' => -1, 'value' => 0.0, 'discount' => 0, 'opened' => 0]);
        $subscribers = (int) round(count($people) * $who['subscribers'] / 100);
        $given = $gifts = $days = $why = [];
        $spent = 0.0;
        $opened = $codes = 0;
        foreach ($plan as $day => $door) {
            $before = $spent;
            $chances = [true => self::chances($door, $day, $rules, true), false => self::chances($door, $day, $rules, false)];
            foreach ($dice->shuffleArray(array_keys($people)) as $i) {
                if ($random(1, 100) > $who['turnout']) {
                    continue;
                }
                $subscriber = $i < $subscribers;
                if (!$subscriber && !$rules['everyone']) {
                    continue;
                }
                $me = $people[$i];
                $got = Draw::gift($door, $day, $rules, $limits, ['given' => $given, 'mine' => $me['mine'], 'spent' => $spent, 'best' => $me['best']], $subscriber, $random);
                ['given' => $given, 'mine' => $me['mine'], 'spent' => $spent, 'best' => $me['best']] = Draw::after(['given' => $given, 'mine' => $me['mine'], 'spent' => $spent, 'best' => $me['best']], $got['gift']);
                $me['value'] += Rewards::estimate($got['gift']);
                $me['opened']++;
                if ($got['gift']['type'] === 'discount') {
                    // Only the biggest discount is kept until the next invoice.
                    $me['discount'] = max($me['discount'], $got['gift']['amount']);
                }
                $codes += in_array($got['gift']['type'], ['code', 'friend'], true) ? $got['gift']['amount'] : 0;
                $people[$i] = $me;
                $opened++;
                foreach ($chances[$subscriber] as $key => $chance) {
                    $gifts[$key] ??= ['given' => 0, 'expected' => 0.0, 'out' => null];
                    $gifts[$key]['expected'] += $chance;
                }
                $key = Draw::key($got['gift']);
                $gifts[$key] ??= ['given' => 0, 'expected' => 0.0, 'out' => null];
                $gifts[$key]['given']++;
                if (isset($limits['stock'][$key]) && $gifts[$key]['given'] >= $limits['stock'][$key]) {
                    $gifts[$key]['out'] ??= $day;
                }
                if ($got['why'] !== null) {
                    $why[$got['why']] = ($why[$got['why']] ?? 0) + 1;
                }
            }
            $days[$day] = round($spent - $before, 1);
        }
        uksort($gifts, fn ($a, $b) => [$gifts[$b]['given'], $a] <=> [$gifts[$a]['given'], $b]);
        $values = array_column(array_filter($people, fn ($me) => $me['opened'] > 0), 'value') ?: [0.0];
        sort($values);

        return ['seed' => $seed, 'customers' => count($people), 'opened' => $opened, 'gifts' => $gifts, 'days' => $days, 'value' => round($spent, 1), 'why' => $why,
            'each' => ['low' => round($values[(int) floor((count($values) - 1) * .1)], 1), 'middle' => round($values[intdiv(count($values) - 1, 2)], 1), 'high' => round($values[(int) floor((count($values) - 1) * .9)], 1)],
            'discounts' => array_sum(array_column($people, 'discount')), 'codes' => $codes];
    }

    /** What a door gives without limits: gift => chance, from the same weights the draw uses. @return array<string, float> */
    public static function chances(array $door, int $day, array $rules, bool $subscriber): array
    {
        $door = Calendar::withPool($door, $rules['pool']);
        $rareOnly = $day === 24 && $rules['eve_rare'];
        $total = 0;
        Calendar::pick($door, $rules['off'], $subscriber, function (int $min, int $max) use (&$total) {
            return $total = $max;
        }, $rareOnly);
        if ($total === 0) {
            return [Draw::key(Calendar::pick($door, $rules['off'], $subscriber, fn () => 1, $rareOnly)) => 1.0];
        }
        $chances = [];
        for ($roll = 1; $roll <= $total; $roll++) {
            $key = Draw::key(Calendar::pick($door, $rules['off'], $subscriber, fn () => $roll, $rareOnly));
            $chances[$key] = ($chances[$key] ?? 0) + 1 / $total;
        }

        return $chances;
    }

    /**
     * What the owner should know before the calendar opens.
     *
     * @return list<array{tone: string, text: string, with: array<string, int|string>}> tone: bad (fix it), warn (look at it)
     */
    public static function advice(array $plan, array $rules, array $limits, array $run): array
    {
        $say = [];
        $add = function (string $tone, string $text, array $with = []) use (&$say): void {
            $say[] = ['tone' => $tone, 'text' => $text, 'with' => $with];
        };
        $promise = $limits['promise'];
        if ($promise !== null) {
            $door = Calendar::withPool($plan[$promise['day']], $rules['pool']);
            $good = array_filter($door['choices'] ?? [], fn ($c) => Calendar::rank(Calendar::rarity($c)) >= Calendar::rank($promise['rarity']) && !in_array($c['type'], $rules['off'], true));
            if (!$good) {
                $add('bad', 'The promise cannot be kept: door :day has no such gift to draw. Make it a Random door, or a surprise with one.', ['day' => $promise['day']]);
            }
        }
        $off = array_keys(array_filter($plan, fn ($door) => in_array($door['type'], $rules['off'], true)));
        if ($off) {
            $add('bad', 'Door :days only gives a greeting: its gift is turned off.', ['days' => implode(', ', $off)]);
        }
        foreach ($run['gifts'] as $key => $gift) {
            if ($gift['out'] !== null) {
                $add('warn', ':gift runs out on December :day. Later doors give something else.', ['gift' => $key, 'day' => $gift['out']]);
            }
        }
        foreach (array_diff_key($limits['stock'], $run['gifts']) as $key => $n) {
            $add('warn', ':gift has a stock, but no door can give it.', ['gift' => $key]);
        }
        if (($run['why']['budget'] ?? 0) > 0) {
            $add('warn', 'The budget is used up before Christmas: :n openings gave something else.', ['n' => $run['why']['budget']]);
        }
        if ($rules['everyone']) {
            $add('warn', 'Everyone with an account can open doors. New accounts are free, so codes can be collected with many accounts.');
        }

        return $say;
    }
}
