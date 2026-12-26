<?php

/* ---------- Connections: several of a service, side by side ---------- */

use App\Exceptions\DisplayException;
use App\Models\Property;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\PlaySource;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\TautulliClient;

/** What is in the database for a key, as text: a secret must never be readable in it. */
$kept = fn (string $key): string => (string) (array_column(array_filter(Property::$rows, fn ($r) => ($r['key'] ?? '') === $key), 'value')[0] ?? '');
$arr = fn (string $name) => ['sonarr' => ['sonarr_url' => $STUB . '/sonarr', 'sonarr_api_key' => 'arr-key'], 'sonarr4k' => ['sonarr_url' => $STUB . '/sonarr4k', 'sonarr_api_key' => 'arr-key'],
    'radarr' => ['radarr_url' => $STUB . '/radarr', 'radarr_api_key' => 'arr-key', 'radarr_request_root' => '/movies', 'radarr_request_profile' => '4'],
    'radarr4k' => ['radarr_url' => $STUB . '/radarr4k', 'radarr_api_key' => 'arr-key', 'radarr_request_root' => '/movies4k', 'radarr_request_profile' => '7']][$name];

test('Connections: a shop from before has its own as the first of each, without a migration', function () {
    Paywarr::saveGlobalSettings(['sonarr_url' => 'http://sonarr:8989', 'sonarr_api_key' => 'old', 'seerr2_url' => 'http://seerr-emby:5055', 'seerr2_api_key' => 'two'], Paywarr::secretKeys());
    same(['seerr:2', 'sonarr:1'], array_keys(Connections::all()), 'what was set up, and nothing else');
    same(['Seerr 2', 'Sonarr'], array_column(Connections::all(), 'name'), 'names nobody gave');
    same([true, true], array_column(Connections::all(), 'ready'), 'finished');
    same('http://sonarr:8989', ext()->config('sonarr_url'), 'read as always');
});
test('Connections: a second one has its own settings, and keys are never readable in the database', function () use ($STUB, $kept, $arr) {
    $first = Connections::save('sonarr', null, ['name' => 'Sonarr 1080p', 'values' => ['sonarr_url' => 'http://one', 'sonarr_api_key' => 'first-key']]);
    $second = Connections::save('sonarr', null, ['name' => 'Sonarr 4K', 'values' => $arr('sonarr4k')]);
    same(['sonarr:1', 'sonarr:2'], [$first, $second], 'numbered');
    same(['http://one', $arr('sonarr4k')['sonarr_url']], [ext()->config('sonarr_url'), ext()->config('sonarr2_url')], 'both are read by their own name');
    same('arr-key', Connections::find('sonarr:2')['values']['sonarr_api_key'], 'the key works');
    // The test kit has no Crypt: what matters is that each went through it.
    same([true, true], [str_contains($kept('settings'), '"sonarr_api_key":"enc:'), str_contains($kept('connections'), '"sonarr_api_key":"enc:')], 'and is encrypted, both places');
    Connections::save('sonarr', 'sonarr:2', ['values' => ['sonarr_url' => $two = $STUB . '/two', 'sonarr_api_key' => '']]);
    same([$two, 'arr-key', 'Sonarr 4K'], [...array_values(Connections::find('sonarr:2')['values']), Connections::find('sonarr:2')['name']], 'an empty key keeps the saved one, a name left out stays');
    tellsCustomer(fn () => Connections::save('sonarr', 'sonarr:2', ['values' => ['sonarr_url' => 'file:///etc/passwd', 'sonarr_api_key' => 'k']]), 'http://', 'only web addresses');
    tellsCustomer(fn () => Connections::save('nothing', null, []), 'not known', 'an unknown type');
    tellsCustomer(fn () => Connections::save('radarr', null, ['name' => 'sonarr 4k ']), 'has this name', 'two that cannot be told apart');
});
test('Connections: a saved key goes only to the address it was saved for', function () use ($arr) {
    Connections::save('sonarr', null, ['name' => 'Sonarr', 'values' => ['sonarr_url' => 'http://sonarr:8989', 'sonarr_api_key' => 'key']]);
    $saved = Connections::find('sonarr:1')['values'];
    foreach (['http://elsewhere:8989', 'http://sonarr:9000', 'https://sonarr:8989', 'http://sonarr:8989@elsewhere', 'elsewhere'] as $address) {
        same(null, Connections::filled('sonarr', $saved, ['sonarr_url' => $address])['sonarr_api_key'] ?? null, "$address: a test does not send it");
    }
    foreach (['http://sonarr:8989/tv', 'HTTP://Sonarr:8989/', '', null] as $address) {
        same('key', Connections::filled('sonarr', $saved, ['sonarr_url' => $address, 'sonarr_api_key' => ''])['sonarr_api_key'], 'the same machine');
    }
    foreach ([['sonarr_url' => 'http://elsewhere'], ['sonarr_url' => 'http://elsewhere', 'sonarr_api_key' => '']] as $values) {
        tellsCustomer(fn () => Connections::save('sonarr', 'sonarr:1', ['values' => $values]), 'address is new', 'nor is it saved with it');
    }
    // Taking the address away first is no way around it.
    Connections::save('sonarr', 'sonarr:1', ['values' => ['sonarr_url' => '']]);
    tellsCustomer(fn () => Connections::save('sonarr', 'sonarr:1', ['values' => ['sonarr_url' => 'http://elsewhere']]), 'address is new', 'nor in two steps');
    Connections::save('sonarr', 'sonarr:1', ['values' => ['sonarr_url' => 'http://elsewhere', 'sonarr_api_key' => 'other']]);
    same(['http://elsewhere', 'other'], array_values(Connections::find('sonarr:1')['values']), 'with a key of its own it is');
});
test('Connections: turned off, it is not used anywhere, and nothing of it is lost', function () use ($arr) {
    Paywarr::saveGlobalSettings($arr('radarr') + ['news_day' => '1'], Paywarr::secretKeys());
    Connections::save('radarr', 'radarr:1', ['on' => false]);
    same(null, ext()->config('radarr_url'), 'nobody sees it');
    same(false, ext()->comingSoonConfigured(), 'nothing is coming soon');
    Paywarr::updateGlobalSettings(['news_day' => '2']);
    same('/movies', Connections::find('radarr:1')['values']['radarr_request_root'], 'saving other settings keeps it');
    Connections::save('radarr', 'radarr:1', ['on' => true]);
    same([$arr('radarr')['radarr_url'], 'arr-key', '2'], [ext()->config('radarr_url'), ext()->config('radarr_api_key'), ext()->config('news_day')], 'on again, as it was');
});
test('Connections: a copy is off and carries the key; one of a kind cannot be copied', function () use ($arr) {
    Connections::save('radarr', null, ['name' => 'Radarr 1080p', 'values' => $arr('radarr')]);
    $copy = Connections::find(Connections::copy('radarr:1', 'Radarr 4K'));
    same(['radarr:2', 'Radarr 4K', false, 'arr-key'], [$copy['id'], $copy['name'], $copy['on'], $copy['values']['radarr_api_key']], 'the copy');
    Connections::save('heartbeat', null, ['values' => ['heartbeat_url' => 'https://up.example.com']]);
    tellsCustomer(fn () => Connections::copy('heartbeat:1', 'Another'), 'only one', 'one of a kind');
});
test('Connections: the default is used first, and the next one when it is turned off', function () use ($arr) {
    Connections::save('sonarr', null, ['values' => $arr('sonarr')]);
    Connections::save('sonarr', null, ['values' => $arr('sonarr4k')]);
    same(['sonarr:1', 'sonarr:2'], array_keys(Connections::working('sonarr')), 'the first one until something else is chosen');
    Connections::makeDefault('sonarr:2');
    same(['sonarr:2', 'sonarr:1'], array_keys(Connections::working('sonarr')), 'chosen');
    ok(Connections::isDefault(Connections::find('sonarr:2')) && !Connections::isDefault(Connections::find('sonarr:1')), 'and shown');
    $server = fn (array $settings = []) => (new ReflectionMethod(Paywarr::class, 'directArr'))->invoke(ext(['backend' => 'own', 'media_type' => 'jellyfin']), 'episode', $settings)['server'] ?? null;
    same(hash('sha256', $arr('sonarr4k')['sonarr_url']), $server(), 'requests follow the default');
    same(hash('sha256', $arr('sonarr')['sonarr_url']), $server(['requests_sonarr' => '1']), 'unless the product chose');
    Connections::save('sonarr', 'sonarr:1', ['on' => false]);
    same(null, $server(['requests_sonarr' => '1']), 'a chosen one that is off gets nothing: a 4K title never lands in the other library');
    Connections::save('sonarr', 'sonarr:2', ['on' => false]);
    same(null, $server(), 'none left');
});
test('Connections: Radarr for 1080p and Radarr for 4K keep their own folder and quality', function () use ($arr) {
    Connections::save('radarr', null, ['name' => 'Radarr 1080p', 'values' => $arr('radarr')]);
    Connections::save('radarr', null, ['name' => 'Radarr 4K', 'values' => $arr('radarr4k')]);
    $to = fn (string $n) => (new ReflectionMethod(Paywarr::class, 'directArr'))->invoke(ext(['backend' => 'own', 'media_type' => 'jellyfin']), 'movie', ['requests_radarr' => $n]);
    same([['/movies', 4], ['/movies4k', 7]], [[$to('1')['root'], $to('1')['profile']], [$to('2')['root'], $to('2')['profile']]], 'each its own');
    same(['radarr' => 'Radarr 1080p', 'radarr:2' => 'Radarr 4K'], ext()->arrConnectionNames(), 'both in Media operations, by name');
    $fields = array_column(ext(['backend' => 'own', 'media_type' => 'jellyfin'])->getProductConfig(), null, 'name');
    same(['Radarr 1080p', 'Radarr 4K'], array_column($fields['requests_radarr']['options'], 'label'), 'a product can choose');
    ok(!isset($fields['requests_sonarr']), 'and is not asked when there is nothing to choose');
});
test('Connections: Coming soon reads every Sonarr and Radarr, and shows a title once', function () use ($arr) {
    $air = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
    stub('/_test/arr', ['calendar' => ['sonarr' => [['airDateUtc' => $air, 'seasonNumber' => 1, 'episodeNumber' => 1, 'series' => ['title' => 'Both']]],
        'sonarr4k' => [['airDateUtc' => $air, 'seasonNumber' => 1, 'episodeNumber' => 1, 'series' => ['title' => 'Both']], ['airDateUtc' => $air, 'seasonNumber' => 2, 'episodeNumber' => 3, 'series' => ['title' => 'Only 4K']]]]]);
    Connections::save('sonarr', null, ['values' => $arr('sonarr')]);
    Connections::save('sonarr', null, ['values' => $arr('sonarr4k')]);
    same(['Both', 'Only 4K'], array_column(ext()->comingSoon(30), 'title'), 'one list');
});
test('Connections: a fourth Seerr is one more, and the default is asked first', function () use ($STUB) {
    foreach (['seerr' => 'seerr-key', 'seerr2' => 'seerr2-key', 'seerr3' => 'seerr3-key'] as $name => $key) {
        Connections::save('seerr', null, ['values' => ['seerr_url' => $STUB . '/' . $name, 'seerr_api_key' => $key]]);
    }
    $id = Connections::save('seerr', null, ['name' => 'Seerr for guests', 'values' => ['seerr_url' => $STUB . '/seerr', 'seerr_api_key' => 'seerr-key']]);
    $working = fn () => (new ReflectionMethod(Paywarr::class, 'seerrInstances'))->invoke(ext());
    same(['seerr:4', ['1', '2', '3', '4']], [$id, $working()], 'the fourth');
    Connections::makeDefault('seerr:4');
    same(['4', '1', '2', '3'], $working(), 'asked first');
    $options = array_column(array_column(ext()->allConfigFields(), null, 'name')['requests_seerr_instance']['options'], 'label', 'value');
    same('Seerr for guests', $options['4'], 'a media server can choose it by name');
});
test('Connections: a Tautulli per Plex server is read as one, and answers go back to the right one', function () {
    $source = fn (string $name, array $streams) => new class($name, $streams) implements PlaySource
    {
        use NoPeople;

        public array $stopped = [];

        public function __construct(private string $server, private array $streams) {}

        public function name(): string { return 'Tautulli'; }

        public function servers(): array { return [['server_id' => 'tautulli', 'server_name' => $this->server]]; }

        public function streams(): array { return $this->streams; }

        public function terminate(string $sessionId, string $reason): void { $this->stopped[] = $sessionId; }

        public function history(int $since, int $max = 3000): array { return [['started_at' => $this->server === 'Living room' ? '2026-01-02' : '2026-01-03', 'media_title' => $this->server]]; }

        public function violations(int $since, int $max = 500): array { return []; }

        public function recentlyAdded(int $since, int $max = 300): array { return []; }

        public function recentlyAddedEpisodes(int $since, int $max = 1000): array { return []; }

        public function libraries(): array { return []; }

        public function poster(string $path): ?array { return ['body' => $this->server . $path, 'type' => 'image/png']; }

        public static function isPosterPath(string $path): bool { return true; }
    };
    $both = new PlaySources([1 => $one = $source('Living room', [['id' => 'a']]), 2 => $two = $source('Cabin', [['id' => 'a', 'poster_url' => 'tautulli:7']])]);
    same(['a', '2~a'], array_column($both->streams(), 'id'), 'the same number on two servers is two streams');
    $both->terminate('2~a', 'x');
    same([[], ['a']], [$one->stopped, $two->stopped], 'the right one is stopped');
    same(['Cabin', 'Living room'], array_column($both->history(0), 'media_title'), 'newest first across both');
    same('Cabintautulli:7', $both->poster('2~tautulli:7')['body'], 'its own poster');
    ok(PlaySources::isPosterPath('2~tautulli:7') && !PlaySources::isPosterPath('2~http://elsewhere'), 'only posters');
});
test('Connections: the first source of watch data is the one that is read', function () use ($STUB) {
    Connections::save('tautulli', null, ['values' => ['tautulli_url' => $STUB . '/tautulli', 'tautulli_api_key' => 'tau_test']]);
    same(['tautulli', true], [Connections::watchKind(), ext()->playClient() instanceof TautulliClient], 'nothing more to set');
    Connections::save('tautulli', null, ['values' => ['tautulli_url' => $STUB . '/tautulli', 'tautulli_api_key' => 'tau_test']]);
    ok(ext()->playClient() instanceof PlaySources, 'two are read together');
    Connections::save('tracearr', null, ['values' => ['tracearr_url' => $STUB, 'tracearr_api_key' => 'trr_pub_x']]);
    same('tautulli', Connections::watchKind(), 'another kind does not take over by itself');
    Connections::makeDefault('tracearr:1');
    same(['tracearr', false], [Connections::watchKind(), Connections::isDefault(Connections::find('tautulli:1'))], 'until it is chosen');
});
test('Connections: a test says what answers, finds what can be chosen, and saves nothing', function () use ($STUB, $arr, $kept) {
    stub('/_test/arr', ['configuration' => ['radarr' => ['qualityprofile' => ['4' => ['id' => 4, 'name' => 'HD-1080p']]]]]);
    $answer = Connections::test('radarr', array_slice($arr('radarr'), 0, 2));
    same([true, ['/movies' => '/movies'], [4 => 'HD-1080p']], [$answer['ok'], $answer['options']['radarr_request_root'], $answer['options']['radarr_request_profile']], 'folders and profiles');
    $wrong = Connections::test('sonarr', ['sonarr_url' => $STUB . '/radarr', 'sonarr_api_key' => 'arr-key']);
    same([false, 'This is Radarr, not Sonarr. Check the address.'], [$wrong['ok'], $wrong['text']], 'the two are not mixed up');
    same(false, Connections::test('sonarr', ['sonarr_url' => $STUB . '/sonarr', 'sonarr_api_key' => 'wrong'])['ok'], 'a wrong key');
    same('Fill in the address and the key first.', Connections::test('seerr', ['seerr_url' => 'http://x'])['text'], 'not finished');
    same(['', ''], [$kept('connections'), $kept('connection-health')], 'nothing saved');
    same('jellyfin', Connections::test('seerr', ['seerr_url' => $STUB . '/seerr', 'seerr_api_key' => 'seerr-key'])['serves'], 'which media server a Seerr is for');
});
test('Connections: every hour the ones that are on are asked, and the answer is kept', function () use ($arr) {
    Connections::save('sonarr', null, ['values' => $arr('sonarr')]);
    Connections::save('sonarr', null, ['on' => false, 'values' => $arr('sonarr4k')]);
    Connections::save('radarr', null, ['values' => ['radarr_url' => 'http://127.0.0.1:1', 'radarr_api_key' => 'x']]);
    Connections::checkAll();
    $health = Connections::health();
    ksort($health);
    same(['radarr:1' => false, 'sonarr:1' => true], array_map(fn ($h) => $h['ok'], $health), 'on: asked, off: not');
});
test('Connections: another extension adds a type, with its own fields, and never replaces Paywarr\'s', function () use ($kept) {
    Event::$listeners[] = [Connections::EVENT, fn () => [
        'sonarr' => ['name' => 'Not Sonarr', 'fields' => [['name' => 'x', 'type' => 'text']]],
        'printer' => ['name' => 'Printer', 'several' => true, 'needs' => ['printer_url'], 'fields' => [['name' => 'printer_url', 'type' => 'text'], ['name' => 'printer_pin', 'type' => 'password', 'encrypted' => true]]],
        'Bad Name' => ['name' => 'No', 'fields' => [['name' => 'x']]],
    ]];
    try {
        same(['Sonarr', 'Printer', false], [Connections::types()['sonarr']['name'], Connections::types()['printer']['name'], isset(Connections::types()['Bad Name'])], 'the types');
        Connections::save('printer', null, ['values' => ['printer_url' => 'http://p', 'printer_pin' => '1234']]);
        same(['printer_url' => 'http://p', 'printer_pin' => '1234'], Connections::find('printer:1')['values'], 'kept');
        ok(str_contains($kept('connections'), '"printer_pin":"enc:'), 'its secret encrypted too');
        same(null, Paywarr::setting('printer_url'), 'and not among Paywarr\'s settings');
    } finally {
        array_pop(Event::$listeners);
    }
});

test('connections: no request with a key, a token or a customer\'s data follows a redirect to another address', function () {
    $loose = [];
    $seen = 0;
    foreach (['Servers/Paywarr', 'Others/PaywarrStats'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../extensions/' . $dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            // Updates.php only reads public release information, without a key, and GitHub moves files by redirect.
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'Updates.php') {
                continue;
            }
            preg_match_all('/Http::(?!class)[a-zA-Z]+\([^;]*;/', php_strip_whitespace($file->getPathname()), $calls);
            foreach ($calls[0] as $call) {
                $seen++;
                if (!str_contains($call, 'withoutRedirecting()') && !str_contains($call, "'allow_redirects' => false")) {
                    $loose[] = $file->getFilename() . ': ' . mb_substr($call, 0, 120);
                }
            }
        }
    }
    ok($seen > 15, 'the requests are found: ' . $seen);
    same([], $loose, 'every request says so');
});

test('Connections: Tautulli gets its key in a header, an older one in the address, and then staff are told', function () use ($STUB) {
    $values = ['tautulli_url' => $STUB . '/tautulli', 'tautulli_api_key' => 'tau_test'];
    stub('/_test/tautulli', ['old' => false, 'key_in' => []]);
    $answer = Connections::test('tautulli', $values);
    same([true, ['header']], [$answer['ok'], array_values(array_unique(stub('/_test/tautulli', [])['key_in']))], '2.18 and newer: ' . $answer['text']);
    ok(!str_contains($answer['text'], 'address'), 'nothing to say');

    $wrong = Connections::test('tautulli', ['tautulli_api_key' => 'not-it'] + $values);
    same([false, false], [$wrong['ok'], in_array('address', stub('/_test/tautulli', [])['key_in'], true)], 'a refused key is not sent again in the address');

    stub('/_test/tautulli', ['old' => true, 'key_in' => []]);
    $answer = Connections::test('tautulli', $values);
    same([true, ['address']], [$answer['ok'], array_values(array_unique(stub('/_test/tautulli', [])['key_in']))], 'before 2.18: as it needs it');
    ok(str_contains($answer['text'], 'update it to 2.18'), 'and what to do about it');
    stub('/_test/tautulli', ['old' => false]);
    Cache::$store = [];
});
test('Connections: no answer, log line or kept value holds a key, for every service', function () use ($STUB) {
    $key = 'SECRET-abc123-key';
    $tried = 0;
    foreach (Connections::types() as $type => $about) {
        if ($about['test'] === null) {
            continue;
        }
        // A service that is not there, one that refuses, and one that answers something else.
        foreach (['http://127.0.0.1:1', $STUB . '/' . $type, $STUB . '/no-such-page'] as $url) {
            \Illuminate\Support\Facades\Log::$warnings = \Illuminate\Support\Facades\Log::$infos = [];
            Cache::$store = [];
            $values = [];
            foreach ($about['keys'] as $name) {
                $values[$name] = str_ends_with($name, '_url') ? $url : $key;
            }
            $answer = Connections::test($type, $values);
            $seen = serialize([$answer, Cache::$store, \Illuminate\Support\Facades\Log::$warnings, \Illuminate\Support\Facades\Log::$infos]);
            ok(!str_contains($seen, $key) && !str_contains($seen, rawurlencode($key)), "$type at $url: " . $answer['text']);
            $tried++;
        }
    }
    ok($tried >= 30, 'every service that can be tried: ' . $tried);
});
