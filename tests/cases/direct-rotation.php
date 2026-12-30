<?php

use Paymenter\Extensions\Servers\Paywarr\Paywarr;

test('hourly direct reconciliation resumes from the first skipped reservation', function () {
    $method = new ReflectionMethod(Paywarr::class, 'pendingDirect');
    $records = [
        'new' => ['state' => 'queued'],
        'done' => ['state' => 'imported'],
        'next' => ['state' => 'requested'],
        'refund' => ['state' => 'returned'],
        'old' => ['state' => 'requested'],
    ];
    $keys = fn ($key) => array_keys($method->invoke(null, $records, $key));
    same(['old', 'next', 'new'], $keys(null), 'first pass oldest first');
    same(['next', 'new', 'old'], $keys('next'), 'wrap without losing keys or repeating reservations');
    same($keys(null), $keys('refund'), 'completed in the meantime');
    same($keys(null), $keys('foreign'), 'cursor cannot add another service’s reservation');
    same([], $method->invoke(null, ['done' => ['state' => 'returned']]), 'no refresh for settled records');
});
