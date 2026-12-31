<?php

// Each service is entered in one place: Paywarr Stats' own addresses move to Connections and Servers, and can be put back.
use App\Models\Extension;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrStats\PaywarrStats;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\Admin\StatsConnections;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
DB::beginTransaction();
try {
    $stats = Extension::firstOrCreate(['extension' => 'PaywarrStats'], ['name' => 'Paywarr Stats', 'type' => 'other', 'enabled' => true]);
    $own = function (array $values) use ($stats): void {
        foreach ($values as $key => $value) {
            $stats->settings()->updateOrCreate(['key' => $key], ['type' => 'string', 'value' => $value, 'encrypted' => str_ends_with($key, '_key')]);
        }
    };
    $fields = fn () => array_values(array_intersect(array_column((new PaywarrStats([]))->getConfig(), 'name'), ['tracearr_url', 'tracearr_api_key', 'silo_url', 'silo_api_key', 'silo_live_server']));
    $empty = ['tracearr_url' => null, 'tracearr_api_key' => null, 'silo_url' => null, 'silo_api_key' => null, 'silo_live_server' => null];
    $silo = function (string $name, string $url, string $key): Server {
        $server = Server::forceCreate(['name' => $name, 'extension' => 'Paywarr', 'type' => 'server', 'enabled' => true]);
        foreach (['connection_type' => 'silo', 'host' => $url, 'api_key' => $key] as $setting => $value) {
            $server->settings()->create(['key' => $setting, 'type' => 'string', 'value' => $value, 'encrypted' => $setting === 'api_key']);
        }

        return $server;
    };
    foreach (Connections::all('tracearr') as $id => $one) {
        Connections::save('tracearr', $id, ['on' => false]);
    }
    Paywarr::updateGlobalSettings(['play_source' => 'tracearr']);
    Paywarr::storePut('stats_moved', null);

    // Nothing of its own: no fields, nothing to move, nothing to look at.
    $own($empty);
    $check($fields() === [] && StatsConnections::left() === [] && !StatsConnections::canUndo() && Standing::find('stats:own') === null, 'a new shop never sees the old fields');

    // Its own Tracearr: shown, said, and moved to a connection the shop did not have.
    $own(['tracearr_url' => 'http://tracearr.test:3000', 'tracearr_api_key' => 'trr_pub_secret']);
    Standing::forget();
    $check($fields() === ['tracearr_url', 'tracearr_api_key'], 'what is filled in can still be seen');
    $check(Standing::find('stats:own')['state'] === 'look' && !str_contains(json_encode(Standing::all()), 'trr_pub_secret'), 'said, without the key');
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Illuminate\Support\Facades\Auth::setUser(App\Models\User::where('email', 'smoke@example.com')->firstOrFail());
    $page = Livewire\Livewire::test(Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrChecks::class);
    preg_match_all('/mount\w*Action\([^"]*moveStats[^"]*/', html_entity_decode($page->html(), ENT_NOQUOTES), $moves);
    $check(str_contains(implode(' ', $moves[0]), 'stats:own'), 'the row itself can move it: ' . json_encode($moves[0]));
    // Half of one, as a key left behind: nothing to ask a person about, never used, and tidied away.
    foreach ([['tracearr_url' => null, 'tracearr_api_key' => 'left-behind'], ['tracearr_url' => 'http://old.test:1', 'tracearr_api_key' => null]] as $half) {
        $own($half);
        Standing::forget();
        $check(Standing::find('stats:own') === null, 'half an address is no task');
        StatsConnections::settle();
        $check(StatsConnections::left() === [], 'half an address is tidied away');
    }
    Paywarr::storePut('stats_moved', null);
    $own(['tracearr_url' => 'http://tracearr.test:3000', 'tracearr_api_key' => 'trr_pub_secret']);
    StatsConnections::settle();
    $check(isset(StatsConnections::left()['tracearr']), 'nothing moves by itself when it would change something');
    $check(!str_contains(implode(StatsConnections::plan()), 'trr_pub_secret') && str_contains(implode(StatsConnections::plan()), 'tracearr.test:3000'), 'the plan names the address, never the key');
    StatsConnections::move();
    $working = array_values(Connections::working('tracearr'));
    $check(count($working) === 1 && $working[0]['values']['tracearr_url'] === 'http://tracearr.test:3000' && $working[0]['values']['tracearr_api_key'] === 'trr_pub_secret', 'a connection with the same address and key');
    $check($fields() === [] && StatsConnections::left() === [], 'and the fields are gone');
    $check((new PaywarrStats([]))->config('tracearr_url') === 'http://tracearr.test:3000', 'Paywarr Stats reads the same as before');
    $check(!str_contains((string) DB::table('properties')->where('key', 'stats_moved')->value('value'), 'trr_pub_secret'), 'what is kept for putting back is encrypted');

    // Put back, and then taken away by itself: the shop has exactly the same now.
    $check(StatsConnections::canUndo(), 'it can be put back');
    StatsConnections::undo();
    $check((StatsConnections::left()['tracearr']['key'] ?? '') === 'trr_pub_secret' && !StatsConnections::canUndo(), 'as it was');
    StatsConnections::settle();
    $check(StatsConnections::left() === [], 'the same address and key twice says nothing');

    // After 30 days what was kept is gone.
    Paywarr::storePut('stats_moved', ['at' => time() - 31 * 86400] + Paywarr::storeGet('stats_moved'));
    $check(!StatsConnections::canUndo() && Paywarr::storeGet('stats_moved') === null, 'nothing is kept longer than 30 days');

    // Its own Silo without one in the shop stays: there is nothing to read instead.
    foreach (Server::where('extension', 'Paywarr')->with('settings')->get() as $server) {
        if (Paywarr::serverType(Paywarr::serverSettings($server)) === 'silo') {
            $server->settings()->where('key', 'api_key')->update(['value' => null]);
        }
    }
    $own(['silo_url' => 'http://silo-a.test', 'silo_api_key' => 'sa_a', 'silo_live_server' => 'A']);
    $check(StatsConnections::movable() === [], 'no Silo server: nothing is taken away');
    StatsConnections::move();
    $check(isset(StatsConnections::left()['silo']), 'also not when asked');

    // Two Silo servers: each with its own address and key, and a second server record for the same one is not a third.
    $a = $silo('Silo A', 'http://silo-a.test/', 'sa_a');
    $b = $silo('Silo B', 'http://silo-b.test', 'sa_b');
    $silo('Silo B again', 'http://silo-b.test/', 'sa_b');
    StatsConnections::move();
    $check(StatsConnections::left() === [] && $fields() === [], 'the Silo fields are gone, the name with them');
    $silos = (new Paywarr([]))->silos();
    $check(array_keys($silos) === [$a->id, $b->id] && array_column($silos, 'key') === ['sa_a', 'sa_b'], 'every Silo, once');

    // A shop that has only Paywarr Stats yet: no Paywarr server, no settings. The menu and the numbers still open.
    Server::where('extension', 'Paywarr')->get()->each->delete();
    DB::table('properties')->where('model_type', 'paywarr')->delete();
    Paywarr::forgetGlobalSettings();
    Illuminate\Support\Facades\Cache::flush();
    $check((new Paywarr([]))->silos() === [], 'no server: no Silo, and no error');
    $check(is_array((new PaywarrStats([]))->overview()), 'and Paywarr Stats has its overview');
    Standing::all();
} finally {
    DB::rollBack();
    Paywarr::forgetGlobalSettings();
    Standing::forget();
}
echo 'one-place-for-each';
