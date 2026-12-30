<?php

use Paywarr\Studio\Layout;

$root = dirname(__DIR__, 2);
require_once "$root/themes/paywarr/data/studio/Layout.php";

function checkStudio(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new RuntimeException($reason);
    }
}

$packs = glob("$root/theme-packs/paywarr-*");
checkStudio(count($packs) === 6, 'Base designs');
$text = ['id' => 't1', 'type' => 'core.text', 'version' => 1, 'props' => ['text' => '<script>alert(1)</script>']];
$grid = ['id' => 'g1', 'type' => 'core.columns', 'version' => 1, 'children' => [$text]];
foreach ($packs as $pack) {
    $design = basename($pack);
    foreach (['home' => 'home', 'dashboard' => 'dashboard/content'] as $page => $file) {
        $source = file_get_contents("$pack/views/$file.blade.php");
        $previous = -1;
        foreach (Layout::pages()[$page]['layout'] as $area) {
            $region = $area['region'] ?? null;
            if ($region === null) {
                continue;
            }
            $marker = "'$page.$region'";
            $offset = strpos($source, $marker);
            checkStudio(substr_count($source, $marker) === 1 && $offset > $previous, "$design $marker");
            $previous = $offset;
            $doc = Layout::blank($design);
            checkStudio(Layout::render($doc, $design, "$page.$region") === '', 'No markup by default');
            $doc['pages'][$page]['regions'][$region] = [$grid];
            $html = Layout::render($doc, $design, "$page.$region");
            checkStudio(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'Escape');
            checkStudio(Layout::render($doc, $design, 'checkout.payment') === '', 'Protected region');
        }
    }
}
$invalid = [
    ['pages' => ['checkout' => ['regions' => ['payment' => [$text]]]]],
    ['pages' => ['dashboard' => ['regions' => ['membership' => [$text]]]]],
    ['pages' => ['dashboard' => ['regions' => ['main' => [$text, $grid]]]]],
    ['css' => '@import "evil"'], ['schema' => '1'], ['parent' => '../x'],
];
foreach ([['type' => 'system.payment'], ['id' => '"><b>'], ['version' => 2], ['props' => ['text' => []]],
    ['variant' => 'forged'], ['hidden' => 1], ['children' => [$grid]], ['style' => null],
    ['props' => ['text' => str_repeat('x', 400001)]]] as $bad) {
    $invalid[] = ['pages' => ['home' => ['regions' => ['main' => [$bad + $text]]]]];
}
foreach ($invalid as $i => $bad) {
    try {
        Layout::validate($bad + Layout::blank($design), $design);
        throw new RuntimeException("Accepted invalid document $i");
    } catch (InvalidArgumentException $expected) {
    }
}
echo "Six designs, 30 markers, " . count($invalid) . " rejected documents\n";

$arranged = file_get_contents("$root/themes/paywarr/views/dashboard/arranged.blade.php");
foreach (['dashboard.main', 'dashboard.end'] as $location) {
    checkStudio(substr_count($arranged, "'$location'") === 1, 'Alternate arrangement bypasses ' . $location);
}

function renderWidget(array $node): string
{
    $doc = Layout::blank('paywarr-default');
    $doc['pages']['home']['regions']['main'] = [$node + ['id' => 'sample', 'version' => 1]];

    return Layout::render($doc, 'paywarr-default', 'home.main');
}

foreach ([
    'core.hero' => [['title' => 'A < B', 'text' => 'Welcome'], 'A &lt; B'],
    'core.grid' => [['columns' => 3], 'pw-studio-3'],
    'core.section' => [['align' => 'center'], 'pw-studio-center'],
    'core.button' => [['text' => 'Buy', 'link' => '/products'], 'href="/products"'],
    'core.faq' => [['title' => 'Help?', 'text' => 'Answer'], '<summary>Help?</summary>'],
] as $type => [$props, $needle]) {
    checkStudio(str_contains(renderWidget(compact('type', 'props')), $needle), $type);
}
foreach (['javascript:alert(1)', '//evil.test', '/%2fhost', '/\\host', '/admin', '/logout', "/products\n", '/login?next=abc'] as $link) {
    try {
        renderWidget(['type' => 'core.button', 'props' => ['link' => $link]]);
        throw new RuntimeException('Unsafe target accepted');
    } catch (InvalidArgumentException $expected) {
    }
}

$noAlt = Layout::blank('paywarr-default');
$noAlt['pages']['home']['regions']['main'] = [['type' => 'core.image', 'id' => 'photo', 'version' => 1]];
Layout::validate($noAlt, 'paywarr-default');
try {
    Layout::validate($noAlt, 'paywarr-default', true);
    throw new RuntimeException('An image was published without alt text');
} catch (InvalidArgumentException $expected) {
}

try {
    renderWidget(['type' => 'core.grid', 'children' => [['type' => 'core.section', 'id' => 's1', 'version' => 1]]]);
    throw new RuntimeException('Section nested inside grid');
} catch (InvalidArgumentException $expected) {
}

checkStudio(count(Layout::pages()) === 8, 'Eight lightweight page outlines');
foreach (Layout::pages() as $page => $contract) {
    foreach ($contract['layout'] as $entry) {
        if (!isset($entry['slot'])) {
            continue;
        }
        checkStudio(!empty($entry['reason']), 'Protected area needs an explanation');
        $doc = Layout::blank('paywarr-default');
        $doc['pages'][$page]['regions'][$entry['slot']] = [$text];
        try {
            Layout::validate($doc, 'paywarr-default');
            throw new RuntimeException("Writable protected area on $page");
        } catch (InvalidArgumentException $expected) {
            checkStudio($expected->getMessage() === $entry['reason'], 'Placement messages disagree');
        }
    }
}

$styled = Layout::blank('paywarr-default');
$styled['tokens'] = ['radius' => 14];
$styled['pages']['home']['regions']['main'] = [['style' => ['weight' => 700]] + $text];
$css = Paywarr\Studio\Look::css($styled, ['parts' => ['card' => '.a', 'button' => '.b']]);
checkStudio(str_contains($css, '--pw-studio-radius: 14px') && str_contains($css, '[data-node="t1"]') && str_contains($css, 'font-weight: 700'), 'Explicit token rendering');
foreach (['radius' => [13, -2, 30, '14', '0;display:none'], 'weight' => ['700', 675, 900, null]] as $key => $values) {
    foreach ($values as $bad) {
        $broken = $styled;
        if ($key === 'radius') {
            $broken['tokens'][$key] = $bad;
        } else {
            $broken['pages']['home']['regions']['main'][0]['style'][$key] = $bad;
        }
        try {
            Layout::validate($broken, 'paywarr-default', true);
            throw new RuntimeException("Invalid $key accepted");
        } catch (InvalidArgumentException $expected) {
        }
    }
}
