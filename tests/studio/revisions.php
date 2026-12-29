<?php

use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;

require __DIR__ . '/../../extensions/Others/PaywarrThemeStudio/Designs.php';

$first = Designs::revision('paywarr-default', null, [], 'paywarr-default');
foreach ([
    ['saved', [], 'paywarr-default'],
    ['discarded', [], 'paywarr-default'],
    [null, ['title' => 'New'], 'paywarr-default'],
    [null, [], 'paywarr-jade'],
] as $input) {
    if ($first === Designs::revision('paywarr-default', ...$input)) {
        throw new RuntimeException('An outdated editor still matches');
    }
}
if ($first === Designs::revision('paywarr-jade', null, [], 'paywarr-default')) {
    throw new RuntimeException('Revisions crossed designs');
}

$baseline = ['title' => 'Original', 'color' => 'red'];
$current = ['title' => 'First editor', 'color' => 'red'];
if (Designs::mergeDraftFields($baseline, ['title' => 'Original', 'color' => 'blue'], $current) !== ['title' => 'First editor', 'color' => 'blue']
    || Designs::mergeDraftFields($baseline, $baseline, $current) !== $current
    || Designs::mergeDraftFields($baseline, $current, $current) !== $current
    || Designs::mergeDraftFields($baseline, ['title' => 'Second editor', 'color' => 'red'], $current) !== null) {
    throw new RuntimeException('Draft changes were lost or a conflicting field was overwritten');
}
