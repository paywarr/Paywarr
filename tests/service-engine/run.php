<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\ServiceEngine\OperationPolicy;

require __DIR__ . '/../../extensions/Servers/Paywarr/ServiceEngine/OperationPolicy.php';

function check(mixed $expected, mixed $actual, string $description): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($description . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function rejects(callable $run, string $description): void
{
    try {
        $run();
    } catch (InvalidArgumentException) {
        return;
    }
    throw new RuntimeException($description . ': invalid input was accepted');
}

$connection = str_repeat('a', 64);
$key = OperationPolicy::key(10, 'provision', 2, $connection, '1.2');
check(64, strlen($key), 'operation key is a digest');
check($key, OperationPolicy::key(10, 'provision', 2, $connection, '1.2'), 'same operation has same key');
foreach ([
    OperationPolicy::key(11, 'provision', 2, $connection, '1.2'),
    OperationPolicy::key(10, 'resume', 2, $connection, '1.2'),
    OperationPolicy::key(10, 'provision', 3, $connection, '1.2'),
    OperationPolicy::key(10, 'provision', 2, str_repeat('b', 64), '1.2'),
    OperationPolicy::key(10, 'provision', 2, $connection, '1.3'),
] as $other) {
    check(false, $key === $other, 'different target or generation gets a distinct key');
}
check(64, strlen(OperationPolicy::key(10, 'provision', 2, $connection, '')), 'legacy unsuffixed grant is supported');
rejects(fn () => OperationPolicy::key(0, 'provision', 2, $connection, '1'), 'invalid service');
rejects(fn () => OperationPolicy::key(10, 'provision', 0, $connection, '1'), 'invalid generation');
rejects(fn () => OperationPolicy::key(10, 'delete_everything', 2, $connection, '1'), 'unknown action');
rejects(fn () => OperationPolicy::key(10, 'provision', 2, 'https://secret.example', '1'), 'unverified connection fingerprint');
rejects(fn () => OperationPolicy::key(10, 'provision', 2, $connection, "1\n2"), 'invalid grant key');

foreach (['pending', 'retryable_failure'] as $state) {
    check('start', OperationPolicy::dispatchDecision($state, 2, 2, true), 'authorized matching operation');
    check('hold', OperationPolicy::dispatchDecision($state, 2, 2, false), 'unauthorized operation');
    check('hold', OperationPolicy::dispatchDecision($state, 2, 2, null), 'unknown authorization');
    check('hold', OperationPolicy::dispatchDecision($state, 2, null, true), 'unknown generation');
    check('hold', OperationPolicy::dispatchDecision($state, 3, 2, true), 'future generation cannot run');
    check('supersede', OperationPolicy::dispatchDecision($state, 2, 3, true), 'obsolete generation cannot run');
}
foreach (['succeeded', 'permanent_failure', 'superseded'] as $state) {
    check('no_op', OperationPolicy::dispatchDecision($state, 2, 2, true), 'terminal state cannot be dispatched');
}
check('wait', OperationPolicy::dispatchDecision('running', 2, 3, true), 'do not discard an in-flight older write');
check('wait', OperationPolicy::dispatchDecision('running', 2, 2, true), 'second worker must not dispatch running operation');
check('hold', OperationPolicy::dispatchDecision('manual_review', 2, 3, true), 'newer generation cannot erase unresolved write');
rejects(fn () => OperationPolicy::dispatchDecision('unknown', 2, 2, true), 'unknown state');
rejects(fn () => OperationPolicy::dispatchDecision('pending', -1, 2, true), 'invalid operation generation');
rejects(fn () => OperationPolicy::dispatchDecision('pending', 2, 0, true), 'invalid current generation');

check('succeeded', OperationPolicy::recordOutcome('running', 'confirmed_success'), 'confirmed operation outcome');
check('retryable_failure', OperationPolicy::recordOutcome('running', 'confirmed_no_effect_retryable'), 'safe retry only with proof of no effect');
check('permanent_failure', OperationPolicy::recordOutcome('running', 'confirmed_no_effect_permanent'), 'confirmed terminal failure');
check('manual_review', OperationPolicy::recordOutcome('running', 'unknown'), 'ambiguous remote write requires review');
check('manual_review', OperationPolicy::recoverInterrupted('running'), 'interrupted write cannot automatically retry');
rejects(fn () => OperationPolicy::recordOutcome('pending', 'confirmed_success'), 'cannot complete undispatched operation');
rejects(fn () => OperationPolicy::recordOutcome('manual_review', 'confirmed_no_effect_retryable'), 'manual review requires a separate reconciliation contract');
rejects(fn () => OperationPolicy::recordOutcome('running', 'timeout'), 'unclassified evidence cannot authorize retry');
rejects(fn () => OperationPolicy::recoverInterrupted('succeeded'), 'completed operation cannot be recovered as interrupted');

echo "Service Engine operation policy: all contract checks passed.\n";
