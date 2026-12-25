<?php

use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\PlaySource;

/** The shared media layer (Concerns/MediaExperience.php, docs/media-experience.md). */

/** A play source with these rows, that counts how often it is asked. */
function plays(array $servers, array $history = [], array $streams = []): PlaySource
{
    return new class($servers, $history, $streams) implements PlaySource
    {
        public array $asked = [];

        public function __construct(private array $servers, private array $history, private array $streams) {}

        private function row(string $what): array
        {
            $this->asked[$what] = ($this->asked[$what] ?? 0) + 1;

            return $this->$what;
        }

        public function name(): string { return 'Tracearr'; }
        public function servers(): array { return $this->row('servers'); }
        public function streams(): array { return $this->row('streams'); }
        public function history(int $since, int $max = 3000): array { return $this->row('history'); }
        public function terminate(string $sessionId, string $reason): void {}
        public function violations(int $since, int $max = 500): array { return []; }
        public function recentlyAdded(int $since, int $max = 300): array { return []; }
        public function recentlyAddedEpisodes(int $since, int $max = 1000): array { return []; }
        public function libraries(): array { return []; }
        public function poster(string $path): ?array { return null; }
        public static function isPosterPath(string $path): bool { return true; }
    };
}

/** The extension with that play source, and nothing kept from another test. */
function mediaExt(PlaySource $source): Paywarr
{
    foreach (['paywarr:plays:30', 'paywarr:streams:now', 'paywarr:tracearr:silo', 'paywarr:catalog-tracearr-servers', 'paywarr:continue:v2:1', 'paywarr:recs:v3:1'] as $key) {
        Cache::forget($key);
    }
    $ext = ext(['tracearr_url' => 'http://tracearr.test', 'tracearr_api_key' => 'k']);
    (new ReflectionProperty(Paywarr::class, 'playClient'))->setValue($ext, $source);

    return $ext;
}

/** A subscription whose user "anna" is on the named server ('' = a subscription that never kept the name). */
function viewer(int $id, string $server, string $type = 'jellyfin', string $name = 'anna'): \App\Models\Service
{
    $service = wizarrService($id);
    $service->product->name = 'Family';
    $service->product->server->id = 9;
    $service->product->server->name = 'Media';
    $service->product->server_id = 9;
    $service->properties()->updateOrCreate(['key' => 'wizarr_users:1'], ['name' => 'users', 'value' => "5:$name:$type"]);
    if ($server !== '') {
        $service->properties()->updateOrCreate(['key' => 'wizarr_server:1'], ['name' => 'server', 'value' => $server]);
    }

    return $service;
}

function mediaCall(Paywarr $ext, string $method, mixed ...$with): mixed
{
    return (new ReflectionMethod(Paywarr::class, $method))->invoke($ext, ...$with);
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
    $told = mediaCall(mediaExt(plays([['server_name' => 'north', 'server_type' => 'jellyfin'], ['server_name' => 'Basement', 'server_type' => 'jellyfin']])), 'unmatchedServerNames');
    ok(count($told) === 1 && str_contains($told[0], '"south"') && str_contains($told[0], 'basement'), 'the admin is told which server has another name in Tracearr');
    \TestWizarr::$additionalServers = [$record(1, 'Silo A', 'http://a.test', 'silo')];
    same(null, mediaExt(plays([]))->siloNames('http://a.test/'), 'one Silo: every Silo account is on it');
    \TestWizarr::$additionalServers[] = $record(2, 'Silo B', 'http://b.test', 'silo');
    same([['silo a'], []], [mediaExt(plays([]))->siloNames('http://a.test/'), mediaExt(plays([]))->siloNames('http://c.test')], 'two: only the one asked, and none when it is not known');
    \TestWizarr::$additionalServers = [];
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
