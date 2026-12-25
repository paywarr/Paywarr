<?php

/* ---------- MediaServers: a media server set up in one go, by what it can do ---------- */

use Paymenter\Extensions\Servers\Paywarr\MediaServers;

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
