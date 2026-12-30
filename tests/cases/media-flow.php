<?php

/**
 * Media operations: where every request is, from Seerr, Sonarr and Radarr, and what staff can do about it.
 */

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\ArrClient;
use Paymenter\Extensions\Servers\Paywarr\MediaFlow;
use Paymenter\Extensions\Servers\Paywarr\SeerrClient;

const FLOW_NOW = 1800000000;

function flowRequest(array $more = []): array
{
    return $more + ['id' => 1, 'type' => 'movie', 'tmdb' => 603, 'tvdb' => 0, 'is4k' => false, 'asked' => FLOW_NOW - 86400, 'user' => 3, 'user_name' => 'anna', 'seasons' => [], 'status' => 'processing', 'downloads' => null];
}
function flowArr(array $more = []): array
{
    return $more + ['provider' => 'radarr', 'type' => 'radarr', 'name' => 'Radarr', 'records' => [], 'total' => 0, 'observations' => [], 'history' => [], 'errors' => [], 'known' => []];
}
function flowKnown(array $more = []): array
{
    return $more + ['id' => 7, 'title' => 'The Matrix', 'slug' => 'the-matrix', 'monitored' => true, 'file' => false, 'released' => true, 'seasons' => []];
}
function flowRow(array $request, array ...$arrs): array
{
    return MediaFlow::rows([$request], $arrs, FLOW_NOW)[0];
}
function flowStep(array $row, string $key): array
{
    return array_column($row['steps'], null, 'key')[$key];
}

test('media flow: the queue is joined by TMDB ID, never by title, and gives the percent', function () {
    $queue = [['title' => 'The Matrix', 'movie' => ['tmdbId' => 604], 'status' => 'downloading', 'size' => 100, 'sizeleft' => 10], ['title' => 'Something else', 'movie' => ['tmdbId' => 603], 'status' => 'downloading', 'size' => 100, 'sizeleft' => 60]];
    $row = flowRow(flowRequest(), flowArr(['records' => $queue, 'total' => 2]));
    same(['downloading', 40], [$row['stage'], $row['percent']], 'its own download');
    same('unknown', flowRow(flowRequest(['tmdb' => 999]), flowArr(['records' => $queue, 'total' => 2]))['steps'][3]['state'], 'another title: nothing is claimed');
});

test('media flow: a season is not taken for another one, and an own request is found by its episode', function () {
    $queue = [['series' => ['tvdbId' => 81189], 'episode' => ['seasonNumber' => 2], 'episodeId' => 22, 'status' => 'downloading', 'size' => 10, 'sizeleft' => 5]];
    $arr = flowArr(['provider' => 'sonarr', 'type' => 'sonarr', 'name' => 'Sonarr', 'records' => $queue, 'total' => 1]);
    $tv = ['type' => 'tv', 'tmdb' => 1396, 'tvdb' => 81189];
    same('downloading', flowRow(flowRequest($tv + ['seasons' => [2]]), $arr)['stage'], 'the season asked for');
    same(null, flowRow(flowRequest($tv + ['seasons' => [1]]), $arr)['percent'], 'another season');
    $own = ['type' => 'tv', 'tmdb' => 0, 'provider' => 'sonarr', 'seasons' => [2]];
    same('downloading', flowRow(flowRequest($own + ['episode_id' => 22]), $arr)['stage'], 'the episode');
    same(null, flowRow(flowRequest($own + ['episode_id' => 23]), $arr)['percent'], 'another episode');
    same(null, flowRow(flowRequest(['episode_id' => 22, 'provider' => 'sonarr:2'] + $own), $arr)['percent'], 'the same number in another Sonarr');
});

test('media flow: problems say what the service said, and only what is known', function () {
    $blocked = [['movie' => ['tmdbId' => 603], 'status' => 'completed', 'trackedDownloadState' => 'importBlocked', 'statusMessages' => [['messages' => ['No files found']]]]];
    $row = flowRow(flowRequest(), flowArr(['records' => $blocked, 'total' => 1]));
    same(['adding', ['Radarr: Import blocked (No files found)']], [$row['stage'], $row['problems']], 'blocked import');
    ok(MediaFlow::needsPerson($row), 'needs a person');

    $old = ['asked' => FLOW_NOW - 9 * 86400];
    same(['Asked for 9 days ago, and nothing is downloading.'], flowRow(flowRequest($old), flowArr(['known' => ['movie:603' => flowKnown()]]))['problems'], 'looked for, long ago');
    same([], flowRow(flowRequest($old), flowArr(['known' => ['movie:603' => flowKnown()], 'total' => 900]))['problems'], 'the queue was not read to its end: nothing is said');
    same([], flowRow(flowRequest($old), flowArr(['known' => ['movie:603' => flowKnown()], 'errors' => ['Download queue unavailable.']]))['problems'], 'nor when it did not answer');
    $waits = flowRow(flowRequest($old), flowArr(['known' => ['movie:603' => flowKnown(['released' => false])]]));
    same([[], ['Radarr waits for its release.']], [$waits['problems'], $waits['notes']], 'not released yet is no problem');
    ok(str_contains(flowRow(flowRequest(), flowArr(['known' => ['movie:603' => flowKnown(['monitored' => false])]]))['problems'][0], 'not monitored'), 'not looked for');
    same('unknown', flowStep(flowRow(flowRequest()), 'download')['state'], 'no Radarr connected: unknown');
});

test('media flow: a file proves the import, not that it can be watched, and in several servers all must have it', function () {
    $has = flowArr(['known' => ['movie:603' => flowKnown(['file' => true])]]);
    $row = flowRow(flowRequest(), $has);
    same(['added', 'done', 'todo'], [$row['stage'], flowStep($row, 'import')['state'], flowStep($row, 'ready')['state']], 'added, not ready');
    same('sent', flowRow(flowRequest(), $has, flowArr(['provider' => 'radarr:2', 'name' => '4K', 'known' => ['movie:603' => flowKnown()]]))['stage'], 'one of two');
    same(['added', 'unknown'], [($own = flowRow(flowRequest(['status' => 'imported'])))['stage'], flowStep($own, 'ready')['state']], 'an own request');
    same('removed', flowRow(flowRequest(['status' => 'removed']), $has)['stage'], 'deleted again');
});

test('media flow: a failed download counts until something newer happened', function () {
    $event = fn (string $type, int $ago) => ['eventType' => $type, 'date' => gmdate('Y-m-d\TH:i:s\Z', FLOW_NOW - $ago), 'movie' => ['tmdbId' => 603]];
    same(['Radarr: the last download failed.'], flowRow(flowRequest(), flowArr(['history' => [$event('downloadFailed', 60), $event('grabbed', 90)]]))['problems'], 'failed');
    same([], flowRow(flowRequest(), flowArr(['history' => [$event('grabbed', 30), $event('downloadFailed', 60)]]))['problems'], 'taken again since');
    same([], flowRow(flowRequest(), flowArr(['history' => [$event('downloadFailed', 5 * 86400)]]))['problems'], 'before it was asked for');
});

test('media flow: Seerr gives everyone\'s requests with their own 4K state, and says when there are more', function () {
    stub('/_test/set', ['seerr' => ['history_response' => ['pageInfo' => ['results' => 250], 'results' => [
        ['id' => 5, 'status' => 2, 'is4k' => true, 'requestedBy' => ['id' => 3, 'displayName' => 'Anna'], 'createdAt' => '2026-12-01T10:00:00Z', 'media' => ['mediaType' => 'movie', 'tmdbId' => 603, 'status' => 5, 'status4k' => 3]],
        ['id' => 6, 'status' => 5, 'requestedBy' => ['id' => 3], 'media' => ['mediaType' => 'tv', 'tmdbId' => 1396, 'tvdbId' => 81189, 'status' => 7]],
        ['id' => 7, 'status' => 1, 'media' => ['mediaType' => 'movie', 'tmdbId' => 0]],
    ]]]]);
    $seerr = new SeerrClient($GLOBALS['STUB'] . '/seerr', 'seerr-key');
    $all = $seerr->everyonesRequests();
    same([5 => 'processing', 6 => 'removed'], array_column($all['rows'], 'status', 'id'), 'the 4K one is not ready because the other is');
    ok($all['total'] > $all['read'], 'more than was read');
});

test('media flow: a decision is made once, and only on a request in that state', function () {
    stub('/_test/set', ['seerr' => ['history_response' => ['results' => [['id' => 5, 'status' => 1, 'media' => []], ['id' => 6, 'status' => 4, 'media' => []]]]]]);
    $seerr = new SeerrClient($GLOBALS['STUB'] . '/seerr', 'seerr-key');
    same([true, false, false], [$seerr->decide(5, 'approve'), $seerr->decide(5, 'decline'), $seerr->decide(5, 'retry')], 'approved once');
    same([true, false], [$seerr->decide(6, 'retry'), $seerr->decide(404, 'approve')], 'sent again; an unknown one is not');
    $said = '';
    try {
        $seerr->decide(5, 'delete');
    } catch (\Paymenter\Extensions\Servers\Paywarr\SeerrException $e) {
        $said = $e->getMessage();
    }
    same('Unknown decision.', $said, 'nothing else can be sent');
});

test('media flow: Sonarr and Radarr are asked by public ID, and a search names the seasons', function () {
    stub('/_test/arr', ['titles' => ['sonarr' => [['id' => 15, 'tvdbId' => 81189, 'title' => 'A Series', 'monitored' => true, 'seasons' => [['seasonNumber' => 1, 'monitored' => true, 'statistics' => ['episodeFileCount' => 3, 'episodeCount' => 7]]]]], 'radarr' => []],
        'queue' => ['radarr' => [['title' => 'x', 'movie' => ['tmdbId' => 603, 'overview' => 'long', 'path' => '/movies/x']]]]]);
    $sonarr = new ArrClient($GLOBALS['STUB'] . '/sonarr', 'arr-key');
    $radarr = new ArrClient($GLOBALS['STUB'] . '/radarr', 'arr-key');
    same(['files' => 3, 'aired' => 7], array_intersect_key($sonarr->known('tv', 81189)['seasons'][1], ['files' => 1, 'aired' => 1]), 'the series');
    same([null, null], [$sonarr->known('tv', 5), $radarr->known('movie', 603)], 'not there');
    same(['tmdbId' => 603], $radarr->queue()['records'][0]['movie'], 'only IDs are kept');
    stub('/_test/clear-requests');
    $sonarr->searchAgain('tv', 15, [1, 2]);
    same([1, 2], array_column(array_column(state()['requests'], 'body'), 'seasonNumber'), 'one search for each season');
});
