<?php

/* ---------- Answers everyone shares, and what is known of a connection ---------- */

use App\Models\Property;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;

/** As if the answer was given $seconds earlier. */
$aged = function (string $key, int $seconds): void {
    Cache::$store['illuminate:cache:flexible:created:' . $key] -= $seconds;
};

test('Shared: an old answer is shown at once and renewed after the page', function () use ($aged) {
    $asked = 0;
    $read = function () use (&$asked) {
        return Shared::get('t', 300, function () use (&$asked) {
            return ['answer ' . ++$asked];
        });
    };
    same([['answer 1'], ['answer 1'], 1], [$read(), $read(), $asked], 'asked once');
    same('ready', Shared::state('t', 300)['state'], 'fresh');
    $aged('t', 400);
    same([['answer 1'], 1], [$read(), $asked], 'the page does not wait');
    Cache::$later['t']();
    same([['answer 2'], 2], [$read(), $asked], 'the next one has the new answer');
});
test('Shared: a service that does not answer leaves the last good answer, with its time', function () use ($aged) {
    $asked = 0;
    $down = function () use (&$asked) {
        $asked++;
        throw new RuntimeException('Could not reach it.');
    };
    Shared::get('t', 300, fn () => ['good']);
    $aged('t', 4000);
    same(['good'], Shared::get('t', 300, $down), 'shown');
    $thrown = null;
    try {
        Cache::$later['t']();
    } catch (Throwable $e) {
        $thrown = $e;
    }
    ok($thrown instanceof ShouldntReport, 'not reported as an error of the shop');
    same([['good'], 1], [Shared::get('t', 300, $down), $asked], 'and is left alone for now');
    $state = Shared::state('t', 300);
    same(['old', true], [$state['state'], abs($state['at'] - (time() - 4000)) < 3], 'old, from then');
});
test('Shared: nothing kept and no answer is asked once, not by every page, and is not "empty"', function () {
    $asked = 0;
    for ($i = 0; $i < 3; $i++) {
        try {
            Shared::get('t', 300, function () use (&$asked) {
                $asked++;
                throw new RuntimeException('Could not reach it.');
            });
            ok(false, 'must not pass for an answer');
        } catch (WizarrException $e) {
            same('Could not reach it.', $e->getMessage(), 'says why');
        }
    }
    same([1, 'away', null], [$asked, Shared::state('t', 300)['state'], Shared::state('other', 300)['state']], 'once');
    Shared::forget('t');
    same(['back'], Shared::get('t', 300, fn () => ['back']), 'asked again when the settings change');
});
test('Shared: an answer kept by an older Paywarr is no obstacle, and it can read ours', function () {
    Cache::put(Shared::PLAYS, [['media_title' => 'From before']], 300);
    same([['media_title' => 'New']], Shared::get(Shared::PLAYS, 300, fn () => [['media_title' => 'New']]), 'asked again');
    same([['media_title' => 'New']], Cache::remember(Shared::PLAYS, 300, fn () => []), 'the same key and the same form');
});
test('Shared: another address or another source forgets what the old one said', function () {
    Paywarr::saveGlobalSettings(['tracearr_url' => 'http://one', 'news_day' => '1']);
    Shared::get(Shared::PLAYS, 300, fn () => ['of one']);
    Paywarr::updateGlobalSettings(['news_day' => '2']);
    same(['of one'], Cache::get(Shared::PLAYS), 'another setting changes nothing');
    Paywarr::updateGlobalSettings(['tracearr_url' => 'http://two']);
    same(null, Cache::get(Shared::PLAYS), 'gone');
});
test('Shared: one Sonarr that is down takes nothing from the other, and the part says it is not complete', function () use ($STUB) {
    $air = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
    stub('/_test/arr', ['calendar' => ['sonarr' => [['airDateUtc' => $air, 'seasonNumber' => 1, 'episodeNumber' => 1, 'series' => ['title' => 'Here']]]]]);
    Connections::save('sonarr', null, ['values' => ['sonarr_url' => $STUB . '/sonarr', 'sonarr_api_key' => 'arr-key']]);
    Connections::save('sonarr', null, ['values' => ['sonarr_url' => 'http://127.0.0.1:1', 'sonarr_api_key' => 'x']]);
    $states = fn () => (new ReflectionMethod(Paywarr::class, 'mediaStates'))->invoke(ext());
    same(['Here'], array_column(ext()->comingSoon(30), 'title'), 'the one that answers');
    same(['away', 'none', 'none'], [$states()['coming']['state'], $states()['plays']['state'], $states()['playing']['state']], 'not complete; no source of watch data');
});
test('Shared: a customer never sees another\'s plays, also not from an old answer', function () use ($aged) {
    $service = viewer(1, 'Home');
    $ext = mediaExt(plays([['server_id' => 'h', 'server_name' => 'Home', 'server_type' => 'jellyfin'], ['server_id' => 'c', 'server_name' => 'Cabin', 'server_type' => 'jellyfin']], [['user' => ['username' => 'anna'], 'server_id' => 'h', 'server_name' => 'Home', 'server_type' => 'jellyfin', 'media_title' => 'Mine', 'started_at' => gmdate('c')],
        ['user' => ['username' => 'anna'], 'server_id' => 'c', 'server_name' => 'Cabin', 'server_type' => 'jellyfin', 'media_title' => 'Not mine', 'started_at' => gmdate('c')]]));
    $mine = function () use ($ext, $service) {
        $accounts = (new ReflectionMethod(Paywarr::class, 'deviceAccounts'))->invoke($ext, [$service]);
        $plays = (new ReflectionMethod(Paywarr::class, 'recentPlays'))->invoke($ext);

        return array_values(array_column(array_filter($plays, fn ($p) => (new ReflectionMethod(Paywarr::class, 'ownsDeviceRow'))->invoke(null, $accounts, $p, $p['user']['username'])), 'media_title'));
    };
    same(['Mine'], $mine(), 'the same name on two servers');
    $aged(Shared::PLAYS, 5000);
    same(['Mine'], $mine(), 'the same from the kept answer');
});

test('Connections: each has an ID of its own that is never used again, unlike its number', function () use ($STUB) {
    $make = fn () => Connections::save('tautulli', null, ['values' => ['tautulli_url' => $STUB . '/tautulli', 'tautulli_api_key' => 'tau_test']]);
    [$one, $two] = [$make(), $make()];
    $uid = Connections::about($two)['uid'];
    ok(preg_match('/^[0-9a-f]{16}$/', $uid) && $uid !== Connections::about($one)['uid'], 'two of a kind');
    Connections::save('tautulli', $two, ['name' => 'Renamed', 'on' => false]);
    Connections::makeDefault($one);
    same($uid, Connections::about($two)['uid'], 'a new name changes nothing');
    Connections::remove($two);
    same([null, 'tautulli:2'], [Connections::about($two)['uid'], $make()], 'the number comes back');
    ok(Connections::about('tautulli:2')['uid'] !== $uid, 'the ID does not');
});
test('Connections: a shop from before gets IDs at the hourly check, and its settings stay as they are', function () use ($STUB) {
    Paywarr::saveGlobalSettings(['sonarr_url' => $STUB . '/sonarr', 'sonarr_api_key' => 'arr-key', 'heartbeat_url' => 'http://up'], Paywarr::secretKeys());
    $before = [Connections::all(), Paywarr::storeGet('settings'), Paywarr::storeGet('connections')];
    same(null, Connections::about('sonarr:1')['uid'], 'none yet');
    Connections::checkAll();
    $uid = Connections::about('sonarr:1')['uid'];
    ok($uid !== null && Connections::about('heartbeat:1')['uid'] !== null, 'also without a test');
    same($before, [Connections::all(), Paywarr::storeGet('settings'), Paywarr::storeGet('connections')], 'numbers, names, addresses and keys');
    Connections::checkAll();
    same($uid, Connections::about('sonarr:1')['uid'], 'and keeps it');
});
test('Connections: version and abilities come from the test, stay when it is down, and go with the address', function () use ($STUB) {
    $id = Connections::save('tautulli', null, ['values' => ['tautulli_url' => $STUB . '/tautulli', 'tautulli_api_key' => 'tau_test']]);
    same(null, Connections::can($id, 'history'), 'not known before it is asked');
    Connections::check($id);
    same([true, true, true, false, null], array_map(fn ($a) => Connections::can($id, $a), ['history', 'streams', 'libraries', 'rules', 'flying']), 'what answered; Tautulli has no rules; nobody asked about flying');
    Connections::remember($id, ['ok' => false, 'text' => 'Could not reach Tautulli.', 'with' => []]);
    same(true, Connections::can($id, 'history'), 'down is not "cannot"');
    Connections::save('tautulli', $id, ['values' => ['tautulli_url' => 'http://192.168.1.20:8181', 'tautulli_api_key' => 'new']]);
    same(null, Connections::can($id, 'history'), 'another machine: not known');
    $sonarr = Connections::save('sonarr', null, ['values' => ['sonarr_url' => $STUB . '/sonarr', 'sonarr_api_key' => 'arr-key']]);
    $answer = Connections::check($sonarr);
    same($answer['with']['version'] ?: null, Connections::about($sonarr)['version'], 'its version');
});
test('Connections: a refusal is "cannot", an outage is "not known"', function () {
    $allowed = fn (Closure $ask) => (new ReflectionMethod(Connections::class, 'allowed'))->invoke(null, $ask);
    same([true, false, false, null, null], [$allowed(fn () => []), $allowed(fn () => throw new WizarrException('x', 403)), $allowed(fn () => throw new WizarrException('x', 404)),
        $allowed(fn () => throw new WizarrException('x', 500)), $allowed(fn () => throw new RuntimeException('x'))], 'told apart');
});
test('Connections: addresses on the own network are fine, and nothing but web addresses', function () {
    foreach (['http://192.168.1.5:8989', 'http://10.0.0.2:8989/sonarr', 'http://172.17.0.1:8989', 'http://sonarr:8989', 'http://nas.local:8989', 'http://[fd00::5]:8989'] as $address) {
        same($address, Connections::find(Connections::save('sonarr', null, ['name' => $address, 'values' => ['sonarr_url' => $address, 'sonarr_api_key' => 'k']]))['values']['sonarr_url'], $address);
    }
    foreach (['file:///etc/passwd', 'gopher://sonarr:8989', 'ftp://sonarr', 'sonarr:8989'] as $address) {
        tellsCustomer(fn () => Connections::save('sonarr', null, ['name' => $address, 'values' => ['sonarr_url' => $address, 'sonarr_api_key' => 'k']]), 'http://', $address);
    }
});
test('Connections: an extension\'s test can say version and abilities, and one from before need not', function () {
    \Illuminate\Support\Facades\Event::$listeners[] = [Connections::EVENT, fn () => ['printer' => ['name' => 'Printer', 'several' => true, 'needs' => ['printer_url'], 'fields' => [['name' => 'printer_url', 'type' => 'text']],
        'test' => fn (array $v) => ['text' => 'It answers.'] + (str_ends_with($v['printer_url'], 'new') ? ['version' => '2.1', 'can' => ['colour' => false, 'guess' => 'maybe']] : [])]]];
    try {
        [$old, $new] = [Connections::save('printer', null, ['name' => 'A', 'values' => ['printer_url' => 'http://old']]), Connections::save('printer', null, ['name' => 'B', 'values' => ['printer_url' => 'http://new']])];
        same([true, true], [Connections::check($old)['ok'], Connections::check($new)['ok']], 'both work');
        same([null, null, '2.1', false, null], [Connections::about($old)['version'], Connections::can($old, 'colour'), Connections::about($new)['version'], Connections::can($new, 'colour'), Connections::can($new, 'guess')], 'only yes and no count');
    } finally {
        array_pop(\Illuminate\Support\Facades\Event::$listeners);
    }
});
