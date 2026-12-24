<?php

// Draw (limits around the calendar's own draw) and Simulation. Included by run.php.

use Paymenter\Extensions\Others\PaywarrSeasons\Calendar;
use Paymenter\Extensions\Others\PaywarrSeasons\Draw;
use Paymenter\Extensions\Others\PaywarrSeasons\Simulation;

$dice = function (int $seed): callable {
    $r = new Random\Randomizer(new Random\Engine\Mt19937($seed));

    return fn (int $min, int $max) => $r->getInt($min, $max);
};
$rules = Calendar::rules(['eve_rare' => true, 'off' => ['friend']]);
$plan = Calendar::plan([3 => ['type' => 'random', 'text' => ''], 24 => ['type' => 'random', 'text' => '']]);

// Without limits the answer is today's, draw for draw.
$same = true;
for ($seed = 0; $seed < 400; $seed++) {
    foreach ($plan as $day => $door) {
        foreach ([true, false] as $subscriber) {
            $now = Calendar::pick(Calendar::withPool($door, $rules['pool']), $rules['off'], $subscriber, $dice($seed), $day === 24 && $rules['eve_rare']);
            $same = $same && $now === Draw::gift($door, $day, $rules, Draw::limits(null), Draw::START, $subscriber, $dice($seed))['gift'];
        }
    }
}
ok($same, 'no limits: the same gift as Calendar::pick for the same dice');

// Limits are cleaned: only gifts, whole numbers, a real rarity and door.
same(['stock' => ['days:7' => 3], 'each' => [], 'budget' => 0.0, 'promise' => null, 'instead' => 'note'],
    Draw::limits(['stock' => ['days:7' => '3', 'nonsense' => 4, 'days:1' => -1, 'days:2' => 'x'], 'budget' => -5, 'promise' => ['rarity' => 'golden', 'day' => 20], 'instead' => 'money']), 'limits are cleaned');

$surprise = ['type' => 'surprise', 'amount' => 0, 'text' => '', 'choices' => [['type' => 'days', 'amount' => 1, 'weight' => 99], ['type' => 'days', 'amount' => 7, 'weight' => 1]]];
$open = Calendar::rules([]);
$give = fn (array $door, array $limits, array $state = [], int $day = 5, int $seed = 1) => Draw::gift($door, $day, $open, Draw::limits($limits), $state + Draw::START, true, $dice($seed));
same(['type' => 'days', 'amount' => 7], $give($surprise, ['stock' => ['days:1' => 10]], ['given' => ['days:1' => 10]])['gift'], 'a gift that ran out is not drawn');
same(['type' => 'days', 'amount' => 7], $give($surprise, ['each' => ['days:1' => 2]], ['mine' => ['days:1' => 2]])['gift'], 'a customer has had enough of a gift');
same(['type' => 'days', 'amount' => 1], $give($surprise, ['budget' => 100], ['spent' => 97.0])['gift'], 'a gift over the budget is not drawn');
$out = $give($surprise, ['budget' => 100], ['spent' => 100.0]);
same([['type' => 'note', 'amount' => 0], 'budget'], [$out['gift'], $out['why']], 'nothing fits: a greeting, and why');
$week = ['type' => 'days', 'amount' => 7, 'text' => ''];
$out = $give($week, ['stock' => ['days:7' => 5], 'instead' => 'pool'], ['given' => ['days:7' => 5]]);
ok($out['why'] === 'stock' && $out['gift']['type'] !== 'note' && $out['gift'] !== ['type' => 'days', 'amount' => 7], 'a fixed door that ran out gives one of the gift pool');
$rare = true;
for ($seed = 0; $seed < 50; $seed++) {
    $rare = $rare && Calendar::rank(Calendar::rarity($give($surprise, ['promise' => ['rarity' => 'rare', 'day' => 20]], ['best' => 0], 20, $seed)['gift'])) >= 2;
}
ok($rare, 'the promise: no Rare gift before door 20, so door 20 draws one');
ok($give($surprise, ['promise' => ['rarity' => 'rare', 'day' => 20]], ['best' => 2], 20, 3)['gift']['amount'] === 1, 'the promise is kept already: the usual draw');

// The state after a gift.
$state = Draw::after(Draw::after(Draw::START, ['type' => 'days', 'amount' => 7]), ['type' => 'note', 'amount' => 0]);
same([['days:7' => 1], ['days:7' => 1], 7.0, 3], [$state['given'], $state['mine'], $state['spent'], $state['best']], 'what was given is counted; a greeting is not a gift');

// Simulation: the same seed gives the same answer, limits hold, nothing outside is touched.
$who = ['customers' => 300, 'turnout' => 80, 'subscribers' => 100];
$run = fn (array $limits, int $seed = 7) => Simulation::run($plan, $open, Draw::limits($limits), $who, $seed);
same($run([]), $run([]), 'a seed gives the same answer again');
ok($run([]) !== $run([], 8), 'another seed gives another');
$r = $run(['stock' => ['days:5' => 4]]);
same(4, $r['gifts']['days:5']['given'], 'the stock holds');
ok($r['gifts']['days:5']['out'] !== null, 'and the day it ran out is named');
$r = $run(['budget' => 500]);
ok($r['value'] <= 500.0, 'the budget holds');
$r = $run([]);
same($r['opened'], array_sum(array_column($r['gifts'], 'given')), 'every opening is counted once');
ok(abs($r['opened'] - 300 * 24 * .8) < 300, 'the turnout is what was asked for');
$far = 0;
foreach (Simulation::run([1 => $surprise], $open, Draw::limits([]), ['customers' => 20000, 'turnout' => 100, 'subscribers' => 100], 3)['gifts'] as $gift) {
    $far = max($far, abs($gift['given'] - $gift['expected']) / 20000);
}
ok($far < .005, '20,000 openings come within half a percent of the weights');
$words = fn (array $limits, ?array $doors = null, ?array $rules = null) => implode(' ', array_column(Simulation::advice($doors ?? $plan, $rules ?? $open, Draw::limits($limits), Simulation::run($doors ?? $plan, $rules ?? $open, Draw::limits($limits), $who, 7)), 'text'));
ok(str_contains($words(['promise' => ['rarity' => 'rare', 'day' => 5]]), 'cannot'), 'a promise on a door with one fixed gift is refused');
ok(str_contains($words(['stock' => ['days:5' => 4]]), 'runs out'), 'a gift that runs out is told');
ok(str_contains($words([], null, Calendar::rules(['off' => ['days']])), 'turned off'), 'doors with a gift that is off are told');

// The Northern Lights: every door, gift and rarity has its picture, and staff see a cut for every kind of gift.
require_once __DIR__ . '/../../extensions/Others/PaywarrSeasons/NorthernLights.php';
$lights = \Paymenter\Extensions\Others\PaywarrSeasons\NorthernLights::class;
$art = ['chain', ...array_map(fn ($rarity) => 'rank-' . $rarity, array_keys(Calendar::RARITIES)), ...array_map(fn ($cut) => 'gift-' . $cut, array_values($lights::ART))];
foreach (range(1, 24) as $d) { array_push($art, "frame-$d", "leaf-$d", "s-frame-$d", "s-leaf-$d"); }
same([], array_values(array_filter($art, fn ($name) => !is_file(__DIR__ . '/../../extensions/Others/PaywarrSeasons/lights/' . $name . '.webp'))), 'lights: every picture exists');
same([], array_values(array_diff(array_keys(Calendar::TYPES), array_keys($lights::ART))), 'lights: every kind of gift has a picture');
same([], array_values(array_diff($lights::ART, array_keys($lights::CUTS))), 'lights: every kind of gift has a cut');
