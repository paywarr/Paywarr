<?php

// Run in the released 2.28.0 image and then in the candidate, by docker/upgrade-test.sh: a shop on the design that is
// retired, with its own words and accent and its services connected (none of them exists). $step: seed or check.
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

$connections = ['seerr_url' => 'http://seerr.invalid:5055', 'seerr_api_key' => 'upgrade-seerr', 'seerr2_url' => 'http://seerr2.invalid:5055', 'seerr2_api_key' => 'upgrade-seerr-2',
    'tracearr_url' => 'http://tracearr.invalid:3000', 'tracearr_api_key' => 'trr_pub_upgrade', 'sonarr_url' => 'http://sonarr.invalid:8989', 'sonarr_api_key' => 'upgrade-sonarr',
    'radarr_url' => 'http://radarr.invalid:7878', 'radarr_api_key' => 'upgrade-radarr'];
$design = ['theme_paywarr_hero_title' => 'Words from 2.28.0', 'theme_paywarr_night-primary' => 'hsl(300, 50%, 60%)', 'theme_paywarr_night-base' => 'hsl(10, 20%, 90%)'];
$read = fn (string $key) => Setting::whereNull('settingable_type')->where('key', $key)->first()?->getRawOriginal('value');
$same = function (mixed $want, mixed $have, string $what): void {
    if ($want !== $have) {
        throw new RuntimeException("$what: expected " . json_encode($want) . ', got ' . json_encode($have));
    }
};

if ($step === 'seed') {
    foreach (['theme' => 'paywarr'] + $design as $key => $value) {
        Setting::updateOrCreate(['key' => $key, 'settingable_type' => null], ['value' => $value]);
    }
    Cache::forget('settings');
    \Paymenter\Extensions\Servers\Wizarr\Wizarr::updateGlobalSettings($connections);
    // Something to order on both versions, without a server.
    $product = \App\Models\Product::create(['name' => 'Upgrade order', 'slug' => 'upgrade-order', 'category_id' => \App\Models\Category::where('slug', 'upgrade-fixture')->sole()->id]);
    $product->plans()->create(['name' => 'Monthly', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['price' => 7, 'setup_fee' => 0, 'currency_code' => 'USD']);
    echo 'upgrade-design-seeded';

    return;
}

$new = 'theme_paywarr-default_';
$same('paywarr-default', $read('theme'), 'the design');
$same([$design['theme_paywarr_hero_title'], $design['theme_paywarr_night-primary'], null, 'dark'], [$read($new . 'hero_title'), $read($new . 'night-primary'), $read($new . 'night-base'), $read($new . 'mode')], 'what came along');
foreach ($design as $key => $value) {
    $same($value, $read($key), "$key is kept");
}
$found = [];
foreach (\Paymenter\Extensions\Servers\Paywarr\Connections::all() as $id => $connection) {
    $same([true, true], [$connection['on'], $connection['ready']], "$id is on and complete");
    foreach ($connection['values'] as $key => $value) {
        $found[\Paymenter\Extensions\Servers\Paywarr\Connections::key($connection['type'], $connection['n'], $key)] = $value;
    }
}
ksort($connections);
ksort($found);
$same($connections, $found, 'the connections and their keys');
$same(['seerr:1', 'seerr:2'], array_keys(\Paymenter\Extensions\Servers\Paywarr\Connections::working('seerr')), 'the two Seerr');
$same('tracearr', \Paymenter\Extensions\Servers\Paywarr\Connections::watchKind(), 'the watch data');
echo 'upgrade-design-checked';
