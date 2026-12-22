<?php

use Paymenter\Extensions\Servers\Paywarr\ActionCenter\RetryObservation;

require_once __DIR__ . '/../../extensions/Servers/Paywarr/ActionCenter/RetryObservation.php';

test('action center distinguishes unavailable, invalid and stale retry observations', function () {
    $now = 20000;
    $valid = ['started_at' => 19900, 'finished_at' => 19910, 'retried' => 2, 'failed' => 0];
    foreach ([null, [], ['finished_at' => 19910], ['failed' => -1] + $valid, ['finished_at' => 20001] + $valid, ['started_at' => 19911] + $valid, ['retried' => '2'] + $valid] as $input) {
        same(['state' => 'unknown', 'finished_at' => null, 'retried' => null, 'failed' => null], RetryObservation::summarize($input, $now), 'invalid evidence stays unknown');
    }
    $old = ['started_at' => 10000, 'finished_at' => 10010, 'failed' => 3] + $valid;
    same(['state' => 'stale', 'finished_at' => 10010, 'retried' => 2, 'failed' => 3], RetryObservation::summarize($old, $now), 'stale observation preserves last known failures');
});

test('action center distinguishes successful retry observation from failed operations without exposing details', function () {
    $summary = ['started_at' => 19900, 'finished_at' => 19910, 'retried' => 2, 'failed' => 0, 'errors' => ['private token']];
    same(['state' => 'observed_clear', 'finished_at' => 19910, 'retried' => 2, 'failed' => 0], RetryObservation::summarize($summary, 20000), 'only allowlisted observation fields');
    same(['state' => 'attention', 'finished_at' => 19910, 'retried' => 2, 'failed' => 3], RetryObservation::summarize(['failed' => 3] + $summary, 20000), 'failures need attention');
});
