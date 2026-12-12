<?php

test('Silo history needs explicit ownership and a broken usage response is not a zero limit', function () {
    [$service, $id] = siloWithRequests('10/30');
    $service->status = 'active';
    $source = ext()->requestsSources((object) ['id' => 1], [$service])[0];
    $row = ['title' => 'Title', 'tmdb_id' => 5, 'outcome' => 'cancelled'];
    stub('/_test/set', ['silo' => ['usage_response' => [], 'history_response' => ['items' => [
        $row, $row + ['requested_by_user_id' => 'other'], $row + ['requested_by_user_id' => (string) $id],
    ]]]]);
    $data = ext()->requestsData($source, view: 'mine');
    same(['cancelled'], array_column($data['mine'], 'status'), 'only the owned row');
    same(null, $data['quota'], 'missing usage');
    ok($data['errors'] > 0, 'customer can see an error');
});

test('Seerr history filters other owners before fetching titles and malformed quota is not unlimited', function () {
    [$service] = seerrTabCustomer('10/30');
    $source = tabSource($service);
    $row = ['media' => ['mediaType' => 'movie', 'tmdbId' => 603], 'status' => 3];
    stub('/_test/set', ['seerr' => ['quota_response' => [], 'history_response' => ['results' => [
        $row, $row + ['requestedBy' => ['id' => 99999]], $row + ['requestedBy' => ['id' => $source['user']]],
    ]]]]);
    $data = ext()->requestsData($source, view: 'mine');
    same(['declined'], array_column($data['mine'], 'status'), 'only the owned row');
    same(null, $data['quota'], 'unknown, never unlimited');
    ok($data['errors'] > 0, 'customer can see an error');
});
