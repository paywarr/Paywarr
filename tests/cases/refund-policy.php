<?php

test('Seerr: incomplete detail must not invent a credit or permanently close a retryable receipt', function () {
    [$service] = seerrTabCustomer('10/30');
    $service->product->server->settings['request_refund_days'] = 7;
    $ext = ext(seerrSettings());
    $ext->placeRequest([tabSource($service)], $service->id, 'movie', 603);
    ageRequestRefunds($service, 8);
    $original = state()['seerr']['requests'][0];
    $original['ignoreQuota'] = false;
    $broken = $original;
    unset($broken['ignoreQuota']);
    $limit = function ($row) use ($ext, $service) {
        stub('/_test/set', ['seerr' => ['requests' => $row === null ? [] : [$row]]]);
        $ext->reconcileSeerr([$service]);
        return $ext->requestQuotaOf(tabSource($service))['parts'][0]['limit'];
    };
    same(10, $limit($broken), 'no proof of charge');
    same(10, $limit(['status' => 99] + $original), 'unknown state');
    same(11, $limit($original), 'recovered, one temporary offset');
    same(11, $limit($original), 'idempotent');
    same(11, $limit($broken), 'incomplete data cannot claw back an existing offset');
    $late = $original;
    $late['media']['status'] = 5;
    same(11, $limit($late), 'late delivery cannot claw back an awarded credit');
    same(10, $limit(null), 'deletion removes native use and offset');
    same(10, $limit($original), 'closed receipt stays closed');
});

test('Seerr: a replaced request cannot inherit a prior receipt in My Requests', function () {
    [$service] = seerrTabCustomer('10/30');
    $service->product->server->settings['request_refund_days'] = 7;
    $ext = ext(seerrSettings());
    $source = tabSource($service);
    $ext->placeRequest([$source], $service->id, 'movie', 603);
    $requests = state()['seerr']['requests'];
    $requests[0]['createdAt'] = date(DATE_ATOM, time() + 60);
    stub('/_test/set', ['seerr' => ['requests' => $requests]]);
    $data = $ext->requestsData($source, view: 'mine');
    ok(!isset($data['mine'][0]['refund_due']), 'origin mismatch');
});

test('Seerr: only missing requested seasons count and ignored usage never earns an offset', function () {
    [$service] = seerrTabCustomer('10/30');
    $service->product->server->settings['request_refund_days'] = 7;
    $ext = ext(seerrSettings());
    $ext->placeRequest([tabSource($service)], $service->id, 'tv', 1396, [2, 3]);
    $ext->placeRequest([tabSource($service)], $service->id, 'movie', 603);
    ageRequestRefunds($service, 8);
    $requests = state()['seerr']['requests'];
    $requests[1]['ignoreQuota'] = true;
    stub('/_test/set', ['seerr' => ['requests' => $requests, 'delivered_seasons' => [2]]]);
    $ext->reconcileSeerr([$service]);
    $data = $ext->requestsData(tabSource($service), view: 'mine');
    same([10, 11], array_column($data['quota']['parts'], 'limit'), 'one season only');
    ok(str_contains($ext->requestsHtml($data), 'Season credits') && str_contains($ext->requestsHtml($data), 'not money'), 'unit and policy');
});
