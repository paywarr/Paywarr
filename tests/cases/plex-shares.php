<?php

use Paymenter\Extensions\Servers\Paywarr\Admin\StatsConnections;

/** The shop's servers, as Paymenter keeps them. */
class PlexShop extends TestWizarr
{
    public static array $servers = [];

    protected function additionalServerRecords(): iterable
    {
        return self::$servers;
    }
}

/** @param list<array{0: int, 1: string, 2: string, 3: string}> $servers id, name, address, key */
function plexShop(array $servers, array $config = []): PlexShop
{
    PlexShop::$servers = array_map(fn ($one) => (object) ['id' => $one[0], 'name' => $one[1], 'settings' => ['connection_type' => 'plex', 'host' => $one[2], 'api_key' => $one[3]]], $servers);
    PlexShop::storePut('plex_machines', []);

    return new PlexShop($config);
}

$user = fn (int $id, string $email, string $status = 'active') => ['id' => $id, 'username' => $email, 'email' => $email, 'server' => 'Plex', 'type' => 'plex', 'owner' => ['status' => $status, 'customer' => 'C', 'product' => 'P', 'service' => $id]];
$share = fn (int $id, string $email) => ['id' => $id, 'machineIdentifier' => 'machine-1', 'invited' => ['username' => '', 'email' => $email], 'libraries' => []];

test('Plex shares: read with the media server\'s own connection, and only its own users count', function () use ($user, $share) {
    stub('/_test/set', ['plex' => ['shares' => [$share(1, 'paying@example.com'), $share(2, 'left@example.com'), $share(3, 'nobody@example.com')]]]);
    $ext = plexShop([[7, 'Living room', $GLOBALS['STUB'], 'plex-token']]);
    ok($ext->plexConfigured(), 'nothing else to fill in');
    $sync = $ext->plexSync([
        ['key' => 'a', 'paymenter' => [7 => 'Living room'], 'users' => [$user(1, 'paying@example.com'), $user(2, 'left@example.com', 'cancelled'), $user(3, 'waiting@example.com')]],
        ['key' => 'b', 'paymenter' => [9 => 'Elsewhere'], 'users' => [$user(1, 'nobody@example.com')]],
    ]);
    same([], $sync['failed'], 'nothing failed');
    same(['left@example.com' => 'not_paying', 'nobody@example.com' => 'no_subscription', 'waiting@example.com' => 'not_shared', 'paying@example.com' => 'paying'], array_column($sync['rows'], 'state', 'email'), 'each share against its own server');
    same(['Living room'], array_values(array_unique(array_column($sync['rows'], 'server'))), 'the server by its name in the shop');
    $ext->plexRemoveShare('2', 'left');
    ok(!in_array(2, array_column(state()['plex']['shares'], 'id'), true), 'a share can be taken away');
});

test('Plex shares: a token that is not the owner\'s is said, never shown as "nobody has a share"', function () use ($user) {
    stub('/_test/set', ['plex' => ['shares' => [], 'owned' => false]]);
    $inventory = [['key' => 'a', 'paymenter' => [7 => 'Living room'], 'users' => [$user(1, 'a@example.com')]]];
    $why = '';
    try {
        plexShop([[7, 'Living room', $GLOBALS['STUB'], 'plex-token']])->plexSync($inventory);
    } catch (RuntimeException $e) {
        $why = $e->getMessage();
    }
    ok(str_contains($why, 'not from the account that owns'), 'said: ' . $why);
    ok(!str_contains($why, 'plex-token'), 'without the token');
    stub('/_test/set', ['plex' => ['owned' => true]]);
    same(['not_shared'], array_column(plexShop([[7, 'Living room', $GLOBALS['STUB'], 'plex-token']])->plexSync($inventory)['rows'], 'state'), 'the owner with no shares: really none');
});

test('Plex shares: the audit\'s own token is the reserve, and one server down hides nothing of the other', function () use ($user, $share) {
    stub('/_test/set', ['plex' => ['shares' => [$share(1, 'a@example.com')]]]);
    $own = ['plex_url' => $GLOBALS['STUB'] . '/', 'plex_token' => 'plex-token'];
    $inventory = [['key' => 'a', 'paymenter' => [7 => 'One'], 'users' => [$user(1, 'a@example.com')]], ['key' => 'b', 'paymenter' => [8 => 'Two'], 'users' => [$user(1, 'b@example.com')]]];
    $sync = plexShop([[7, 'One', $GLOBALS['STUB'], 'wrong']], $own)->plexSync($inventory);
    same([['paying'], []], [array_column($sync['rows'], 'state'), $sync['failed']], 'read with the reserve, against the right server\'s users');
    $sync = plexShop([[7, 'One', $GLOBALS['STUB'], 'plex-token'], [8, 'Two', 'http://127.0.0.1:9', 'secret-two']])->plexSync($inventory);
    same([['a@example.com'], ['Two']], [array_column($sync['rows'], 'email'), array_keys($sync['failed'])], 'Two is missing, and its customers are not called "without a share"');
    ok(!str_contains(json_encode($sync), 'secret-two'), 'no key in the answer');
    same(1, count(plexShop([[7, 'One', $GLOBALS['STUB'], 'plex-token']], $own)->plexShares()['read']), 'the same server is not read twice');
});

test('Plex shares: a shop whose Plex is behind Wizarr keeps its address and token', function () use ($user, $share) {
    stub('/_test/set', ['plex' => ['shares' => [$share(1, 'a@example.com')]]]);
    $ext = plexShop([], ['plex_url' => $GLOBALS['STUB'], 'plex_token' => 'plex-token']);
    same(['paying'], array_column($ext->plexSync([['key' => 'w', 'paymenter' => [3 => 'Wizarr'], 'users' => [$user(1, 'a@example.com')]]])['rows'], 'state'), 'as before');
    ok(!plexShop([])->plexConfigured(), 'nothing at all: not connected');
});
