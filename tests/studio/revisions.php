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
