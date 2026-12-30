<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\Paywarr;

test('customer dashboard: native theme controls appearance without a V2-only selector', function () {
    $root = dirname(__DIR__, 2);
    $css = (new ReflectionClass(Paywarr::class))->getConstant('DASHBOARD_CSS');
    ok(is_string($css) && str_contains($css, 'var(--pw-dash-grid-template,'), 'grid has native theme override and fallback');
    ok(!str_contains($css, '.wh-v2'), 'dashboard CSS works independently of the active theme');
    $colors = (string) file_get_contents($root . '/themes/paywarr/views/layouts/colors.blade.php');
    ok(str_contains($colors, '--pw-dash-card-radius: 22px;'), 'V2 owns its card appearance');

    $ext = ext();
    $card = new ReflectionMethod($ext, 'hubCard');
    $html = $card->invoke($ext, '▶', 'Example', '<p>Content</p>', ['Open', '/dashboard', 'primary'], 2, '', 'pw-dash-watch-card');
    ok(str_contains($html, 'var(--pw-dash-card-padding,'), 'card padding follows the theme with fallback');
    ok(str_contains($html, 'pw-dash-card-title'), 'card has semantic title class');
    ok(str_contains($html, 'grid-column:1/-1;'), 'wide card placement survives');
    ok(str_contains($html, 'href="/dashboard"'), 'existing button destination survives');
    $action = new ReflectionMethod($ext, 'dashboardActionsHtml');
    $notice = $action->invoke($ext, [['!', 'Invoice pending', ['Pay now', '/invoices/42'], 'warning']]);
    ok(str_contains($notice, 'pw-dash-warning'), 'warning tone is semantic');
    ok(str_contains($notice, 'href="/invoices/42"'), 'native action URL is unchanged');
    ok(!str_contains($notice, 'rgba('), 'theme owns the notice palette');
});
test('designs: the default colors are readable, in the pairs theme.php lists', function () {
    $theme = require dirname(__DIR__, 2) . '/themes/paywarr/theme.php';
    $light = function (string $hsl): float {
        preg_match('/^hsl\((\d+), (\d+)%, (\d+)%\)$/', $hsl, $m);
        [$h, $s, $l] = [(int) $m[1], $m[2] / 100, $m[3] / 100];
        $channel = function (int $n) use ($h, $s, $l): float {
            $k = fmod($n + $h / 30, 12);
            $v = $l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1));

            return $v <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
        };

        return .2126 * $channel(0) + .7152 * $channel(8) + .0722 * $channel(4);
    };
    // A design whose own defaults failed here could never be published from Theme Studio. Each theme.php builds on the installed Paywarr theme beside it.
    $tmp = sys_get_temp_dir() . '/pw-contrast-' . getmypid();
    @mkdir("$tmp/design", 0777, true);
    symlink(dirname(__DIR__, 2) . '/themes/paywarr', "$tmp/paywarr");
    $designs = ['paywarr' => $theme];
    foreach (glob(dirname(__DIR__, 2) . '/theme-packs/paywarr-*/theme.php') as $file) {
        $name = basename(dirname($file));
        copy($file, "$tmp/design/$name.php");
        $designs[$name] = require "$tmp/design/$name.php";
        unlink("$tmp/design/$name.php");
    }
    rmdir("$tmp/design") && unlink("$tmp/paywarr") && rmdir($tmp);
    foreach ($designs as $name => $theme) {
        $fields = array_column($theme['settings'], null, 'name');
        foreach ($theme['contrast'] as [$text, $background, $lowest]) {
            $pair = [$light($fields[$text]['default']), $light($fields[$background]['default'])];
            ok((max($pair) + .05) / (min($pair) + .05) >= $lowest, "$name: $text on $background");
        }
    }
});
test('designs: the dashboard\'s parts are the same list in theme.php and in the view', function () {
    $root = dirname(__DIR__, 2) . '/themes/paywarr/';
    $fields = array_column((require $root . 'theme.php')['settings'], null, 'name');
    preg_match('/\$views = \[(.+)\];/', (string) file_get_contents($root . 'views/dashboard/arranged.blade.php'), $m);
    preg_match_all("/'(\w+)' => (?:'([\w.-]+)'|null)/", $m[1], $parts);
    same(array_keys($fields['dashboard_blocks']['options']), $parts[1], 'parts');
    foreach (array_filter($parts[2]) as $view) {
        ok(is_file($root . 'views/' . str_replace('.', '/', $view) . '.blade.php'), $view);
    }
});
