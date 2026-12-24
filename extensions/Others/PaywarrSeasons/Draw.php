<?php

namespace Paymenter\Extensions\Others\PaywarrSeasons;

/**
 * What a customer gets when a door opens, with limits around the calendar's own draw (Calendar::pick): how many
 * of a gift there are, how many one customer can get, a budget for the whole calendar and a promise ("at least a
 * Rare gift by door 20"). Pure: the caller tells what was given and keeps the result, so a simulation and a real
 * opening ask the same question. Without limits the answer is Calendar::pick's, draw for draw.
 *
 * Used by the simulation, and by ChristmasCalendar::open() when the ledger is on (Ledger); off, doors draw without limits.
 */
final class Draw
{
    /** given: gift => how many in all; mine: the same for this customer; spent: in free days; best: this customer's highest rarity (Calendar::rank). */
    public const START = ['given' => [], 'mine' => [], 'spent' => 0.0, 'best' => -1];

    /** "days:7": a gift as the limits name it. */
    public static function key(array $gift): string
    {
        return $gift['type'] . ':' . (int) ($gift['amount'] ?? 0);
    }

    /** @return array{stock: array<string, int>, each: array<string, int>, budget: float, promise: ?array{rarity: string, day: int}, instead: string} */
    public static function limits(?array $stored): array
    {
        $counts = fn (mixed $list) => array_map(intval(...), array_filter((array) $list, fn ($n, $key) => is_numeric($n) && (int) $n >= 0
            && preg_match('/^(\w+):\d+$/', (string) $key, $m) && isset(Calendar::TYPES[$m[1]]) && !in_array($m[1], Calendar::NOT_GIFTS, true), ARRAY_FILTER_USE_BOTH));
        $promise = (array) ($stored['promise'] ?? []);
        $day = (int) ($promise['day'] ?? 0);

        return ['stock' => $counts($stored['stock'] ?? []), 'each' => $counts($stored['each'] ?? []), 'budget' => max(0.0, round((float) ($stored['budget'] ?? 0), 2)),
            'promise' => isset(Calendar::RARITIES[$promise['rarity'] ?? '']) && $day >= 1 && $day <= 24 ? ['rarity' => (string) $promise['rarity'], 'day' => $day] : null,
            'instead' => ($stored['instead'] ?? '') === 'pool' ? 'pool' : 'note'];
    }

    /**
     * @param  callable(int, int): int  $random
     * @return array{gift: array{type: string, amount: int, rarity?: string}, why: ?string} why: null as planned, 'promise', or the limit that changed it ('stock', 'each', 'budget')
     */
    public static function gift(array $door, int $day, array $rules, array $limits, array $state, bool $subscriber, callable $random): array
    {
        $door = Calendar::withPool($door, $rules['pool']);
        $rareOnly = $day === 24 && $rules['eve_rare'];
        $why = null;
        if ($door['type'] === 'surprise') {
            $all = $door['choices'];
            $door['choices'] = array_values(array_filter($all, fn ($choice) => self::stops($choice, $limits, $state) === null));
            $promise = $limits['promise'];
            if ($promise !== null && $day === $promise['day'] && $state['best'] < Calendar::rank($promise['rarity'])) {
                $good = array_values(array_filter($door['choices'], fn ($choice) => Calendar::rank(Calendar::rarity($choice)) >= Calendar::rank($promise['rarity'])
                    && Calendar::pick($choice, $rules['off'], $subscriber, $random)['type'] !== 'note'));
                [$door['choices'], $why] = $good ? [$good, 'promise'] : [$door['choices'], null];
            }
            if ($door['choices'] !== [] || $all === []) {
                return ['gift' => Calendar::pick($door, $rules['off'], $subscriber, $random, $rareOnly), 'why' => $why];
            }
            $why = self::stops($all[0], $limits, $state);
        } elseif (($why = self::stops($door, $limits, $state)) === null) {
            return ['gift' => Calendar::pick($door, $rules['off'], $subscriber, $random, $rareOnly), 'why' => null];
        }
        // The door's own gift cannot be given: a greeting, or one of the pool that still can.
        $pool = $limits['instead'] === 'pool' ? array_values(array_filter($rules['pool'], fn ($choice) => self::stops($choice, $limits, $state) === null)) : [];

        return ['gift' => $pool ? Calendar::pick(['type' => 'surprise', 'choices' => $pool], $rules['off'], $subscriber, $random) : ['type' => 'note', 'amount' => 0], 'why' => $why];
    }

    /** The limit that stops a gift, or null. */
    public static function stops(array $gift, array $limits, array $state): ?string
    {
        $key = self::key($gift);

        return match (true) {
            $gift['type'] === 'note' => null,
            isset($limits['stock'][$key]) && ($state['given'][$key] ?? 0) >= $limits['stock'][$key] => 'stock',
            isset($limits['each'][$key]) && ($state['mine'][$key] ?? 0) >= $limits['each'][$key] => 'each',
            $limits['budget'] > 0 && $state['spent'] + Rewards::estimate($gift) > $limits['budget'] + 1e-9 => 'budget',
            default => null,
        };
    }

    /** The state once a gift is given. */
    public static function after(array $state, array $gift): array
    {
        if ($gift['type'] === 'note') {
            return $state;
        }
        $key = self::key($gift);
        $state['given'][$key] = ($state['given'][$key] ?? 0) + 1;
        $state['mine'][$key] = ($state['mine'][$key] ?? 0) + 1;
        $state['spent'] += Rewards::estimate($gift);
        $state['best'] = max($state['best'], Calendar::rank(Calendar::rarity($gift)));

        return $state;
    }
}
