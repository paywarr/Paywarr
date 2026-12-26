<?php

function __(string $value): string { return $value; }
use Paywarr\Studio\Audience;
use Paywarr\Studio\Layout;

require_once __DIR__ . '/../../themes/paywarr/data/studio/Audience.php';
require_once __DIR__ . '/../../themes/paywarr/data/studio/Layout.php';

foreach ([
    ['guest', false, true, 3, true],
    ['new', true, false, 0, false],
    ['expired', true, false, 0, true],
    ['active', true, false, 1, true],
    ['many', true, false, 2, true],
    ['unpaid', true, true, 2, true],
] as [$expected, $signed, $due, $active, $had]) {
    if (Audience::classify($signed, $due, $active, $had) !== $expected) {
        throw new RuntimeException("Stage precedence: $expected");
    }
}
$doc = Layout::blank('paywarr-default');
$doc['pages']['dashboard']['regions']['main'] = [
    ['type' => 'core.text', 'version' => 1, 'id' => 'n', 'when' => ['stages' => ['unpaid']], 'props' => ['text' => 'Check billing']],
    ['type' => 'shop.subscriptions', 'version' => 1, 'id' => 's'],
];
foreach (Audience::STAGES as $stage) {
    $html = Layout::render($doc, 'paywarr-default', 'dashboard.main', Audience::sample($stage));
    if (str_contains($html, 'Check billing') !== ($stage === 'unpaid') || ($stage === 'guest' && $html !== '')) {
        throw new RuntimeException("Wrong preview audience: $stage");
    }
}
$doc['pages']['dashboard']['regions']['main'][0]['when'] = ['stages' => ['staff']];
try {
    Layout::validate($doc, 'paywarr-default');
    throw new RuntimeException('Unexpected stage accepted');
} catch (InvalidArgumentException $expected) {
}
echo "Audience contracts passed\n";

$plans = Layout::blank('paywarr-default');
$plans['pages']['home']['regions']['main'] = [
    ['type' => 'core.section', 'version' => 1, 'id' => 'offers', 'children' => [
        ['type' => 'shop.plans', 'version' => 1, 'id' => 'plans', 'props' => ['count' => 2]],
    ]],
];
$renderPlans = fn ($cards) => Layout::render($plans, 'paywarr-default', 'home.main', Audience::sample('guest'), $cards);
$card = ['name' => '<Family>', 'price' => '€11', 'period' => 'monthly', 'url' => '/product/family'];
$output = $renderPlans([['products' => [$card, $card, $card]]]);
if (substr_count($output, '&lt;Family&gt;') !== 2 || !str_contains($output, '€11') || !str_contains($output, 'href="/product/family"')
    || str_contains($renderPlans([]), 'data-node="plans"')) {
    throw new RuntimeException('Storefront must respect locked shops, escaping and count');
}
