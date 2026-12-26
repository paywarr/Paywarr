<?php

// Moves a shop from each retired design to Paywarr Default, in the shop's own database: untouched, changed, twice, chosen
// again, and with the design gone. Puts the theme settings back, except the note that a move was done.
use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Paywarr\Security\ThemeCheck;

$where = fn () => Setting::whereNull('settingable_type')->where(fn ($q) => $q->where('key', 'theme')->orWhere('key', 'like', 'theme_%')->orWhereIn('key', [ThemeCheck::REMEMBERED, ThemeCheck::RETIRED]));
$before = $where()->get()->map(fn ($s) => ['key' => $s->key, 'type' => $s->type, 'value' => $s->getRawOriginal('value')])->all();
$get = fn (string $key) => Setting::whereNull('settingable_type')->where('key', $key)->first()?->getRawOriginal('value');
$start = function (array $settings) use ($where): void {
    $where()->get()->each->delete();
    foreach ($settings as $key => $value) {
        Setting::create(['key' => $key, 'value' => $value]);
    }
};
$check = fn () => Artisan::call('paywarr:theme-check');
$same = function (mixed $want, mixed $have, string $what): void {
    if ($want !== $have) {
        throw new RuntimeException("$what: expected " . json_encode($want) . ', got ' . json_encode($have));
    }
};
$new = 'theme_' . ThemeCheck::SUCCESSOR . '_';
$fields = fn (string $design) => collect((require base_path("themes/$design/theme.php"))['settings'])->keyBy('name');
try {
    foreach (ThemeCheck::RETIRED_DESIGNS as $design => [, $accent]) {
        // The only accent that is not the shop's own is the design's; every other field it had means the same in the new one.
        $here = ThemeCheck::installed($design);
        $same($design === 'paywarr', $here, "$design is " . ($here ? 'still here' : 'gone'));
        $old = $here ? $fields($design) : [];
        $same($accent, str_replace(' ', '', $old['night-primary']['default'] ?? $accent), "$design's own accent");
        foreach ($old as $name => $field) {
            if ($name !== 'motion' && !str_starts_with($name, 'night-')) {
                $now = $fields(ThemeCheck::SUCCESSOR)[$name] ?? null;
                $same([$field['type'], $field['default'] ?? null, array_keys($field['options'] ?? [])], [$now['type'] ?? null, $now['default'] ?? null, array_keys($now['options'] ?? [])], "$design's $name in the new design");
            }
        }

        // Saved without a change: every field is stored, and none of the old look comes along.
        $start(['theme' => $design, "theme_{$design}_night-primary" => $accent, "theme_{$design}_night-background" => 'hsl(1, 2%, 3%)', "theme_{$design}_motion" => '1']);
        $check();
        $same([ThemeCheck::SUCCESSOR, null, null, null, 'dark'], [$get('theme'), $get($new . 'night-primary'), $get($new . 'night-background'), $get($new . 'movement'), $get($new . 'mode')], "$design untouched");

        // Changed by the shop.
        $own = ['theme' => $design, "theme_{$design}_night-primary" => 'hsl(300, 50%, 40%)', "theme_{$design}_night-base" => 'hsl(1, 2%, 90%)', "theme_{$design}_hero_title" => 'Our shop', "theme_{$design}_dashboard_layout" => 'rail',
            "theme_{$design}_dashboard_blocks" => '["tickets","summary"]', "theme_{$design}_art_logo" => 'logo/own.png', "theme_{$design}_motion" => '0'];
        $start($own);
        $check();
        $same(['hsl(300, 50%, 40%)', null, 'Our shop', 'rail', '["tickets","summary"]', 'logo/own.png', 'calm'], array_map(fn ($name) => $get($new . $name), ['night-primary', 'night-base', 'hero_title', 'dashboard_layout', 'dashboard_blocks', 'art_logo', 'movement']), "$design changed");
        foreach (array_slice($own, 1) as $key => $value) {
            $same($value, $get($key), "$key is kept");
        }

        // Again: nothing more happens. The old one chosen again: it stays if it is here, else the shop comes back to the new one as it was.
        Setting::where('key', $new . 'hero_title')->first()->update(['value' => 'Newer words']);
        $check();
        $same([ThemeCheck::SUCCESSOR, 'Newer words'], [$get('theme'), $get($new . 'hero_title')], "$design a second time");
        Setting::where('key', 'theme')->first()->update(['value' => $design]);
        $check();
        $same([$here ? $design : ThemeCheck::SUCCESSOR, 'Newer words', null], [$get('theme'), $get($new . 'hero_title'), $get(ThemeCheck::REMEMBERED)], "$design chosen again");
        $same($design, ThemeCheck::moved()['from'] ?? null, 'what it was moved from');

        // The new design was set up already: used as it is.
        $start(['theme' => $design, "theme_{$design}_hero_title" => 'Old words', $new . 'side' => 'icons']);
        $check();
        $same([ThemeCheck::SUCCESSOR, null, null, 'icons'], [$get('theme'), $get($new . 'hero_title'), $get($new . 'mode'), $get($new . 'side')], "$design with the new one set up");
    }

    // An older image without the design, then this one: the design remembered as missing. It is gone here too, and the shop is moved.
    $start(['theme' => 'default', ThemeCheck::REMEMBERED => 'paywarr-bento']);
    $check();
    $same([ThemeCheck::SUCCESSOR, null], [$get('theme'), $get(ThemeCheck::REMEMBERED)], 'remembered as missing');

    // The oldest name goes all the way, with its words.
    $start(['theme' => 'default', ThemeCheck::REMEMBERED => 'wafflehub', 'theme_wafflehub_hero_title' => 'First words']);
    $check();
    $same([ThemeCheck::SUCCESSOR, 'First words'], [$get('theme'), $get($new . 'hero_title')], 'WaffleHub');

    // Everyone else is left alone.
    foreach (['default', 'paywarr-crimson', 'paywarr-meridian', ThemeCheck::SUCCESSOR] as $other) {
        $start(['theme' => $other]);
        $check();
        $same([$other, null], [$get('theme'), $get(ThemeCheck::RETIRED)], "$other is not touched");
    }
    echo 'retired-designs-moved';
} finally {
    $where()->get()->each->delete();
    foreach ($before as $row) {
        Setting::create($row);
    }
    if (!$get(ThemeCheck::RETIRED)) {
        Setting::create(['key' => ThemeCheck::RETIRED, 'value' => json_encode(['from' => 'paywarr', 'at' => 1])]);
    }
    Cache::forget('settings');
}
