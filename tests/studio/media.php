<?php

function __(string $value): string { return $value; }
use Paywarr\Studio\MediaFragments;

require_once __DIR__ . '/../../themes/paywarr/data/studio/MediaFragments.php';

$payload = [
    'shelves' => ['continue' => [['title' => '<a>Film</a>']], 'new' => [['title' => 'A film']]],
    'stats' => ['windows' => ['last_30' => ['watch_time_ms' => 180000]]],
    'requests' => ['mine' => [['title' => 'Mine']], 'others' => [['title' => 'Do not show']]],
];
foreach (['media.continue' => '&lt;a&gt;Film&lt;/a&gt;', 'media.added' => 'A film', 'media.requests' => 'Mine', 'stats.minutes' => '3'] as $type => $needle) {
    $html = MediaFragments::content($type, $payload);
    if (!str_contains($html, $needle) || str_contains($html, '<a>') || str_contains($html, 'Do not show')) {
        throw new RuntimeException("Unexpected fragment $type");
    }
}
if (str_contains(MediaFragments::content('stats.minutes', []), '0')) {
    throw new RuntimeException('Unknown statistic shown as zero');
}
echo "Media fields scoped and escaped\n";

require_once __DIR__ . '/../../themes/paywarr/data/studio/Layout.php';
use Paywarr\Studio\Audience;
use Paywarr\Studio\Layout;

$doc = Layout::blank('paywarr-default');
$doc['pages']['dashboard']['regions']['main'] = [
    ['id' => 'films', 'type' => 'media.continue', 'version' => 1],
];
if (MediaFragments::render($doc, $payload, Audience::sample("active")) !== "") {
    throw new RuntimeException("Live response leaked into preview");
}
$sample = Layout::render($doc, 'paywarr-default', 'dashboard.main', Audience::sample('active'));
if (!str_contains($sample, 'Low Tide') || Layout::render($doc, 'paywarr-default', 'dashboard.main', Audience::sample('guest')) !== '') {
    throw new RuntimeException('Sample isolation');
}
$doc['pages']['home'] = $doc['pages']['dashboard'];
unset($doc['pages']['dashboard']);
try {
    Layout::validate($doc, 'paywarr-default');
    throw new RuntimeException('Private widget accepted on public page');
} catch (InvalidArgumentException $expected) {
    if ($expected->getMessage() !== "This part is unavailable here") {
        throw $expected;
    }
}
