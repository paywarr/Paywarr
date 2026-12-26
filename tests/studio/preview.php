<?php

use Illuminate\Support\Facades\DB;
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
$frame = Preview::regions($design, $doc, 'dashboard', 'active');
if (DB::getQueryLog() || !str_contains($frame, '19 days') || str_contains($frame, '<img') || !str_contains($frame, 'data-region="main"')) {
    throw new RuntimeException('Unexpected preview data, unsafe text or missing region');
}
foreach (['https://shop.test.bad/path', 'https://shop.test@evil.test/', 'http://shop.test/', 'https://shop.test:8443/', '//evil.test'] as $url) {
    if (Preview::sameOrigin('https://shop.test', $url)) {
        throw new RuntimeException('Cross-origin redirect accepted');
    }
}
if (!Preview::sameOrigin('https://shop.test', 'https://shop.test/dashboard')) {
    throw new RuntimeException('Own destination rejected');
}
echo "studio-preview-ok\n";
