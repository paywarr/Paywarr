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
