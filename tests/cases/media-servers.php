<?php

/* ---------- MediaServers: a media server set up in one go, by what it can do ---------- */

use Paymenter\Extensions\Servers\Paywarr\MediaServers;
use Paymenter\Extensions\Servers\Paywarr\ProductKinds;

$server = fn (string $type, string $key = 'jf-key') => ['connection_type' => $type, 'host' => $STUB . '/' . $type, 'public_url' => 'https://watch.example.com', 'api_key' => $key];

test('Media servers: a test finds the libraries and what products can start with, and keeps no key or address', function () use ($server) {
    $rows = count(App\Models\Property::$rows);
    foreach (['jellyfin' => 'Jellyfin', 'emby' => 'Emby'] as $type => $name) {
        $found = MediaServers::look($server($type));
        same([true, ':name answers, with :count libraries.', $name, ['Movies', 'Shows']], [$found['ok'], $found['text'], $found['with']['name'], array_values($found['libraries'])], $type);
        same([1], $found['servers'], "$type: the one behind it");
        ok(isset($found['offers']['library_ids'], $found['offers']['max_streams'], $found['offers']['link_lifetime']), "$type: what a product can say");
        same([], array_diff(array_keys($found['offers']), MediaServers::SHARED), "$type: never what makes one product special, such as a trial or a gift card");
        ok(!isset($found['offers']['silo_access_group_id']), "$type: nothing of Silo's");
    }
    $kept = array_slice(App\Models\Property::$rows, $rows);
    same([], array_filter(array_column($kept, 'key'), fn ($key) => !str_starts_with($key, 'own:')), 'only the numbers Paywarr gives the libraries are kept');
    ok(!str_contains((string) json_encode($kept), 'jf-key') && !str_contains((string) json_encode($kept), '127.0.0.1'), 'never the key or the address');
});
test('Media servers: a test that fails says what to do', function () use ($server) {
    same([false, ':name refuses the key. Check that all of it was copied.', 'Jellyfin'], [($wrong = MediaServers::look($server('jellyfin', 'wrong')))['ok'], $wrong['text'], $wrong['with']['name']], 'a wrong key');
    $away = MediaServers::look(['host' => 'http://127.0.0.1:9'] + $server('emby'));
    same([false, ':name cannot be reached. Check the address, and that it is running.', []], [$away['ok'], $away['text'], $away['libraries']], 'nobody there');
    foreach ([['host' => ''], ['api_key' => ''], ['connection_type' => 'kodi']] as $missing) {
        same([false, 'Fill in the address and the key first.'], [($found = MediaServers::look($missing + $server('jellyfin')))['ok'], $found['text']], json_encode($missing));
    }
});
test('Media servers: each type asks only for what it can do', function () use ($server) {
    foreach (array_keys(MediaServers::TYPES) as $type) {
        $fields = MediaServers::fields($server($type));
        same([], array_diff(['host', 'public_url', 'api_key'], array_keys($fields)), "$type: the connection");
        same($type !== 'silo', isset($fields['requests_seerr_instance']), "$type: Seerr, unless it takes requests itself");
    }
});

test('Product kinds: a product of any kind can become any other, and keeps what is not about that', function () {
    foreach (array_keys(ProductKinds::ALL) as $from) {
        foreach (array_keys(ProductKinds::ALL) as $to) {
            $settings = ProductKinds::make($to, ProductKinds::make($from, ['max_streams' => '3']));
            same([$to, '3'], [ProductKinds::of($settings), $settings['max_streams']], "$from to $to");
            same($to === 'access' ? 0 : 1, count(array_filter(array_intersect_key($settings, array_flip(array_filter(array_column(ProductKinds::ALL, 'mark')))))), "$to has its own mark and no other");
        }
    }
    same('30', ProductKinds::make('trial', ['trial_days' => '30'])['trial_days'], 'days chosen earlier stay');
    same('access', ProductKinds::of(['trial_days' => '0', 'free_access' => false, 'gift_months' => '']), 'an empty mark is none');
});

test('Media servers: a library that is gone can still be seen and taken away', function () {
    same(['1' => 'Movies', '7' => '7 (no longer on the server)'], Paymenter\Extensions\Others\PaywarrConsole\Explain::withGone(['1' => 'Movies'], [1, '7']), 'the one that is gone is added');
    same(['1' => 'Movies'], Paymenter\Extensions\Others\PaywarrConsole\Explain::withGone(['1' => 'Movies'], null), 'nothing chosen, nothing added');
});
