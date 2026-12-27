<?php

// The rules the editor rests on, without a shop: design values, the owner's CSS, links, the menu, details, conditions and reusable parts.
function __(string $value, array $with = []): string { return strtr($value, array_combine(array_map(fn ($key) => ":$key", array_keys($with)), $with)); }

use Paywarr\Studio\Audience;
use Paywarr\Studio\Css;
use Paywarr\Studio\Details;
use Paywarr\Studio\Layout;
use Paywarr\Studio\Links;
use Paywarr\Studio\Look;
use Paywarr\Studio\Menu;

$root = dirname(__DIR__, 2);
require_once "$root/themes/paywarr/data/studio/Layout.php";
$checks = 0;
$ok = function (bool $true, string $what) use (&$checks): void {
    $checks++;
    if (!$true) {
        throw new RuntimeException($what);
    }
};
$design = 'paywarr-default';
$doc = fn (array $more = []): array => $more + Layout::blank($design);
$refused = function (array $document, string $what, bool $publish = false) use ($ok, $design): string {
    try {
        Layout::validate($document, $design, $publish);
    } catch (InvalidArgumentException $error) {
        $ok(true, $what);

        return $error->getMessage();
    }
    throw new RuntimeException("Accepted: $what");
};
$node = fn (string $id, string $type = 'core.text', array $more = []) => ['id' => $id, 'type' => $type, 'version' => 1] + $more;
$home = fn (array $nodes, array $more = []) => $doc(['pages' => ['home' => ['regions' => ['main' => $nodes]]]] + $more);

// Design values, from the shop to the part, for every screen or one.
// views.php does the same with the six designs' own files.
foreach (['one ground' => ['parts' => ['card' => '.a', 'button' => '.b']], 'light and dark' => ['modes' => true, 'parts' => ['card' => '.a', 'button' => '.b'], 'space' => ['--gap' => 20]]] as $file => $theme) {
    $css = Look::css($home([$node('a', 'core.grid', ['style' => ['radius' => 4, 'background' => '#102030'], 'at' => ['mobile' => ['style' => ['space' => 8], 'props' => ['columns' => 1]]], 'when' => ['devices' => ['desktop']]])], [
        'tokens' => ['accent' => '#ff0000', 'ink' => '#000000', 'space' => 24, 'border' => 2, 'shadow' => 'soft'],
        'at' => ['mobile' => ['tokens' => ['scale' => 90]], 'dark' => ['tokens' => ['ink' => '#ffffff']]],
    ]), $theme);
    $ok(substr_count($css, '{') === substr_count($css, '}') && !str_contains($css, '<') && str_contains($css, '--color-primary: 0 100% 50%;'), "$file compiles");
    $ok(str_contains($css, 'display: none') && str_contains($css, 'repeat(1, ') && str_contains($css, 'font-size: 90%'), "$file has each screen's own values");
    $ok(str_contains($css, '.dark { --color-base: 0 0% 100%; }') === !empty($theme['modes']), 'Dark values only where the design has both');
}
$ok(Look::css($doc(), []) === '', 'A document that changes nothing prints nothing');
foreach (['#fff', 'red', '#12345g', "#123456\n", 'url(x)', 12, null] as $bad) {
    $refused($doc(['tokens' => ['accent' => $bad]]), 'colour ' . json_encode($bad));
}
$refused($doc(['at' => ['dark' => ['tokens' => ['radius' => 4]]]]), 'a shape for dark only');
$refused($doc(['at' => ['watch' => ['tokens' => []]]]), 'an unknown screen');
$refused($home([$node('a', 'core.text', ['at' => ['mobile' => ['props' => ['text' => 'Other']]]])]), 'a text for one screen');
$ok(count(Look::unreadable($doc(['tokens' => ['ink' => '#777777']]), ['background' => '#888888', 'surface' => '#ffffff'])) === 2, 'Text that cannot be read is told');

// The owner's CSS is written again from what was understood.
$good = Css::compile(".card { padding: 12px 8px; background: linear-gradient(90deg, #fff, rgba(0, 0, 0, .5)); }\n:part:hover { color: #102030 }", 'S', ['card' => '.wh-card'], true);
$ok($good['problems'] === [] && str_contains($good['css'], 'S :is(.wh-card, .pw-studio-card)') && str_contains($good['css'], 'S:hover {'), 'Allowed CSS');
foreach ([
    '@import "https://evil.test/a.css";', '@media print { .card { color: red } }', 'body { color: red }', '.card, * { color: red }', '.card::before { color: red }', '.card { background: url(https://evil.test) }',
    '.card { color: var(--x) }', '.card { color: red !important }', '.card { display: none }', '.card { position: fixed }', '.card { visibility: hidden }', '.card { opacity: 0 }', '.card { color: transparent }',
    '.card { color: #00000000 }', '.card { font-size: 1px }', '.card { font-size: 0 }', '.card { padding: 9999px }', '.card { background: image-set("x") }', '.card { background: \75rl(x) }', '.card { content: "x" }',
    '.card { width: expression(alert(1)) }', '.card { behavior: x }', '.card { -moz-binding: x }', '</style><script>alert(1)</script>', '.card { color: red', '.card } color: red {', '.card { color: red; } </style>', '.card { margin-top: -900px }',
    '.card:has(input[value^="a"]) { background: none }', '.card { color: red}}', '.card { background: red; filter: blur(9px) }', '.card { letter-spacing: 99em }', '.card { line-height: 0 }',
] as $bad) {
    $made = Css::compile($bad, 'S', [], true);
    $ok($made['problems'] !== [], "Told about: $bad");
    $ok(!preg_match('/evil|url|<|@|!|var|display|position|visib|transparent|expression|binding|script|filter|content|image-set|\\\\|\[/i', $made['css']) && substr_count($made['css'], '{') === substr_count($made['css'], '}'), "Left out: $bad => {$made['css']}");
}
$ok(Css::compile(":part { color: red }", 'S', [])['problems'] !== [], ':part belongs to one part');
$ok(Css::compile("/* a\n b */\n.card { float: left }", 'S', [])['problems'][0]['line'] === 3, 'The line is the one in the editor');
$broken = $home([$node('a')], ['css' => ['node' => ['a' => 'oops']]]);
Layout::validate($broken, $design);
$ok(str_contains($refused($broken, 'broken CSS published', true), 'Your CSS'), 'Broken CSS may be saved, not published');
$refused($doc(['css' => ['page' => ['checkout' => '.card { color: red }']]]), 'CSS on the checkout');
$refused($doc(['css' => ['node' => ['gone' => '']]]), 'CSS for a part that is not there');
$css = Look::css($doc(['css' => ['global' => '.card { color: red }']]), []);
$ok(str_contains($css, ':not([data-pw-guarded]) main'), 'CSS for every page leaves payment and sign-in alone');

// Links.
foreach (['shop', 'billing', '/', '/products/tv-1', 'https://example.com/a?b=c#d', 'mailto:help@example.com', 'loyalty.card'] as $link) {
    $ok(Links::refusal($link) === null, "Allowed: $link");
}
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.test', '/\\evil.test', 'http://example.com', 'https://', 'https://user@evil.test', 'https:evil.test', ' https://a.test', "https://a.test\n", 'https://a.test/"x',
    'ftp://a.test', 'mailto:', 'mailto:a@b.test?bcc=x@y.test', '/admin', '/ADMIN/x', '/logout', '/api/x', '/../admin', '/%61dmin', 'blob:x', 'products', '', null, []] as $link) {
    $ok(Links::refusal($link) !== null, 'Refused: ' . json_encode($link));
}

// The menu.
$menu = fn (array $items, array $preset = []) => $doc(['navigation' => ['items' => $items] + ($preset ? ['preset' => $preset] : [])]);
$start = Menu::start();
Layout::validate($menu($start, ['desktop' => 'top', 'tablet' => 'dock', 'mobile' => 'bottom']), $design);
$refused($menu($start, ['mobile' => 'sidebar']), 'a sidebar on a phone');
$refused($menu($start, ['desktop' => 'bottom']), 'a bottom bar on a desk');
foreach (['home', 'billing', 'account'] as $place) {
    $ok(str_contains($refused($menu(array_values(array_filter($start, fn ($item) => $item['place'] !== $place))), "a menu without $place"), 'cannot be removed'), 'It says why');
    $refused($menu(array_map(fn ($item) => $item['place'] === $place ? $item + ['when' => ['stages' => ['new']]] : $item, $start)), "$place for some only");
}
$others = array_values(array_filter($start, fn ($item) => $item['place'] !== 'billing'));
$group = fn (array $children, array $more = []) => [...$others, ['id' => 'g', 'label' => 'More', 'children' => $children] + $more];
Layout::validate($menu($group([['id' => 'b', 'place' => 'billing']])), $design);
$refused($menu($group([['id' => 'b', 'place' => 'billing']], ['when' => ['devices' => ['desktop']]])), 'billing inside a group for some only');
$refused($menu($group([['id' => 'b', 'place' => 'billing'], ['id' => 'h', 'label' => 'x', 'children' => []]])), 'a group in a group');
$refused($menu([...$start, ['id' => 'x', 'link' => 'javascript:alert(1)', 'label' => 'x']]), 'an unsafe link in the menu');
$refused($menu([...$start, ['id' => 'x', 'link' => '/faq']]), 'a link without a name');
$refused($menu([...$start, ['id' => 'x', 'link' => '/faq', 'label' => 'x', 'icon' => '../../x']]), 'an unknown icon');
$refused($menu([...$start, ['id' => 'x', 'place' => 'home']]), 'a place twice');

// Details in a text.
$say = fn (string $text, string $stage = 'active') => Details::text($text, Audience::sample($stage));
$ok($say('Hi {{customer.first|as written|you}} & <b>') === 'Hi Sam &amp; &lt;b&gt;', 'A detail, escaped');
$ok($say('{{service.renews|days|no date}}') === 'in 19 days', 'A date in days');
$ok($say('{{service.renews|days|<none>}}', 'new') === '&lt;none&gt;', 'What is not known has the owner\'s words, escaped');
$ok($say('{{invoice.total}}', 'new') === 'nothing' && $say('{{customer.credit}}', 'guest') === 'no credit', 'Never zero for unknown');
$ok($say('{{loyalty.stamps|x|soon}} {{ customer.first }} {{customer.password}}') === 'soon {{ customer.first }} ', 'An unknown detail shows its own words only');
$ok(Details::unknown('{{loyalty.stamps}} {{shop.name}}') === ['loyalty.stamps'], 'Unknown details are found');

// Who sees a part.
$draw = fn (array $document, string $stage = 'active', string $area = 'home.main') => Layout::render($document, $design, $area, Audience::sample($stage));
$only = $home([$node('a', 'core.text', ['props' => ['text' => 'Hello'], 'when' => ['products' => [4]]])]);
$ok($draw($only) !== '' && $draw($only, 'new') === '', 'Only for people with a product');
$refused($home([$node('a', 'core.text', ['when' => ['products' => ['4 or 1=1']]])]), 'a product that is not a number');
$refused($home([$node('a', 'core.text', ['when' => ['role' => ['staff']]])]), 'a condition that looks like a permission');

// Reusable parts and templates.
$shared = ['shared' => ['r1' => ['name' => 'Offer', 'node' => $node('offer', 'core.text', ['props' => ['text' => 'Winter']])]]];
$ref = fn (string $id, string $to = 'r1') => $node($id, 'core.shared', ['ref' => $to]);
$ok(substr_count($draw($home([$ref('one'), $ref('two')], $shared)), 'Winter') === 2, 'One part in two places');
$refused($home([$ref('one', 'r2')], $shared), 'a reusable part that does not exist');
$refused($home([], ['shared' => ['r1' => ['name' => 'Loop', 'node' => $ref('loop')]]]), 'a reusable part in itself');
$private = ['shared' => ['r1' => ['name' => 'Invoices', 'node' => $node('i', 'shop.credit')]]];
$refused($doc(['pages' => ['checkout' => ['regions' => ['top' => [$ref('one')]]]]] + $private), 'a part smuggled to the checkout inside a reusable one');
Layout::validate($home([$node('a')], ['templates' => ['t1' => ['name' => 'Mine', 'nodes' => [$node('a')]]]]), $design);
$refused($doc(['templates' => ['t1' => ['name' => '', 'nodes' => []]]]), 'a template without a name');

// What an extension left behind is kept as it was, and never drawn.
$gone = $home([$node('a', 'loyalty.stamps', ['props' => ['anything' => '<b>']]), $node('b', 'core.text', ['props' => ['text' => 'Here']])]);
$refused($gone, 'a part nobody provides');
$known = Layout::unknown($gone);
Layout::validate($gone, $design, true, $known);
$moved = $gone;
$moved['pages']['home']['regions']['main'][0]['hidden'] = true;
Layout::validate($moved, $design, false, $known);
$moved['pages']['home']['regions']['main'][0]['props'] = ['anything' => 'changed'];
try {
    Layout::validate($moved, $design, false, $known);
    throw new RuntimeException('A part nobody provides was changed');
} catch (InvalidArgumentException) {
}
$away = $gone;
$away['pages']['home']['regions']['main'][0]['at'] = ['mobile' => ['props' => ['columns' => '1fr) } </style><script>alert(1)</script>']]];
$ok(!str_contains(Look::css($away, []), 'script') && !str_contains(Look::css($away, []), 'data-node="a"'), 'A part nobody provides writes no styles');
$away['pages']['home']['regions']['main'][0]['at'] = ['</style>' => ['style' => []]];
try {
    Layout::validate($away, $design, true, true);
    throw new RuntimeException('Anything went in as a screen of a part nobody provides');
} catch (InvalidArgumentException) {
}
$ok(!str_contains($html = $draw($gone), 'data-node="a"') && str_contains($html, 'Here'), 'The rest of the page is still drawn');

// Movement.
$refused($home([$node('a', 'core.text', ['effect' => 'count'])]), 'counting letters');
$moving = $home([$node('a', 'core.text', ['effect' => 'rise', 'props' => ['text' => 'x']])]);
$ok(str_contains($draw($moving), 'data-effect="rise"') && !str_contains($draw(['motion' => 'off'] + $moving), 'data-effect'), 'No movement when it is turned off');

// Every ready-made idea fits where it says it goes.
foreach (Paywarr\Studio\Ideas::all() as $key => $idea) {
    $give = function (array $nodes, string $prefix) use (&$give): array {
        return array_map(fn ($one, $i) => ['id' => "$prefix$i"] + (isset($one['children']) ? ['children' => $give($one['children'], "$prefix{$i}x")] : []) + $one, $nodes, array_keys($nodes));
    };
    Layout::validate($doc(['pages' => [$idea['page'] => ['regions' => [$idea['region'] => $give($idea['nodes'], 'n')]]]]), $design, true);
    $ok(true, "Idea $key");
}
echo "Design, CSS, links, menu, details and reuse: $checks checks\n";
