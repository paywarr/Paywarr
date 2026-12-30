<?php

/**
 * The names a Config Option can carry: Paywarr's own, what each takes, and what another extension adds.
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Servers\Paywarr\Admin\OptionVariables;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

test('option variables: every name Paywarr reads is listed, and nothing else', function () {
    $constants = (new ReflectionClass(Paywarr::class))->getConstants(ReflectionClassConstant::IS_PUBLIC);
    $read = array_values(array_filter($constants, fn ($name) => str_ends_with($name, '_OPTION'), ARRAY_FILTER_USE_KEY));
    same([], array_values(array_filter($read, fn ($name) => OptionVariables::known($name) === null)), 'all known');
    same([], array_values(array_diff(array_keys(OptionVariables::all()), $read)), 'none made up');
    same('requests', OptionVariables::known('seerr'), 'the old name');
    same(null, OptionVariables::known('max_streams'), 'a product setting is not an option');
});
test('option variables: a value is checked as the engine reads it', function () {
    foreach (['10/30', '5', 'unlimited', 'ja', 'nej', 'No', ''] as $value) {
        same(null, OptionVariables::problem('requests', $value), $value);
    }
    ok(OptionVariables::problem('seerr', 'lots') !== null, 'not a limit');
    same(null, OptionVariables::problem('extra_users', '2'), 'a number');
    ok(OptionVariables::problem('extra_users', '-1') !== null, 'below zero');
    same(null, OptionVariables::problem('my_own_name', 'anything'), 'a name of your own takes anything');
});
test('option variables: every offered value is one that works', function () {
    foreach (OptionVariables::all() as $name => $variable) {
        foreach (OptionVariables::values($name, []) as $value) {
            same(null, OptionVariables::problem($name, $value), "$name: $value");
        }
    }
});
test('option variables: another extension adds its own and cannot replace Paywarr\'s', function () {
    $before = Event::$listeners;
    Event::listen(OptionVariables::EVENT, fn () => ['backup_slots' => ['label' => 'Backups', 'group' => 'Backups', 'values' => ['1', '5']], 'requests' => ['label' => 'Taken over'], 'seerr' => ['label' => 'Taken over'], 'broken' => ['about' => 'no label']]);
    try {
        $all = OptionVariables::all();
        same('Backups', $all['backup_slots']['label'] ?? null, 'added');
        same(['1', '5'], OptionVariables::values('backup_slots', []), 'its values');
        ok(isset(OptionVariables::choices([])['Backups']['backup_slots']), 'in its own group');
        ok($all['requests']['label'] !== 'Taken over', 'ours stays');
        same('requests', OptionVariables::known('seerr'), 'the old name stays ours');
        ok(!isset($all['broken']), 'without a label it is left out');
    } finally {
        Event::$listeners = $before;
    }
});
