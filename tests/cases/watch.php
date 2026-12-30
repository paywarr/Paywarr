<?php

use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\RequestSteps;

/** Watch: how far a request is, and what Jellyfin itself keeps for a user (docs/media-experience.md). */

test('request steps: only what the services said, and a step nobody reported says so', function () {
    $of = fn (array $request) => array_column(array_map(fn ($s) => [$s['key'], $s['state'] . ($s['text'] !== '' ? ': ' . $s['text'] : '')], RequestSteps::of($request)), 1, 0);
    $rest = ['handled' => 'todo', 'download' => 'todo', 'import' => 'todo', 'ready' => 'todo'];
    same(['asked' => 'done', 'approved' => 'now: Waiting for approval'] + $rest, $of(['status' => 'pending']), 'waiting');
    same(['asked' => 'done', 'approved' => 'unknown: Not reported'] + $rest, $of(['status' => 'something new']), 'a status nobody knows is not taken for waiting');
    same(['asked' => 'done', 'approved' => 'failed: Declined'], $of(['status' => 'declined']), 'nothing after a no');
    same(['asked' => 'done', 'approved' => 'done', 'handled' => 'failed: Could not be added'], $of(['status' => 'failed']), 'it stopped there');
    same(['asked' => 'done', 'ready' => 'done'], $of(['status' => 'available', 'downloads' => []]), 'there: how is not known, and not made up');
    foreach ([null, []] as $none) {
        same(['asked' => 'done', 'approved' => 'done', 'handled' => 'done', 'download' => 'unknown: Not reported', 'import' => 'unknown: Not reported', 'ready' => 'todo'], $of(['status' => 'processing', 'downloads' => $none]), 'no word of a download');
    }
    same('unknown: Not reported', $of(['status' => 'approved'])['handled'], 'approved, and not heard of since');
    same('now: Partly ready', $of(['status' => 'partial'])['ready'], 'some of it');

    $load = fn (array ...$rows) => ['status' => 'processing', 'downloads' => array_map(fn ($r) => ['status' => $r[0], 'size' => $r[1], 'left' => $r[2]], $rows)];
    same('now: 25 % downloaded', $of($load(['downloading', 100, 60], ['queued', 100, 90]))['download'], 'all its files together');
    same('now: 99 % downloaded', $of($load(['downloading', 1000000, 1]))['download'], 'never whole by rounding');
    same(['done', 'now: Being added now', 'todo'], array_values(array_slice($of($load(['completed', 100, 0])), 3)), 'down, and not in the library yet');
    same('now: In the queue', $of($load(['queued', 100, 100]))['download'], 'not begun');
    same('now: On hold', $of($load(['warning', 100, 40], ['paused', 10, 10]))['download'], 'held up');
    same('failed: The download failed', $of($load(['failed', 100, 40]))['download'], 'failed');
    same('now: Downloading', $of($load(['downloading', 0, 0]))['download'], 'no size: no percent');
    $html = RequestSteps::html(RequestSteps::of($load(['downloading', 100, 60])));
    ok(substr_count($html, 'aria-current="step"') === 1 && substr_count($html, '<li') === 6, 'one step is the current one');
});

test('request steps: Seerr\'s own rows, for the seasons asked for, and no name of a release', function () {
    [$service] = seerrTabCustomer('10/30');
    $source = tabSource($service);
    $row = fn (array $more, array $media) => $more + ['id' => 7, 'status' => 2, 'requestedBy' => ['id' => $source['user']], 'media' => $media + ['mediaType' => 'tv', 'tmdbId' => 1399, 'status' => 3]];
    $file = fn (int $season, int $left) => ['status' => 'downloading', 'size' => 100, 'sizeLeft' => $left, 'title' => 'Secret.Release.S0' . $season, 'downloadId' => 'abc', 'episode' => ['seasonNumber' => $season]];
    try {
        stub('/_test/set', ['seerr' => ['history_response' => ['results' => [
            $row(['seasons' => [['seasonNumber' => 2]]], ['downloadStatus' => [$file(1, 0), $file(2, 80)]]),
            $row(['is4k' => true], ['downloadStatus' => [$file(1, 0)], 'downloadStatus4k' => [$file(1, 50)]]),
            $row([], []),
        ]]]]);
        $mine = ext()->requestsData($source, view: 'mine')['mine'];
        same([[['status' => 'downloading', 'size' => 100, 'left' => 80]], [['status' => 'downloading', 'size' => 100, 'left' => 50]], null], array_column($mine, 'downloads'), 'season 2 only, the 4K one, and one nobody reports');
        ok(!str_contains((string) json_encode($mine), 'Secret'), 'names of releases stay out');
    } finally {
        stub('/_test/reset');
    }
});

test('watch: Jellyfin tells what one user started and what comes next, by its own ID for them', function () {
    global $STUB;
    $ticks = fn (int $minutes) => $minutes * 600000000;
    $settings = ['backend' => 'own', 'media_type' => 'jellyfin', 'host' => $STUB . '/jellyfin', 'public_url' => 'https://watch.example.com', 'api_key' => 'jf-key'];
    try {
        $user = fn (string $id, string $name) => ['Id' => $id, 'Name' => $name, 'Policy' => ['IsAdministrator' => false]];
        stub('/_test/set', ['jellyfin' => ['users' => [$user('u-anna', 'anna'), $user('u-bo', 'bo')], 'resume' => ['u-anna' => [
            ['Id' => 'm1', 'Name' => 'Harbour', 'Type' => 'Movie', 'ProductionYear' => 2021, 'RunTimeTicks' => $ticks(100), 'UserData' => ['PlaybackPositionTicks' => $ticks(40), 'LastPlayedDate' => gmdate('c', time() - 3600)]],
            ['Id' => '../System', 'Name' => 'No ID', 'Type' => 'Movie'],
        ], 'u-bo' => [['Id' => 'm9', 'Name' => 'Someone else\'s', 'Type' => 'Movie', 'RunTimeTicks' => $ticks(100), 'UserData' => ['PlaybackPositionTicks' => $ticks(40)]]]],
            'next' => ['u-anna' => [['Id' => 'e3', 'Name' => 'The Third', 'Type' => 'Episode', 'SeriesId' => 's1', 'SeriesName' => 'Tides', 'ParentIndexNumber' => 1, 'IndexNumber' => 3, 'RunTimeTicks' => $ticks(50)]]]]]);
        \TestWizarr::$additionalServers = [(object) ['id' => 9, 'name' => 'North', 'extension' => 'Paywarr', 'settings' => settings($settings)]];
        $ext = own();
        $client = (new ReflectionMethod(Paywarr::class, 'ownClient'))->invoke($ext);
        $local = array_column($client->users(), 'id', 'username');
        $service = viewer(1, 'North');
        $service->product->server->settings = settings($settings);
        $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => $local['anna'] . ':anna:jellyfin']);
        $found = mediaCall($ext, 'ownWatching', [$service]);
        same([['Harbour', 40.0, 3600000, 'cover:9:m1', 'art:9:m1']], array_map(fn ($p) => [$p['title'], round($p['percent'], 1), $p['left'], $p['path'], $p['art']], $found['resume']), 'hers, not Bo\'s, and nothing with an ID that is none');
        same([['Tides', 'The Third', 1, 3, 'cover:9:s1', 'e3']], array_map(fn ($p) => [$p['show'], $p['title'], $p['season'], $p['episode'], $p['path'], $p['id']], $found['next']), 'the series\' poster, the episode\'s own link');
        stub('/_test/set', ['jellyfin' => ['next' => ['u-anna' => 503]]]);
        $partial = mediaCall($ext, 'ownWatching', [$service]);
        same([$found['resume'], [], true], [$partial['resume'], $partial['next'], $partial['unread']], 'Next Up failing keeps valid Resume items');

        $older = ['title' => 'Harbour', 'show' => '', 'percent' => 12.0, 'watched' => false, 'path' => '/p', 'at' => time() - 7200];
        $plays = [$found['resume'][0], $older];
        same([[40, 'cover:9:m1']], array_map(fn ($p) => [(int) $p['percent'], $p['path']], Paywarr::continueTitles($plays)), 'one title, where it was left last');
        same([], Paywarr::continueTitles([['percent' => 100.0, 'watched' => true, 'at' => time()] + $older, ...$plays]), 'seen to the end elsewhere since: not to go on with');

        $service->status = 'suspended';
        same(['resume' => [], 'next' => [], 'unread' => false], mediaCall($ext, 'ownWatching', [$service]), 'a paused subscription is not asked for');
        $service->status = 'active';
        $service->loadedProperties = null;
        $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => '99999:anna:jellyfin']);
        same(['resume' => [], 'next' => [], 'unread' => false], mediaCall($ext, 'ownWatching', [$service]), 'a user the server does not know: nothing, and never by the name');
        $service->loadedProperties = null;
        $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => $local['anna'] . ':anna:jellyfin']);
        stub('/_test/set', ['jellyfin' => ['resume' => ['u-anna' => 'broken']]]);
        same([], mediaCall($ext, 'ownWatching', [$service])['resume'], 'an answer that is none: nothing');
        \TestWizarr::$additionalServers = [(object) ['id' => 9, 'name' => 'North', 'extension' => 'Paywarr', 'settings' => settings(['api_key' => 'changed'] + $settings)]];
        same(['resume' => [], 'next' => [], 'unread' => true], mediaCall(own('jellyfin', ['api_key' => 'changed']), 'ownWatching', [$service]), 'refused: not known, which is not "nothing started"');
        same(['resume' => [], 'next' => [], 'unread' => false], (new ReflectionMethod(Paywarr::class, 'ownClient'))->invoke(own('emby'))->watching(1), 'Emby is not asked');
    } finally {
        \TestWizarr::$additionalServers = [];
        stub('/_test/reset');
    }
});

test('watch: direct Jellyfin has connection status without a playback monitor', function () {
    global $STUB;
    $now = time();
    $settings = ['backend' => 'own', 'media_type' => 'jellyfin', 'host' => $STUB . '/jellyfin', 'public_url' => 'https://watch.example.com', 'api_key' => 'jf-key'];
    $service = viewer(1, 'North');
    $service->product->server->settings = settings($settings);
    $server = (object) ['id' => 9, 'name' => 'North', 'extension' => 'Paywarr', 'settings' => settings($settings)];
    $other = (object) ['id' => 10, 'name' => 'North', 'extension' => 'Paywarr', 'settings' => settings(['host' => $STUB . '/other-jellyfin'] + $settings)];
    \TestWizarr::$additionalServers = [$server, $other];
    $ext = own();
    $unrelated = [['server_name' => 'Another Jellyfin', 'server_type' => 'jellyfin', 'status' => 'up']];
    $cards = fn (int $at) => mediaCall($ext, 'mediaServers', $service, props($service), [], [], [], [], $at);
    try {
        \App\Models\Property::$rows = [];
        $ext->monitorStatus($now, [], []);
        same(true, $cards($now)[0]['up'], 'the configured Jellyfin answers without Tracearr');
        same(null, $cards($now + 601)[0]['up'], 'stale checks are unknown');
        stub('/_test/set', ['jellyfin' => ['system_status' => 503]]);
        $ext->monitorStatus($now + 60, [], []);
        same(true, $cards($now + 60)[0]['up'], 'a single failure does not mark the connection unavailable');
        $ext->monitorStatus($now + 120, [], []);
        same(false, $cards($now + 120)[0]['up'], 'two failures mark the connection unavailable');
        stub('/_test/set', ['jellyfin' => ['system_status' => 200]]);
        $ext->monitorStatus($now + 180, [], []);
        same(true, $cards($now + 180)[0]['up'], 'a successful check restores the connection');
        $server->settings = settings(['api_key' => 'invalid'] + $settings);
        $ext->monitorStatus($now + 240, $unrelated, []);
        same(null, $cards($now + 240)[0]['up'], 'an unrelated server cannot substitute for invalid credentials');
        same([], Paywarr::activeNotices($now + 240), 'no outage notice was created');
    } finally {
        \TestWizarr::$additionalServers = [];
        \App\Models\Property::$rows = [];
        stub('/_test/reset');
    }
});

test('watch: standalone Jellyfin playback is scoped to the linked user and keeps unknown progress', function () {
    global $STUB;
    $host = $STUB . '/jellyfin';
    $settings = ['backend' => 'own', 'media_type' => 'jellyfin', 'host' => $host, 'public_url' => 'https://watch.example.com', 'api_key' => 'jf-key'];
    \TestWizarr::$additionalServers = [(object) ['id' => 9, 'name' => 'North', 'extension' => 'Paywarr', 'settings' => settings($settings)]];
    $ext = own();
    $service = viewer(1, 'North');
    $service->product->server->settings = settings($settings);
    $makeUser = fn ($id, $name) => ['Id' => $id, 'Name' => $name, 'Policy' => ['IsAdministrator' => false]];
    $movie = ['Name' => 'Harbour', 'RunTimeTicks' => 60000000000];
    $mine = ['Id' => 'session-a', 'UserId' => 'user-a', 'UserName' => 'anna', 'NowPlayingItem' => $movie, 'PlayState' => ['PositionTicks' => 24000000000, 'IsPaused' => true]];
    $asked = [];
    $method = new ReflectionMethod(Paywarr::class, 'nativePlaying');
    $read = function (array $covered = []) use ($method, $ext, $service, &$asked) {
        return $method->invokeArgs($ext, [[$service, $service], $covered, &$asked]);
    };

    try {
        stub('/_test/set', ['jellyfin' => ['users' => [$makeUser('user-a', 'anna'), $makeUser('user-b', 'bo')], 'sessions' => [
            $mine,
            ['Id' => 'session-b', 'UserId' => 'user-b', 'UserName' => 'anna', 'NowPlayingItem' => ['Name' => 'Other customer']],
            ['Id' => 'idle', 'UserId' => 'user-a', 'UserName' => 'anna'],
            ['Id' => 'unknown', 'NowPlayingItem' => ['Name' => 'Unknown progress'], 'PlayState' => []] + $mine,
        ]]]);
        $client = mediaCall($ext, 'ownClient');
        $local = array_column($client->users(), 'id', 'username');
        $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => $local['anna'] . ':anna:jellyfin']);
        $service->loadedProperties = null;
        same('', $ext->statsNativeUserIds($service, ':1', props($service)), 'an unpinned grant is not evidence of directory ownership');
        $service->properties()->updateOrCreate(['key' => 'paywarr_server_connection:1'], ['name' => 'connection', 'value' => hash('sha256', 'jellyfin|' . $host)]);
        $service->loadedProperties = null;
        same($local['anna'] . ':user-a', $ext->statsNativeUserIds($service, ':1', props($service)), 'Stats can read the legacy grant ID that Watch already uses');
        same($local['anna'] . ':existing-id', $ext->statsNativeUserIds($service, ':1', props($service) + [
            'wizarr_user_ids:1' => $local['anna'] . ':existing-id',
        ]), 'the native registry cannot override a recorded account ID');
        $rows = array_map(Paywarr::playingRow(...), $read());
        same([['Harbour', 'North', 40, true, ''], ['Unknown progress', 'North', null, false, '']],
            array_map(fn ($row) => [$row['title'], $row['server'], $row['percent'], $row['paused'], $row['id']], $rows),
            'only active sessions of the current native user, once each, without control IDs');
        same([], $read(['jellyfin|' . $host => ['id' => 'external-id']]), 'a linked playback monitor already covers the connection');
        stub('/_test/set', ['jellyfin' => ['sessions' => []]]);
        same(2, count($read()), 'Watch can reuse its short-lived session sample');
        same(['rows' => [], 'checked' => true, 'unavailable' => false],
            $ext->customerJellyfinPlayback([$service], [], null, fresh: true), 'the manual check sees the session stop immediately');
        stub('/_test/set', ['jellyfin' => ['sessions_status' => 403]]);
        same(['rows' => [], 'checked' => true, 'unavailable' => true],
            $ext->customerJellyfinPlayback([$service], [], null, fresh: true), 'the manual check reports a refused request even with cached playback');
        $service->properties()->updateOrCreate(['key' => 'paywarr_server_connection:1'], ['name' => 'connection', 'value' => hash('sha256', 'previous-server')]);
        $service->loadedProperties = null;
        same([], $read(), 'a grant pinned to another connection cannot use even a cached session');
        same('', $ext->statsNativeUserIds($service, ':1', props($service)), 'Stats cannot read the registry of a replaced connection');
    } finally {
        \Paymenter\Extensions\Servers\Paywarr\Shared::forget(...$asked);
        \TestWizarr::$additionalServers = [];
        stub('/_test/reset');
    }
});

test('stats: a separate API key can use the linked server from the same Tracearr directory', function () {
    $host = 'http://tracearr.test/monitor';
    $watch = new \Paymenter\Extensions\Servers\Paywarr\TracearrClient($host, 'watch-key');
    $stats = new \Paymenter\Extensions\Servers\Paywarr\TracearrClient($host . '/', 'stats-key');
    $other = new \Paymenter\Extensions\Servers\Paywarr\TracearrClient($host . '/other', 'stats-key');
    $ext = mediaExt($watch);
    foreach (['plex', 'jellyfin', 'emby', 'silo'] as $type) {
        $service = viewer(42, 'Previous label', $type);
        $properties = props($service);
        [$identity] = mediaCall($ext, 'grantServer', $service, ':1', $properties);
        $id = $type . '-id';
        (new ReflectionProperty(Paywarr::class, 'playServers'))->setValue($ext, [$identity => ['id' => $id, 'name' => 'renamed']]);

        same($id, $ext->tracearrServerId($service, ':1', $properties, $stats), "$type: same directory, different credentials");
        same('', $ext->tracearrServerId($service, ':1', $properties, $other), "$type: another directory cannot reuse the server ID");
    }
    ok($watch->scope() !== $stats->scope(), 'results cached for one key remain isolated');
});

test('watch and devices: stable Tracearr accounts survive renames and cannot borrow another account', function () {
    $id = 'f7936c05c91c46038db6c5134cad6b14';
    $accounts = [
        'jellyfin|previous-name' => ['#jelly-north' => $id],
        '@jellyfin|' . $id => ['#jelly-north' => true],
    ];
    $mine = ['id' => 'mine', 'server_type' => 'jellyfin', 'server_id' => 'jelly-north',
        'username' => 'renamed', 'external_user_id' => 'f7936c05-c91c-4603-8db6-c5134cad6b14'];
    $rows = [$mine, ['id' => 'wrong-server', 'server_id' => 'jelly-south'] + $mine,
        ['id' => 'wrong-user', 'username' => 'previous-name', 'external_user_id' => 'someone-else'] + $mine,
        ['id' => 'ambiguous', 'account_unmapped' => true] + $mine];
    same(['mine'], array_column(Paywarr::streamsFor($rows, $accounts), 'id'), 'exact server and remote account only');
    $history = array_map(fn ($row) => $row + ['device' => $row['id'], 'user' => ['username' => $row['username']]], $rows);
    same(['mine'], array_column(Paywarr::devicesFrom($history, $accounts), 'device'), 'history follows the same account proof');
});

test('watch: Emby live fallback reads the pinned user, reports measured playback and checks afresh', function () {
    global $STUB;
    $host = $STUB . '/emby';
    $settings = ['backend' => 'own', 'media_type' => 'emby', 'host' => $host, 'public_url' => 'https://watch.example.com', 'api_key' => 'jf-key'];
    \TestWizarr::$additionalServers = [(object) ['id' => 11, 'name' => 'Emby North', 'extension' => 'Paywarr', 'settings' => settings($settings)]];
    $ext = own('emby');
    $service = viewer(1, 'Emby North', 'emby');
    $service->product->server->settings = settings($settings);
    $session = ['Id' => 'private-session-id', 'UserId' => 'emby-a', 'UserName' => 'anna', 'DeviceName' => 'TV',
        'NowPlayingItem' => ['Name' => 'River', 'RunTimeTicks' => 60000000000],
        'PlayState' => ['PositionTicks' => 24000000000, 'PlayMethod' => 'Transcode'],
        'TranscodingInfo' => ['Bitrate' => 923000, 'Height' => 720]];
    try {
        stub('/_test/set', ['emby' => [
            'users' => [['Id' => 'emby-a', 'Name' => 'anna'], ['Id' => 'emby-b', 'Name' => 'bo']],
            'sessions' => [$session, ['UserId' => 'emby-b', 'NowPlayingItem' => ['Name' => 'Another user']] + $session],
        ]]);
        $client = mediaCall($ext, 'ownClient');
        $local = array_column($client->users(), 'id', 'username');
        $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => $local['anna'] . ':anna:emby']);
        $service->loadedProperties = null;
        same(false, $ext->customerNativePlayback([$service], [], null, fresh: true)['checked'], 'unbound native account IDs are not treated as ownership');

        $service->properties()->updateOrCreate(['key' => 'paywarr_server_connection:1'], ['name' => 'connection', 'value' => hash('sha256', 'emby|' . $host)]);
        $service->loadedProperties = null;
        $result = $ext->customerNativePlayback([$service, $service], [], null, fresh: true);
        same([true, [], ['River']], [$result['checked'], $result['missing'], array_column($result['rows'], 'media_title')], 'one scoped session from Emby');
        $row = $result['rows'][0];
        same(['emby', 'transcode', 923, '720p', 2400000, null], [$row['server_type'], $row['video_decision'], $row['bitrate'], $row['resolution'], $row['progress_ms'], $row['id'] ?? null], 'documented Emby fields without a session control ID');

        stub('/_test/set', ['emby' => ['sessions' => []]]);
        same(['rows' => [], 'checked' => true, 'missing' => []], $ext->customerNativePlayback([$service], [], null, fresh: true), 'a manual check sees the stopped session');
        stub('/_test/set', ['emby' => ['sessions_status' => 403]]);
        same(['rows' => [], 'checked' => true, 'missing' => ['Emby']], $ext->customerNativePlayback([$service], [], null, fresh: true), 'a denied endpoint is not reported as no playback');
    } finally {
        \TestWizarr::$additionalServers = [];
        stub('/_test/reset');
    }
});

test('watch: an owned Plex or Jellyfin title stays visible without a poster', function () {
    $W = Paywarr::class;
    $cache = \Illuminate\Support\Facades\Cache::class;
    $user = (object) ['id' => 204];
    $plex = ['title' => 'North Shore', 'type' => 'movie', 'server_type' => 'plex', 'id' => '42', 'path' => '', 'percent' => 40];
    $jellyfin = ['title' => 'Harbour', 'type' => 'movie', 'server_type' => 'jellyfin', 'id' => 'm1', 'path' => 'cover:9:m1', 'percent' => 55];
    $items = array_map(fn ($item) => $item + ['key' => $W::posterKey($item['path'])], $W::continueTitles([$plex, $jellyfin]));
    $cache::put('paywarr:plays:v4:204', ['continue' => $items, 'seen' => [], 'next' => [], 'unread' => false], 60);
    $cache::put('paywarr:posters:bad', [$W::posterKey($jellyfin['path']) => true], 60);
    try {
        $shelves = mediaCall(ext(), 'posterShelves', $user, [
            ['label' => 'Open Plex', 'url' => 'https://app.plex.tv/'],
            ['label' => 'Open Jellyfin', 'url' => 'https://watch.example.test/'],
        ], [], ['one' => 'plex', 'two' => 'jellyfin']);
        same([['North Shore', null, 'https://app.plex.tv/'], ['Harbour', null, 'https://watch.example.test/web/index.html#/details?id=m1']],
            array_map(fn ($item) => [$item['title'], $item['src'], $item['url']], $shelves['continue']), 'the title and usable link are kept');
        same([], $cache::get('paywarr:pictures:204'), 'no unusable poster path is granted');
    } finally {
        foreach (['paywarr:plays:v4:204', 'paywarr:posters:bad', 'paywarr:pictures:204', 'paywarr:pictures:kept:204'] as $key) {
            $cache::forget($key);
        }
    }
});

test('watch: direct Plex, Silo, Jellyfin and Emby open the configured grant URL', function () {
    global $STUB;
    foreach (['plex', 'silo', 'jellyfin', 'emby'] as $type) {
        $service = viewer(20, ucfirst($type), $type);
        $direct = $type === 'silo' ? ['backend' => 'silo'] : ['backend' => 'own', 'media_type' => $type];
        $connection = $direct + ['host' => $STUB, 'public_url' => $type . '.example.test', 'api_key' => 'test-key'];
        $service->product->server->settings = settings($connection);
        $ext = new \TestWizarr($connection);
        $rows = mediaCall($ext, 'mediaServers', $service, $service->propertyArray(), ['login_url' => 'https://legacy.example.test'], [], [], [], time());
        same('https://' . $type . '.example.test', $rows[0]['open']['url'], "$type configured customer URL");
        same('Open ' . ucfirst($type), $rows[0]['open']['label'], "$type action belongs to the correct grant");

        $connection['public_url'] = 'ftp://invalid.example.test';
        $service->product->server->settings = settings($connection);
        $ext = new \TestWizarr($connection);
        $rows = mediaCall($ext, 'mediaServers', $service, $service->propertyArray(), [], [], [], [], time());
        same($type === 'plex' ? 'https://app.plex.tv/' : null, $rows[0]['open']['url'] ?? null, "$type fallback with no usable HTTP URL");
        $service->status = 'suspended';
        $rows = mediaCall($ext, 'mediaServers', $service, $service->propertyArray(), [], [], [], [], time());
        same(null, $rows[0]['open'], "$type no open action for a suspended subscription");
    }
});
