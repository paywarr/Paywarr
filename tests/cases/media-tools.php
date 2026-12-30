<?php

/**
 * Media operations: Lidarr, Prowlarr, Bazarr and Uptime Kuma, answering as in their own source code.
 */

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\MediaTools;

$tool = fn (string $type, ?string $url = null) => [$type . '_url' => $url ?? $STUB . '/' . $type, $type . '_api_key' => 'arr-key'];
$say = fn (array $lines) => array_map(fn ($line) => __($line[0], $line[1]), $lines);

test('Lidarr: its queue and disks are watched like Sonarr\'s, and it takes no part in requests', function () use ($STUB, $tool) {
    stub('/_test/arr', ['queue' => ['lidarr' => [['title' => 'An album', 'status' => 'completed', 'trackedDownloadState' => 'importFailed'], ['title' => 'Another', 'status' => 'completed', 'trackedDownloadState' => 'downloadFailedPending']]],
        'disks' => ['lidarr' => [['path' => '/music', 'freeSpace' => 50, 'totalSpace' => 200]]]]);
    $ext = ext($tool('lidarr'));
    $lidarr = $ext->arrOperations()['Lidarr'];
    same([['Import failed', 'Download failed'], 50, []], [array_column($lidarr['queue'], 'reason'), $lidarr['disks']['/music']['free'], $lidarr['errors']], 'read from its own API');
    same([[], false], [$ext->arrConnectionNames(), $ext->comingSoonConfigured()], 'not in the editor, nor in Coming soon');
    tellsCustomer(fn () => $ext->updateArrConfiguration('lidarr', 'profile', 1, ['name' => 'x'], 1), 'existing Arr', 'and cannot be changed');
});

test('Prowlarr: an indexer that failed is named, one that is turned off is not, and no address comes along', function () use ($STUB, $tool, $say) {
    stub('/_test/arr', ['lists' => ['prowlarr' => [
        'indexer' => [['id' => 1, 'name' => 'Good', 'enable' => true, 'fields' => [['name' => 'apiKey', 'value' => 'indexer-secret']]], ['id' => 2, 'name' => 'Failing', 'enable' => true], ['id' => 3, 'name' => 'Off', 'enable' => false]],
        'indexerstatus' => [['indexerId' => 2, 'disabledTill' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)], ['indexerId' => 1, 'disabledTill' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600)], ['indexerId' => 3, 'disabledTill' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]],
        'health' => [['type' => 'warning', 'message' => 'Not reached: https://indexer.test/api?apikey=indexer-secret now'], ['type' => 'notice', 'message' => 'A new version']],
    ]]]);
    $answer = MediaTools::read('prowlarr', $STUB . '/prowlarr', 'arr-key');
    same(['1 of 2 indexers can be used.'], $say($answer['notes']), 'counted');
    same([2, true, 'Not reached: … now'], [count($answer['problems']), str_starts_with($say($answer['problems'])[0], 'Failing failed'), $say($answer['problems'])[1]], 'what a person should see');
    ok(!str_contains(json_encode($answer), 'secret'), 'no key of an indexer');
});

test('Bazarr: missing subtitles, a provider that is paused and its own health', function () use ($STUB, $say) {
    stub('/_test/arr', ['tools' => ['system/status' => ['data' => ['bazarr_version' => '1.5.2']], 'badges' => ['episodes' => 12, 'movies' => 0, 'providers' => 1, 'status' => 1],
        'providers' => ['data' => [['name' => 'opensubtitles', 'status' => 'TooManyRequests', 'retry' => 'in 2 hours'], ['name' => 'subdl', 'status' => 'Good', 'retry' => '-']]], 'system/health' => ['data' => [['object' => '/tv', 'issue' => 'This path does not exist']]]]]);
    $answer = MediaTools::read('bazarr', $STUB . '/bazarr', 'arr-key');
    same(['1.5.2', ['Subtitles are missing for 12 episodes and 0 movies.'], ['opensubtitles is not used now: TooManyRequests.', '/tv: This path does not exist']], [$answer['version'], $say($answer['notes']), $say($answer['problems'])], 'its answer');
    stub('/_test/arr', ['tools' => ['system/status' => ['data' => ['bazarr_version' => '1.5.2']], 'badges' => [], 'providers' => ['data' => [['name' => 'subdl', 'status' => 'Good']]], 'system/health' => ['data' => []]]]);
    same([], MediaTools::read('bazarr', $STUB . '/bazarr', 'arr-key')['notes'], 'a count that is not there is not shown as zero');
});

test('Uptime Kuma: what is down comes first; maintenance is no problem, and a group is not counted', function () use ($STUB, $say) {
    $row = fn (string $name, int $status, string $type = 'http') => 'monitor_status{monitor_id="1",monitor_name="' . $name . '",monitor_type="' . $type . '",monitor_url="https://x.test/?key=hidden",monitor_hostname="null",monitor_port="null"} ' . $status . "\n";
    stub('/_test/arr', ['tools' => ['uptimekuma' => "# HELP monitor_status Monitor Status\n# TYPE monitor_status gauge\n" . $row('Shop', 1) . $row('Slow', 2) . $row('Plex \\"4K\\", {main}', 0) . $row('Planned', 3) . $row('All', 0, 'group') . "monitor_response_time{monitor_name=\"Shop\"} 12\n"]]);
    $answer = MediaTools::read('uptimekuma', $STUB . '/uptimekuma', 'arr-key');
    same([['1 of 4 monitors are up.'], ['Plex "4K", {main} is down.', 'Slow did not answer the last time and is tried again.']], [$say($answer['notes']), $say($answer['problems'])], 'its answer');
    ok(!str_contains(json_encode($answer), 'hidden'), 'no address of a monitor');
});

test('Media tools: a wrong key, the wrong program and a service that is down each say so', function () use ($STUB, $tool) {
    foreach (['lidarr', 'prowlarr', 'bazarr', 'uptimekuma'] as $type) {
        $answer = Connections::test($type, [$type . '_api_key' => 'wrong'] + $tool($type));
        same([false, ':name refuses the key. Check that all of it was copied.'], [$answer['ok'], $answer['text']], "$type: a wrong key");
        ok(str_contains(Connections::test($type, $tool($type, 'http://127.0.0.1:1'))['text'], 'cannot be reached'), "$type: down");
    }
    same([true, 'Lidarr'], [($answer = Connections::test('lidarr', $tool('lidarr')))['ok'], $answer['with']['name']], 'Lidarr answers');
    ok(str_contains(Connections::test('lidarr', $tool('lidarr', $STUB . '/prowlarr'))['text'], 'Another program'), 'Prowlarr is not Lidarr');
    stub('/_test/arr', ['tools' => ['badges' => []]]);
    ok(str_contains(Connections::test('uptimekuma', $tool('uptimekuma'))['text'], 'Prometheus API'), 'its numbers are not turned on');
    stub('/_test/arr', ['tools' => ['uptimekuma' => '<html>']]);
    ok(str_contains(Connections::test('uptimekuma', $tool('uptimekuma'))['text'], 'Another program'), 'something else');
});

test('Media tools: several of one kind; one that is off is not asked, and one that is down hides nothing', function () use ($STUB, $tool) {
    stub('/_test/arr', ['tools' => ['uptimekuma' => "# HELP monitor_status Monitor Status\nmonitor_status{monitor_name=\"Shop\",monitor_type=\"http\"} 1\n"]]);
    Connections::save('uptimekuma', null, ['name' => 'Home', 'values' => $tool('uptimekuma')]);
    Connections::save('uptimekuma', null, ['name' => 'Away', 'values' => $tool('uptimekuma', 'http://127.0.0.1:1')]);
    Connections::save('uptimekuma', null, ['name' => 'Off', 'on' => false, 'values' => $tool('uptimekuma')]);
    same([['Home', 'ready', 1], ['Away', 'away', 0]], array_values(array_map(fn ($t) => [$t['name'], $t['state'], count($t['notes'])], ext()->mediaTools())), 'each for itself');
});
