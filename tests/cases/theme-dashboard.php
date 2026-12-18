<?php

declare(strict_types=1);

use Paymenter\Extensions\Servers\Wizarr\Wizarr;

test('customer dashboard: native theme controls appearance without a V2-only selector', function () {
    $root = dirname(__DIR__, 2);
    $css = (new ReflectionClass(Wizarr::class))->getConstant('DASHBOARD_CSS');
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
