<?php

use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Preview;
use Paywarr\Studio\Layout;

require_once base_path('themes/paywarr/data/studio/Layout.php');
$design = 'paywarr-default';
$doc = Layout::blank($design);
$doc['pages']['dashboard']['regions']['main'] = [
    ['id' => 'renewal', 'type' => 'shop.renewal', 'version' => 1],
    ['id' => 'title', 'type' => 'core.text', 'version' => 1, 'props' => ['text' => '<img onerror=alert(1)>']],
];
DB::enableQueryLog();
DB::flushQueryLog();
$partial = Preview::fragments($design, $doc, 'dashboard', 'active');
$frame = implode('', $partial);
if (DB::getQueryLog() || !str_contains($frame, '19 days') || str_contains($frame, '<img') || !str_contains($frame, 'data-region="main"')) {
    throw new RuntimeException('Unexpected preview data, unsafe text or missing region');
}
foreach (['https://shop.test.bad/path', 'https://shop.test@evil.test/', 'http://shop.test/', 'https://shop.test:8443/', '//evil.test'] as $url) {
    if (Preview::sameOrigin('https://shop.test', $url)) {
        throw new RuntimeException('Cross-origin redirect accepted');
    }
}
// A server that is empty, slow, behind or away says so in words; never a figure nobody reported.
$media = ['pages' => ['dashboard' => ['regions' => ['main' => [['id' => 'minutes', 'type' => 'stats.minutes', 'version' => 1]]]]]] + $doc;
foreach (['ready' => ['16 hours', 'Loading'], 'loading' => ['Loading', '16 hours'], 'away' => ['Unavailable', '16 hours'], 'stale' => ['Last known data', 'Loading'], 'empty' => ['pw-studio-note', '16 hours']] as $answer => [$has, $not]) {
    $seen = Preview::fragments($design, $media, 'dashboard', 'active', $answer)['main'];
    if (!str_contains($seen, $has) || str_contains($seen, $not)) {
        throw new RuntimeException("Wrong words when a service is $answer");
    }
}
if (!Preview::sameOrigin('https://shop.test', 'https://shop.test/dashboard')) {
    throw new RuntimeException('Own destination rejected');
}
if (!isset($partial['main'], $partial['membership'], $partial['end'])) {
    throw new RuntimeException('Unexpected partial preview output');
}
// Each design's own stylesheets and colours, a menu for every screen, the owner's values last, and nothing of the shop's that runs.
$designs = array_filter(array_keys(Designs::all()), Designs::supportsLayout(...));
$defaults = array_combine($designs, array_map(Designs::defaults(...), $designs));
$before = config('settings');
DB::flushQueryLog();
foreach ($designs as $name) {
    $own = ['parent' => $name, 'tokens' => ['accent' => '#112233'], 'navigation' => ['preset' => ['desktop' => 'dock']]] + $doc;
    foreach (['active', 'guest'] as $stage) {
        $seen = Preview::page($name, $defaults[$name], $own, 'dashboard', $stage);
        if (!str_contains($seen['head']['html'], "/$name/") || !str_contains($seen['head']['html'], '--color-primary:') || str_contains($seen['head']['html'], '<script')
            || !str_contains($seen['css'], '--color-primary') || ($stage === 'guest') !== ($seen['menu'] === '') || ($stage === 'active' && !str_contains($seen['menu'], 'is-dock'))) {
            throw new RuntimeException("Incomplete preview of $name for $stage");
        }
    }
}
if (count($designs) !== 6 || config('settings') !== $before) {
    throw new RuntimeException('A design is missing, or the preview changed the shop\'s settings');
}
foreach (DB::getQueryLog() as $query) {
    if (!preg_match('/from ["`](extensions|settings)["`]/', $query['query'])) {
        throw new RuntimeException('The preview asked for customer data: ' . $query['query']);
    }
}
echo "studio-preview-ok\n";
