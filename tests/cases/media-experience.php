<?php

use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\PlaySource;

/** The shared media layer (Concerns/MediaExperience.php, docs/media-experience.md). */

if (!function_exists('theme')) {
    /** Paymenter's theme(): the design's settings of this test. */
    function theme($key, $default = null)
    {
        return $GLOBALS['__theme'][$key] ?? $default;
    }
}

test('media: two customers called the same on two servers never see each other\'s plays', function () {
    $play = fn (string $server, string $title) => ['server_type' => 'jellyfin', 'server_name' => $server, 'user' => ['username' => 'Anna'], 'media_type' => 'movie', 'media_title' => $title,
        'poster_url' => '/p/' . $title, 'percent_complete' => 40, 'progress_ms' => 2400000, 'total_duration_ms' => 6000000, 'started_at' => date('c')];
    $servers = [['server_name' => 'North', 'server_type' => 'jellyfin', 'server_id' => 'n'], ['server_name' => 'South', 'server_type' => 'jellyfin', 'server_id' => 's']];
    $source = plays($servers, [$play('North', 'Hers'), $play('South', 'Someone else\'s')]);
    $ext = mediaExt($source);
    $owned = function (\App\Models\Service $service) use ($ext, $source) {
        $accounts = mediaCall($ext, 'deviceAccounts', [$service]);

        return array_values(array_map(fn ($p) => $p['media_title'], array_filter(mediaCall($ext, 'recentPlays'),
            fn ($p) => mediaCall($ext, 'ownsDeviceRow', $accounts, $p, $p['user']['username']))));
    };
    same(['Hers'], $owned(viewer(1, 'North')), 'the plays on the server Paywarr named');
    same(["Someone else's"], $owned(viewer(2, 'south')), 'and the other customer theirs');
    same([], $owned(viewer(3, '')), 'a subscription that never kept its server: nothing rather than a guess');
    same([], $owned(viewer(4, 'West')), 'a server the play source does not know: nothing');
    same(1, $source->asked['history'], 'four customers, one question to the play source');

    $ext = mediaExt(plays([$servers[0]], [$play('North', 'Hers')], [['id' => 's', 'server_type' => 'jellyfin', 'server_name' => 'North', 'username' => 'anna']]));
    foreach (['', 'West'] as $server) {
        $accounts = mediaCall($ext, 'deviceAccounts', [viewer(3, $server)]);
        ok(!mediaCall($ext, 'ownsDeviceRow', $accounts, $play('North', 'Hers'), 'anna'), 'the only server Tracearr watches is not taken for the customer\'s');
        same([], Paywarr::streamsFor($ext->playClient()->streams(), $accounts), 'nor what plays there now');
        ok(!mediaCall($ext, 'hasWatched', [viewer(3, $server)]), 'nor "Watch something" ticked for them');
    }
});

test('media: mails, challenges and stream limits keep two customers with one name on two servers apart', function () {
    $north = viewer(1, 'North');
    $north->user_id = 11;
    $south = viewer(2, 'South');
    $south->user_id = 22;
    $row = fn (string $server, array $more = []) => $more + ['server_type' => 'jellyfin', 'server_name' => $server, 'server_id' => strtolower($server), 'user' => ['username' => 'Anna'], 'username' => 'Anna', 'started_at' => '2026-12-25T20:00:00Z'];
    $source = plays([['server_name' => 'North', 'server_type' => 'jellyfin'], ['server_name' => 'South', 'server_type' => 'jellyfin']]);
    $ext = mediaExt($source);
    $owners = mediaCall($ext, 'playOwners', [$north, $south]);
    same([11, 22, null, null], array_map(fn ($server) => mediaCall($ext, 'playOwner', $owners, $row($server)), ['north', 'South', 'West', '']), 'each by the server; another or none: nobody');

    $show = fn (string $server, string $title) => $row($server, ['media_type' => 'episode', 'show_title' => $title, 'grandparent_rating_key' => '7']);
    $episodes = [['server_type' => 'jellyfin', 'server_id' => 'south', 'grandparent_rating_key' => '7', 'title' => 'New one']];
    same([22 => ['Tides' => ['New one']]], Paywarr::newEpisodesFor($episodes, [$show('North', 'Harbour'), $show('South', 'Tides')], $owners), 'the same number is another show on another server');

    $known = [];
    $new = Paywarr::newDevices([$row('North', ['device' => 'Her TV']), $row('South', ['device' => 'His phone']), $row('West', ['device' => 'A stranger\'s'])], $owners, $known, 1);
    same([11 => ['Her TV'], 22 => ['His phone']], array_map(fn ($plays) => array_column($plays, 'device'), $new), 'a new device goes to its own customer');

    foreach ([$north, $south] as $service) {
        $service->product->settings = settings(['max_streams' => '1']);
    }
    same([], $ext->enforceStreamLimits([$row('North', ['id' => 'a']), $row('South', ['id' => 'b'])], [$north], 1000, $source), 'the other Anna\'s stream does not count, and is not stopped');
    same([], $ext->enforceStreamLimits([$row('North', ['id' => 'a']), $row('South', ['id' => 'b'])], [$north, $south], 1000, $source), 'one each');
    same([2 => 1], $ext->enforceStreamLimits([$row('North', ['id' => 'a']), $row('South', ['id' => 'b']), $row('South', ['id' => 'c'])], [$north, $south], 1000, $source), 'two on one: that customer only');
});

test('media: a server\'s name proves whose play it is only when no other server of the shop has it', function () {
    $record = fn (int $id, string $name, string $host, string $type = 'jellyfin') => (object) ['id' => $id, 'name' => $name, 'extension' => 'Paywarr',
        'settings' => settings(['backend' => $type === 'silo' ? 'silo' : 'own', 'media_type' => $type, 'host' => $host, 'api_key' => 'k'])];
    $north = $record(9, 'North', 'http://north.test');
    $names = function (array $records, string $label, string $suffix = ':1', array $more = []) use ($north): array {
        \TestWizarr::$additionalServers = $records;
        try {
            $service = viewer(1, $label);
            $service->product->server = $north;

            return mediaCall(mediaExt(plays([])), 'serverNames', $service, $suffix, ['wizarr_server' . $suffix => $label] + $more);
        } finally {
            \TestWizarr::$additionalServers = [];
        }
    };
    $south = $record(10, 'South', 'http://south.test');
    same(['north', 'jellyfin'], $names([$north], 'Jellyfin'), 'the only Jellyfin: its name in Paywarr, and the bare type recorded for it');
    same(['north'], $names([$north], '', ''), 'a subscription without a recorded name: the server its product is on');
    same(['north'], $names([$north, $south], 'Jellyfin'), 'two Jellyfins: the bare type is neither');
    same(['north', 'north trials'], $names([$north, $record(11, 'North trials', 'http://NORTH.test/')], '', ''), 'two Paywarr servers on one Jellyfin');
    same([], $names([$north, $record(10, 'North', 'http://south.test')], '', ''), 'two servers with one name: no proof');

    $identity = hash('sha256', 'jellyfin|http://south.test');
    same(['south'], $names([$north, $south], 'South', ':1000000010', ['paywarr_server_connection:1000000010' => $identity]), 'an additional server: its own name, never the main one\'s');

    \TestWizarr::$additionalServers = [$north, $south];
    $told = mediaCall(mediaExt(plays([['server_name' => 'north', 'server_type' => 'jellyfin', 'server_id' => 'n'], ['server_name' => 'Basement', 'server_type' => 'jellyfin', 'server_id' => 's']])), 'unlinkedServers');
    ok(count($told) === 1 && str_contains($told[0], '"south"') && str_contains($told[0], 'basement'), 'the admin is told which server has another name in Tracearr');
    \TestWizarr::$additionalServers = [$record(1, 'Silo A', 'http://a.test', 'silo')];
    same(null, mediaExt(plays([]))->siloNames('http://a.test/'), 'one Silo: every Silo account is on it');
    \TestWizarr::$additionalServers[] = $record(2, 'Silo B', 'http://b.test', 'silo');
    same([['silo a'], []], [mediaExt(plays([]))->siloNames('http://a.test/'), mediaExt(plays([]))->siloNames('http://c.test')], 'two: only the one asked, and none when it is not known');
    \TestWizarr::$additionalServers = [];
});

test('media: a server is known by its ID in Tracearr, so a new name on either side changes nothing', function () {
    $shop = fn (string $north, string $south, array $chosen = []) => ['jellyfin|n' => ['type' => 'jellyfin', 'names' => [$north], 'chosen' => $chosen], 'jellyfin|s' => ['type' => 'jellyfin', 'names' => [$south], 'chosen' => []]];
    $seen = fn (string $one, string $two) => [['id' => '1', 'type' => 'jellyfin', 'name' => $one], ['id' => '2', 'type' => 'jellyfin', 'name' => $two]];
    $ids = fn (array $links) => array_map(fn ($link) => $link['id'], $links);
    $both = ['jellyfin|n' => '1', 'jellyfin|s' => '2'];

    $kept = Paywarr::linkServers($shop('north', 'south'), $seen('north', 'south'), []);
    same($both, $ids($kept), 'found by the name once');
    same($both, $ids(Paywarr::linkServers($shop('attic', 'south'), $seen('north', 'south'), $kept)), 'a new name in Paywarr');
    $links = Paywarr::linkServers($shop('north', 'south'), $seen('cellar', 'south'), $kept);
    same([$both, 'cellar'], [$ids($links), $links['jellyfin|n']['name']], 'a new name in Tracearr, and plays are read under that one');
    same($both, $ids(Paywarr::linkServers($shop('attic', 'south'), null, $kept)), 'Tracearr is down: what was found holds');
    same([], $ids(Paywarr::linkServers($shop('north', 'south'), $seen('south', 'north'), $kept)), 'the two changed names: not certain, so neither, and not the other one\'s either');
    same(['jellyfin|n' => '2'], $ids(Paywarr::linkServers($shop('north', 'south', ['2']), $seen('north', 'south'), $kept)), 'what the admin chose comes first, and nobody else gets that server');
    same(['jellyfin|s' => '2'], $ids(Paywarr::linkServers($shop('north', 'south', ['9']), $seen('north', 'south'), [])), 'one that is chosen and gone is not replaced by its name');
    same([], $ids(Paywarr::linkServers($shop('north', 'north'), $seen('north', 'north'), [])), 'one name for two: no proof');
    same(['jellyfin|s' => '2'], $ids(Paywarr::linkServers($shop('basement', 'south'), $seen('north', 'south'), [])), 'a name that is not there is not guessed');
    same([['id' => '1', 'name' => '']], array_values(Paywarr::linkServers(['jellyfin|n' => ['type' => 'jellyfin', 'names' => ['a'], 'chosen' => ['1']]], $seen('home', 'home'), [])), 'chosen among two with one name: its ID counts, the name does not');

    $record = fn (int $id, string $name, string $host) => (object) ['id' => $id, 'name' => $name, 'extension' => 'Paywarr', 'settings' => settings(['backend' => 'own', 'media_type' => 'jellyfin', 'host' => $host, 'api_key' => 'k'])];
    $watched = fn (string $north) => [['server_name' => $north, 'server_type' => 'jellyfin', 'server_id' => 'n'], ['server_name' => 'South', 'server_type' => 'jellyfin', 'server_id' => 's']];
    $play = fn (string $server, string $id) => ['server_type' => 'jellyfin', 'server_name' => $server] + ($id !== '' ? ['server_id' => $id] : []);
    try {
        \TestWizarr::$additionalServers = [$north = $record(9, 'North', 'http://north.test'), $record(10, 'South', 'http://south.test')];
        $service = viewer(1, 'Jellyfin');
        $service->product->server = $north;
        mediaCall(mediaExt(plays($watched('North'))), 'playServers');
        $north->name = 'Attic';
        $ext = mediaExt(plays($watched('Cellar')));
        $accounts = mediaCall($ext, 'deviceAccounts', [$service]);
        $mine = fn (array $row) => mediaCall($ext, 'ownsDeviceRow', $accounts, $row, 'anna');
        same([true, true, true, false, false, false], [$mine($play('North', 'n')), $mine($play('Cellar', 'n')), $mine($play('Cellar', '')), $mine($play('South', 's')), $mine($play('Cellar', 's')), $mine($play('Attic', ''))],
            'after two new names: by ID whatever the play calls it; another ID never, also under the same name');
        same([1, null], array_map(fn ($row) => mediaCall($ext, 'playOwner', ['jellyfin|anna' => array_fill_keys(array_keys($accounts['jellyfin|anna']), 1)], $row + ['username' => 'anna']), [$play('Cellar', 'n'), $play('Cellar', 's')]), 'and so for mails');
        same(['cellar'], $ext->serverNames($service, ':1', ['wizarr_server:1' => 'Jellyfin']), 'My stats is told the name it has in Tracearr now');
    } finally {
        \TestWizarr::$additionalServers = [];
        Paywarr::storePut('play_servers', []);
    }
});

test('media: a wide picture comes from the media server the play was on, and only when that is certain', function () {
    $record = fn (int $id, string $name, string $host, string $type) => (object) ['id' => $id, 'name' => $name, 'extension' => 'Paywarr', 'settings' => settings(['backend' => 'own', 'media_type' => $type, 'host' => $host, 'api_key' => 'secret-key'])];
    try {
        \TestWizarr::$additionalServers = [$record(9, 'North', 'http://north.test', 'jellyfin'), $record(10, 'Den', 'http://den.test:32400', 'plex')];
        Paywarr::storePut('play_servers', []);
        $ext = mediaExt(plays([['server_name' => 'North', 'server_type' => 'jellyfin', 'server_id' => 'n'], ['server_name' => 'Den', 'server_type' => 'plex', 'server_id' => 'd']]));
        $path = fn (array $play) => mediaCall($ext, 'backdropPath', $play + ['media_type' => 'movie', 'rating_key' => 'abc-1', 'server_type' => 'jellyfin', 'server_id' => 'n']);
        same('art:9:abc-1', $path([]), 'a film');
        same('art:9:show7', $path(['media_type' => 'episode', 'grandparent_rating_key' => 'show7']), 'an episode has its series\' picture');
        same('art:10:42', $path(['server_type' => 'plex', 'server_id' => 'd', 'rating_key' => '42']), 'Plex');
        same([null, null, null, null], [$path(['server_id' => 'x']), $path(['server_id' => '']), $path(['server_type' => 'silo']), $path(['rating_key' => '../../System'])], 'another server, none, Silo, or an ID that is none: no picture');
        same('2~tautulli-art:42', $path(['server_type' => 'plex', 'rating_key' => '42', 'poster_url' => '2~tautulli:42']), 'through the Tautulli that told of it');
    } finally {
        \TestWizarr::$additionalServers = [];
        Paywarr::storePut('play_servers', []);
    }
    $T = \Paymenter\Extensions\Servers\Paywarr\TautulliClient::class;
    same([true, true, false, false, false], array_map([$T, 'isPosterPath'], ['tautulli:42', 'tautulli-art:42:720', 'tautulli-art:42', 'tautulli:42:720', 'tautulli-art:42:720/../x']), 'only a number and a width');
    $item = mediaCall($ext, 'withBackdrop', ['art' => 'art:9:abc', 'title' => 'A'], []);
    ok(str_ends_with($item['backdropSet'], ' 1440w') && str_contains($item['backdropSet'], ' 720w') && count($item['arts']) === 2, 'one for a phone, one for a computer');
    ok(!str_contains($item['backdrop'] . $item['backdropSet'], 'abc'), 'the address does not say which title');
    same(null, mediaCall($ext, 'withBackdrop', ['art' => 'art:9:abc'], [array_key_last($item['arts']) => true])['backdrop'], 'one the server did not have is not asked for again');
    same(null, mediaCall($ext, 'withBackdrop', ['art' => null], [])['backdrop'], 'none: the design draws without');
});

test('media: a picture is served only to who was shown it, also when it is kept already', function () {
    $ext = mediaExt(plays([]));
    $key = Paywarr::posterKey('/api/v1/images/proxy?x');
    $get = function (?int $who, bool $showcase = false) use ($key) {
        \Illuminate\Support\Facades\Auth::$user = $who === null ? null : (object) ['id' => $who];
        $ext = ext($showcase ? ['showcase' => '1'] : []);
        try {
            return $ext->posterImage($key)->headers['Cache-Control'] ?? 'served';
        } catch (Throwable $e) {
            return 'refused';
        }
    };
    $was = \Illuminate\Support\Facades\Auth::$user ?? null;
    Cache::put('paywarr:poster:' . $key, ['type' => 'image/png', 'body' => base64_encode('x')], 60);
    mediaCall($ext, 'givePictures', '11', [$key => '/api/v1/images/proxy?x']);
    same(['private, max-age=86400', 'refused', 'refused'], [$get(11), $get(22), $get(null)], 'the customer; another one; a visitor');
    mediaCall($ext, 'givePictures', 'public', [$key => '/api/v1/images/proxy?x']);
    same(['public, max-age=86400', 'refused'], [$get(null, true), $get(null)], 'the selection for visitors, and no longer once it is switched off');
    foreach (['paywarr:pictures:11', 'paywarr:pictures:public', 'paywarr:poster:' . $key] as $kept) {
        Cache::forget($kept);
    }
    \Illuminate\Support\Facades\Auth::$user = $was;
});

test('media: each part has its own switch, and one that is off is not asked for', function () {
    $fields = require dirname(__DIR__, 2) . '/themes/paywarr/data/media-fields.php';
    $code = file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/Concerns/MediaExperience.php') . file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/Concerns/Posters.php');
    foreach (array_filter($fields, fn (array $field) => str_starts_with($field['name'], 'media_')) as $field) {
        $part = substr($field['name'], 6);
        ok($field['default'] === true && (str_contains($code, "showsMedia('$part')") || str_contains($code, "\$on('$part',")), "$part: on from the start, and the switch is read");
    }
    $was = $GLOBALS['__theme'] ?? [];
    $source = plays([], [], [['id' => 's']]);
    $ext = mediaExt($source);
    $GLOBALS['__theme'] = ['media_playing' => false, 'media_continue' => false];
    same([false, false, true], array_map(fn ($part) => mediaCall($ext, 'showsMedia', $part), ['playing', 'continue', 'requests']), 'each for itself');
    $GLOBALS['__theme'] = $was;
});

test('media: what is playing, only the customer\'s own, with how far it is', function () {
    $stream = ['id' => 'a', 'server_type' => 'jellyfin', 'server_name' => 'North', 'username' => 'anna', 'show_title' => 'Harbour', 'media_title' => 'Low Tide', 'season_number' => 2, 'episode_number' => 4,
        'device' => 'Apple TV', 'player' => 'Swiftfin', 'state' => 'paused', 'progress_ms' => 1500000, 'duration_ms' => 3000000, 'started_at' => '2026-12-25T20:00:00Z'];
    $row = Paywarr::playingRow($stream);
    same(['a', 'Harbour', 'S02E04 · Low Tide', 50, 1500000, true, 'Apple TV'], [$row['id'], $row['title'], $row['episode'], $row['percent'], $row['left'], $row['paused'], $row['device']], 'a show');
    $row = Paywarr::playingRow(['id' => 'b', 'media_title' => 'A Film', 'player' => 'Plex Web']);
    same(['A Film', '', null, null, false, 'Plex Web'], [$row['title'], $row['episode'], $row['percent'], $row['left'], $row['paused'], $row['device']], 'a source that gives no position: none is made up');
});

test('media: a subscription\'s servers, each once, with its users, its state and the way in', function () {
    $ext = mediaExt(plays([]));
    $service = viewer(7, 'North');
    $service->product->settings['max_streams'] = 3;
    $service->properties()->updateOrCreate(['key' => 'wizarr_users:2'], ['name' => 'users', 'value' => '']);
    $service->properties()->updateOrCreate(['key' => 'wizarr_server:2'], ['name' => 'server', 'value' => 'Plex']);
    $service->properties()->updateOrCreate(['key' => 'wizarr_invite_code:2'], ['name' => 'code', 'value' => 'abc']);
    $service->properties()->updateOrCreate(['key' => 'wizarr_invite_url:2'], ['name' => 'url', 'value' => 'https://join.example.com/j/abc']);
    $now = 1_800_000_000;
    $keep = \App\Models\Property::$rows;
    Paywarr::storePut('status_servers', ['tracearr:North' => ['name' => 'North', 'type' => 'jellyfin', 'up' => false, 'since' => $now - 600, 'checked' => $now - 30, 'servers' => []],
        'tracearr:Plex' => ['name' => 'Plex', 'type' => 'plex', 'up' => true, 'since' => 5, 'checked' => $now - 86400, 'servers' => []]]);
    $watch = [['label' => 'Open North', 'url' => 'https://north.example.com', 'services' => [7]], ['label' => 'Open South', 'url' => 'https://south.example.com', 'services' => [8]]];
    $create = [['label' => 'Create your user', 'url' => 'https://join.example.com/j/abc', 'services' => [7]]];
    $row = mediaCall($ext, 'mediaService', $service, $watch, $create, ['tracearr:North' => ['percent' => 99.4]], $now);
    same(['Family', 'active', 3, 1, false], [$row['name'], $row['status'], $row['streams'], $row['seats'], $row['extra']], 'the subscription');
    [$north, $plex] = $row['servers'];
    same(['North', 'jellyfin', ['anna'], 'https://north.example.com', null], [$north['name'], $north['type'], $north['users'], $north['open']['url'], $north['create']], 'a server with a user: Open, and only this subscription\'s');
    same([false, 99.4], [$north['up'], $north['uptime']], 'the monitor says it is down');
    same(['Plex', [], null, 'https://join.example.com/j/abc'], [$plex['name'], $plex['users'], $plex['open'], $plex['create']['url'] ?? null], 'a server without a user: create it');
    same(null, $plex['up'], 'last looked at a day ago: not known, not "running"');
    $service->status = 'suspended';
    $row = mediaCall($ext, 'mediaService', $service, $watch, $create, [], $now);
    same([null, null], [$row['servers'][0]['open'], $row['servers'][1]['create']], 'paused: no way in');
    \App\Models\Property::$rows = $keep;
});

test('media: libraries by name, and one without a name is left out', function () {
    same([['name' => 'Films', 'type' => 'plex', 'count' => 12], ['name' => 'Series', 'type' => '', 'count' => 3]], Paywarr::libraryRows([
        ['name' => ' Films ', 'server_type' => 'plex', 'movie_count' => 12], ['library_name' => 'Series', 'show_count' => '3'], ['server_type' => 'emby', 'movie_count' => 9],
    ]), 'what the source gives');
});

test('media: a request\'s steps, and the classic dashboard draws the same data', function () {
    same([3, 2, 2, 1, 0, 0], array_map(fn ($s) => Paywarr::requestStage($s)['stage'], ['available', 'partial', 'approved', 'pending', 'declined', 'failed']), 'asked, on its way, ready; refused and failed are no step');
    $ext = mediaExt(plays([]));
    $html = mediaCall($ext, 'dashboardRequestsCard', ['mine' => [['title' => 'Up <b>', 'year' => 2009] + Paywarr::requestStage('available')], 'left' => ['Requests left: 2'], 'url' => '/paywarr/requests']);
    ok(str_contains($html, 'Up &lt;b&gt;') && str_contains($html, '✅ Ready to watch') && str_contains($html, 'Requests left: 2'), 'the card');
    same('', mediaCall($ext, 'dashboardRequestsCard', null), 'without requests: no card');
    $item = ['title' => 'Low Tide', 'show' => 'Harbour', 'type' => 'episode', 'percent' => 40, 'src' => '/paywarr/poster/k', 'url' => 'https://north.example.com'];
    $html = mediaCall($ext, 'hubPosterRows', ['continue' => [$item], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []]);
    ok(str_contains($html, 'Continue watching') && str_contains($html, 'src="/paywarr/poster/k"') && str_contains($html, 'href="https://north.example.com"'), 'the shelf');
    same(1, substr_count($html, '<section'), 'empty shelves are left out');
});

test('media: a design draws the parts itself or leaves them to the classic dashboard, never both', function () {
    $code = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/Concerns/Dashboard.php');
    ok(preg_match('/designDrawsMedia\(\)\) \{\s*return \[\];/', $code) === 1, 'the hook stays empty for such a design');
    ok(str_contains($code, "designDrawsMedia() ? view('media.more', ['media' => \$this->mediaMore(\$user)])->render() : \$this->dashboardMoreHtml(\$user)"), 'and the later part is its own');
    $later = (string) file_get_contents(dirname(__DIR__, 2) . '/themes/paywarr/views/parts/media/later.blade.php');
    ok(str_contains($later, "credentials: 'same-origin'") && str_contains($later, 'aria-busy'), 'the shared part fetches it');
    $stop = (string) file_get_contents(dirname(__DIR__, 2) . '/themes/paywarr/views/parts/media/stop.blade.php');
    ok(str_contains($stop, '@csrf') && str_contains($stop, "route('extensions.wizarr.devices')") && str_contains($stop, 'name="stop"'), 'stopping goes through My devices, which checks whose stream it is');
});

test('media servers: the first server of a new shop can be added before there are any settings', function () {
    Paywarr::storePut('settings', null);
    Paywarr::forgetGlobalSettings();
    // As in Paymenter: without a saved server, asking for a setting fails.
    $new = new class([]) extends Paywarr
    {
        public function config($key)
        {
            throw new RuntimeException("no server to read $key from");
        }
    };
    foreach (['plex', 'jellyfin', 'emby', 'silo'] as $type) {
        $names = array_column($new->getConfig(['connection_type' => $type]), 'name');
        ok(in_array('host', $names, true) && !in_array('play_server', $names, true), "$type: its fields, without a choice there is nothing for");
    }
});

test('media: what was seen lately holds each title once a day, with its time, and nothing older', function () {
    $play = fn (string $title, string $at, float $percent = 100, string $path = '/p') => ['title' => $title, 'show' => '', 'percent' => $percent, 'watched' => $percent > 90, 'path' => $path, 'at' => strtotime($at)];
    $plays = [$play('A', '2026-12-25 21:00'), $play('A', '2026-12-25 19:00'), $play('A', '2026-12-24 20:00', 40), $play('B', '2026-12-24 18:00', 1), $play('C', '2026-12-23 18:00', 50, ''), $play('D', '2026-12-10 18:00')];
    $seen = Paywarr::seenTitles($plays, strtotime('2026-12-17'));
    same([['A', '25 21'], ['A', '24 20']], array_map(fn ($p) => [$p['title'], date('d H', $p['at'])], $seen), 'the latest play of a title each day; not a glance, nor one without a poster');
});

test('media: every design that draws the parts keeps to what it is given, loads pictures late and stands without them', function () {
    $root = dirname(__DIR__, 2);
    foreach (glob("$root/theme-packs/paywarr-*/views/media/more.blade.php") as $file) {
        $pack = dirname($file, 3);
        $name = basename($pack);
        $views = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$pack/views", FilesystemIterator::SKIP_DOTS)) as $view) {
            $views[(string) $view] = (string) file_get_contents((string) $view);
        }
        $all = implode("\n", $views);
        // The board and the parts it is made of; "more" comes after the page.
        $board = implode("\n", array_filter($views, fn (string $path): bool => dirname($path) === "$pack/views/media" && $path !== $file, ARRAY_FILTER_USE_KEY));
        $more = $views[$file];
        same(1, substr_count($all, "@include('parts.media.later'"), "$name: the later part is asked for once");
        ok(str_contains($board, "\$media['links']") && str_contains($board, "\$media['actions']") && str_contains($board, "\$media['checklist']") && str_contains($board, "\$media['notices']") && str_contains($board, "\$media['community']"), "$name: everything that comes with the page is drawn");
        foreach (['playing', 'requests', 'coming', 'libraries', 'stats', 'episodes'] as $part) {
            ok(str_contains($more, "\$media['$part']"), "$name draws $part");
        }
        ok(str_contains($more, "@include('parts.media.stop'"), "$name: a stream can be stopped");
        ok(!preg_match('/Connections::|Http::|config\(\'services|https?:\/\//', $board . $more), "$name asks no server");
        foreach ($views as $path => $view) {
            preg_match_all('/<img\b(?:[^>]|(?<=[-=])>)*/', $view, $found);
            foreach ($found[0] as $img) {
                if (preg_match('/\$(item|src)\b/', $img) && str_contains($path, '/media/')) {
                    ok(str_contains($img, 'onerror=') && str_contains($img, 'referrerpolicy="no-referrer"'), "$name: a picture that fails leaves the design standing");
                }
            }
        }
        preg_match_all('/data-place="([\w-]+)"/', $more, $places);
        foreach ($places[1] as $place) {
            ok(str_contains(str_replace($more, '', $all), "id=\"$place\""), "$name: #$place is on the page");
        }
        if (str_contains($more, 'backdrop')) {
            ok((str_contains($more, "\$item['backdrop'] ?? \$item['src']") || str_contains($more, "@if(\$item['backdrop'] ?? null)")) && str_contains($more, 'sizes='), "$name: the poster stands in for a wide picture, and the browser chooses the size");
        }
        ok(!preg_match('/https:\/\/|data:image|lorem|sintel/i', $more), "$name brings no titles or pictures of its own");
    }
});

test('media: rule breaks and the month\'s viewers go by the server too, and "can\'t be read" is not "none"', function () {
    $north = viewer(1, 'North');
    $north->user_id = 11;
    $south = viewer(2, 'South');
    $south->user_id = 22;
    $break = fn (string $server) => ['id' => $server, 'rule' => ['name' => 'Two places'], 'severity' => 'high', 'created_at' => '2026-11-05T20:00:00Z', 'server' => ['type' => 'jellyfin', 'name' => $server], 'user' => ['username' => 'Anna']];
    $servers = [['server_name' => 'North', 'server_type' => 'jellyfin'], ['server_name' => 'South', 'server_type' => 'jellyfin']];
    \Illuminate\Support\Facades\Cache::forget('paywarr:tracearr:violations:30');
    $rows = mediaExt($source = plays($servers, [], [], [$break('North'), $break('South'), $break('West')]))->sharingRows([$north, $south], 30, $source);
    same([1, 2, null], array_map(fn ($row) => $row['service']?->id, $rows), 'each Anna her own; one on a server that is not theirs is nobody\'s');

    \Illuminate\Support\Facades\Cache::forget('paywarr:tracearr:violations:30');
    $told = '';
    try {
        mediaExt(brokenPlays())->sharingRows([$north], 30, brokenPlays());
    } catch (RuntimeException $e) {
        $told = $e->getMessage();
    }
    same('down', $told, 'a play source that is down says so');
    same(null, \Illuminate\Support\Facades\Cache::get('paywarr:tracearr:violations:30'), 'and that is not kept as an answer');

    $play = fn (string $server) => ['server_type' => 'jellyfin', 'server_name' => $server, 'user' => ['username' => 'Anna'], 'media_type' => 'movie', 'media_title' => 'Sintel', 'duration_ms' => 3600000, 'started_at' => '2026-11-05T20:00:00Z'];
    $now = strtotime('2026-11-20 12:00');
    $report = fn (array $plays) => mediaExt(plays($servers, $plays))->monthlyReport('2026-11', $now, [$north, $south], [], null, [])['watching'];
    same(2, $report([$play('North'), $play('South')])['viewers'], 'two people with one name are two viewers');
    same(null, $report([$play('North')])['from'], 'the whole month was read');
    same(strtotime('2026-11-05T20:00:00Z'), $report(array_fill(0, 20000, $play('North')))['from'], 'a list cut at its limit says from when it counts');
});

test('challenges: a media server that does not answer takes nothing from anyone, and the prizes wait for it', function () {
    $c = ['ends' => 1000, 'progress' => [1 => 9.0, 2 => 3.0]];
    same([[2 => 4.0, 1 => 2.0], true], Paywarr::challengeStep($c, [2 => 4.0, 1 => 2.0], true, 1000), 'everything was read: as counted');
    same([[1 => 9.0, 2 => 4.0], false], Paywarr::challengeStep($c, [2 => 4.0, 1 => 2.0], false, 1000), 'part of it was not: nobody goes back, and no prizes yet');
    same(true, Paywarr::challengeStep($c, [], false, 1000 + 3 * 86400)[1], 'after three days the prizes are given on what is known');
    same(false, Paywarr::challengeStep($c, [], true, 999)[1], 'not before the end');
    $c += ['starts' => 500];
    same([[1 => 9.0, 2 => 4.0], false], Paywarr::challengeStep($c, [2 => 4.0, 1 => 2.0], true, 1000 + 30 * 86400, 600), 'more plays than can be read: nobody goes back, and it never settles by itself');
    same(true, Paywarr::challengeStep($c, [2 => 4.0], true, 1000, 400)[1], 'cut before it began: all of it was counted');

    $silo = viewer(3, '', 'silo');
    $whole = true;
    $plays = (new ReflectionMethod(Paywarr::class, 'challengePlays'))->invokeArgs(mediaExt(plays([])), [0, [[$silo, 5]], [], &$whole]);
    same([[], false], [$plays, $whole], 'a Silo that can\'t be read is told');
});

test('challenges: with more plays than can be read, staff give the prizes, once', function () {
    $now = time();
    $play = ['started_at' => date('c', $now - 3600), 'server_type' => 'jellyfin', 'server_name' => 'North', 'user' => ['username' => 'Anna'], 'media_type' => 'movie', 'media_title' => 'Sintel', 'duration_ms' => 3600000];
    $c = ['id' => 'c1', 'title' => 'Winter', 'metric' => 'movies', 'goal' => 50, 'prize' => 'wallet', 'amount' => 5, 'starts' => $now - 86400, 'ends' => $now - 60, 'made' => 0, 'progress' => [], 'progress_at' => 0, 'awarded' => null, 'winners' => []];
    (new ReflectionMethod(Paywarr::class, 'putChallenges'))->invoke(null, ['c1' => $c]);
    mediaExt(plays([], array_fill(0, 20000, $play)))->runChallenges($now);
    $kept = Paywarr::challenges()['c1'];
    same([null, $now - 3600, true], [$kept['awarded'], $kept['counted_from'], Paywarr::challengeWaits($kept)], 'not settled, and it says from when it counts');
    $told = implode(' ', mediaExt(plays([]))->healthProblems([], [], $now));
    ok(str_contains($told, 'The challenge "Winter" has ended'), 'staff are told: ' . $told);
    same([], mediaExt(plays([]))->settleChallenge('c1'), 'staff settle it; nobody reached the goal here');
    ok(Paywarr::challenges()['c1']['awarded'] !== null, 'settled');
    tellsCustomer(fn () => mediaExt(plays([]))->settleChallenge('c1'), 'does not wait for you', 'only once');
    (new ReflectionMethod(Paywarr::class, 'putChallenges'))->invoke(null, []);
});

test('media: the kept ways in are in the language of the page, not of the one before', function () {
    $user = service()->user;
    $links = fn (string $label) => ['da' => [['label' => $label, 'url' => 'https://silo.example.com', 'services' => [1]]]];
    foreach (['wizarr:nav-watch:' => 'watchLinksOf', 'wizarr:nav-invite:' => 'navInviteLinks'] as $key => $method) {
        Cache::put($key . $user->id, $links('Åbn Silo'));
        same(['Åbn Silo'], inLocale('da', fn () => array_column(mediaCall(ext(), $method, $user), 'label')), "$method: kept in Danish");
        ok(!in_array('Åbn Silo', array_column(mediaCall(ext(), $method, $user), 'label'), true), "$method: not shown on an English page");
    }
});

/** A customer whose user is number 7 on a Silo, as Silo has answered since 19 November 2026. */
function siloViewer(int $id = 1): \App\Models\Service
{
    $service = viewer($id, '', 'silo');
    $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => '7:anna:silo']);
    $service->product->server = (object) ['id' => 9, 'name' => 'Silo', 'extension' => 'Paywarr',
        'settings' => settings(['backend' => 'silo', 'host' => $GLOBALS['STUB'] . '/silo', 'api_key' => 'sa_full'])];

    return $service;
}

/** What Watch gets for these subscriptions: [playing, state of playing, plays]. */
function siloWatch(Paywarr $ext, array $services): array
{
    Cache::$store = [];
    \App\Models\Service::$all = $services;
    $services[0]->user_id = 1;
    $user = (object) ['id' => 1];
    $asked = [];
    $playing = (new ReflectionMethod(Paywarr::class, 'mediaPlaying'))->invokeArgs($ext, [$user, &$asked]);

    return [$playing, mediaCall($ext, 'mediaStates', $asked)['playing']['state'], mediaCall($ext, 'myPlays', $user)];
}

test('media: what plays on Silo, and what was started there, comes from Silo itself', function () {
    $live = ['session_id' => 's1', 'user_id' => '7', 'username' => 'anna', 'media_item_id' => 'ep-3', 'media_title' => 'Undertow', 'media_type' => 'episode', 'series_title' => 'Glass Harbor',
        'season_number' => 1, 'episode_number' => 3, 'position_seconds' => 600, 'file_duration' => 2400, 'is_paused' => false, 'client_label' => 'Living room TV', 'client_ip' => '192.0.2.7'];
    $ended = ['session_id' => 'h1', 'user_id' => '7', 'username' => 'anna', 'media_item_id' => 'mov-1', 'media_title' => 'Arrival Point', 'media_type' => 'movie', 'series_title' => '', 'season_number' => null, 'episode_number' => null,
        'started_at' => date('c', time() - 7200), 'ended_at' => date('c', time() - 3600), 'end_position_seconds' => 1500, 'played_seconds' => 1400, 'duration_seconds' => 6000.0, 'completed' => false];
    $watch = fn (array $what) => stub('/_test/silo-watch', $what);
    $watch(['watching' => [$live, ['session_id' => 's2', 'user_id' => '8', 'media_title' => 'Someone else\'s'] + $live], 'plays' => [$ended]]);

    foreach (['without Tracearr' => ext(), 'with a Tracearr that does not watch it' => mediaExt(plays([['server_id' => 'n', 'server_name' => 'North', 'server_type' => 'jellyfin']])), 'with a Tracearr that is down' => mediaExt(brokenPlays())] as $how => $ext) {
        [$playing, $state, $plays] = siloWatch($ext, [siloViewer()]);
        same([['Glass Harbor', 'S01E03 · Undertow', 'Living room TV', 25, '', 'Silo']], array_map(fn ($p) => [$p['title'], $p['episode'], $p['device'], $p['percent'], $p['id'], $p['server']], $playing), "$how: their own only, and no Stop");
        same('ready', $state, "$how: known");
        same([['Arrival Point', 25.0, 4500000]], array_map(fn ($p) => [$p['title'], $p['percent'], $p['left']], $plays['continue']), "$how: to go on with");
        same([1, false], [count($plays['seen']), $plays['unread']], "$how: seen this week");
    }

    $watch(['plays' => [array_diff_key($ended, ['end_position_seconds' => 1]) + ['watched_seconds' => 1500]],
        'watching' => [array_diff_key(['media_title' => 'Glass Harbor S1', 'episode_name' => 'Undertow', 'series_name' => 'Glass Harbor'] + $live, ['series_title' => 1, 'media_item_id' => 1])]]);
    [$playing, , $plays] = siloWatch(ext(), [siloViewer()]);
    same(['S01E03 · Undertow', 25.0], [$playing[0]['episode'], $plays['continue'][0]['percent']], 'a Silo from before the new names');

    $watch(['watching' => null, 'plays' => null]);
    [$playing, $state, $plays] = siloWatch(ext(), [siloViewer()]);
    same([[], 'away', true], [$playing, $state, $plays['unread']], 'a Silo that does not answer is told, never taken for nothing');

    $watch(['watching' => [$live], 'plays' => [$ended]]);
    $source = plays([['server_id' => 'x', 'server_name' => 'Silo', 'server_type' => 'silo']], [], [['id' => 't1', 'server_id' => 'x', 'server_type' => 'silo', 'server_name' => 'Silo', 'username' => 'anna', 'media_title' => 'From Tracearr']]);
    $service = siloViewer();
    \TestWizarr::$additionalServers = [$service->product->server];
    try {
        same(['From Tracearr'], array_column(siloWatch(mediaExt($source), [$service])[0], 'title'), 'a Tracearr that watches it: once, and it can be stopped there');
    } finally {
        \TestWizarr::$additionalServers = [];
    }
});
