<?php

use Paymenter\Extensions\Servers\Paywarr\SeerrException;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;
use Paymenter\Extensions\Servers\Paywarr\TracearrClient;

test('Seerr: a saved restore value does not prove suspension succeeded', function () {
    $service = seerrCustomer(true);
    seerrSync($service, 'active');
    $id = (int) $service->propertyArray()['seerr_user_id'];
    stub('/_test/set', ['seerr' => ['csrf' => true]]);
    try {
        seerrSync($service, 'suspended');
        throw new RuntimeException('the first write should fail');
    } catch (SeerrException $e) {
        same(403, $e->status, 'provider refused the write');
    }
    same('32', $service->propertyArray()['seerr_saved_permissions'], 'saved before write');
    stub('/_test/set', ['seerr' => ['csrf' => false]]);
    seerrSync($service, 'suspended');
    same(0, seerrUser($id)['permissions'], 'next pass repairs access');
    stub('/_test/clear-requests');
    seerrSync($service, 'suspended');
    same(['GET'], array_column(state()['requests'], 'method'), 'one read, no repeat write');
    seerrSync($service, 'active');
    same(32, seerrUser($id)['permissions'], 'original permissions restored');
});

test('Seerr: credential rotation invalidates cached server type', function () {
    $method = new ReflectionMethod(ext(), 'seerrType');
    $read = fn () => $method->invoke(ext(seerrSettings()), '1');
    same('jellyfin', $read(), 'initial lookup');
    stub('/_test/clear-requests');
    same('jellyfin', $read(), 'same credentials');
    same([], state()['requests'], 'no redundant API call');
    try {
        $method->invoke(ext(seerrSettings(['seerr_api_key' => 'changed'])), '1');
        throw new RuntimeException('unexpected cache hit');
    } catch (SeerrException $e) {
        same(403, $e->status, 'revalidated credentials');
    }
});

test('Silo and Tracearr: stop repeated empty pages and preserve opaque zero cursors', function () use ($STUB) {
    $silo = new SiloClient($STUB . '/paging', 'key');
    $trace = new TracearrClient($STUB . '/paging', 'key');
    foreach ([fn () => $silo->users(), fn () => $trace->recentlyAddedEpisodes(0)] as $load) {
        stub('/_test/clear-requests');
        throws($load, 'pagination', 'reject a cycle');
        $requests = state()['requests'];
        same(2, count($requests), 'stop after first repeated cursor');
        ok(str_contains($requests[1]['path'], 'cursor=0'), 'zero is a real cursor');
    }
    throws(fn () => $trace->streams(), 'Invalid Tracearr', 'malformed response is not idle');
    stub('/_test/clear-requests');
    same([], $trace->history(0, 0), 'zero limit');
    same([], state()['requests'], 'zero network calls');
    same([['id' => 1]], $trace->history(0, 1), 'honour max even on oversized pages');
});
