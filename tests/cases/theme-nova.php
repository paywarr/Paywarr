<?php

declare(strict_types=1);

// Nova: movement has levels, it stays dark and no customer text is hardcoded in the CSS.
test('nova: effects setting, reduced motion and accessible shell', function () {
    $pack = dirname(__DIR__, 2) . '/theme-packs/paywarr-nova';
    // theme.php expects the installed Paywarr theme beside it, as tools/build-theme-packs.sh lays it out.
    $tmp = sys_get_temp_dir() . '/pw-nova-' . getmypid();
    @mkdir("$tmp/paywarr-nova", 0777, true);
    @symlink(dirname(__DIR__, 2) . '/themes/paywarr', "$tmp/paywarr");
    copy($pack . '/theme.php', "$tmp/paywarr-nova/theme.php");
    $theme = require "$tmp/paywarr-nova/theme.php";
    unlink("$tmp/paywarr-nova/theme.php") && rmdir("$tmp/paywarr-nova") && unlink("$tmp/paywarr") && rmdir($tmp);
    $field = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'nova_effects'))[0] ?? null;
    ok($field !== null && $field['default'] === 'full' && array_keys($field['options']) === ['full', 'calm', 'off'], 'effects field offers full, calm and off');
    ok($field['validation'] === 'in:full,calm,off', 'effects field only accepts its options');

    $background = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'night-background'))[0]['validation'] ?? '';
    $rule = ((array) $background)[0];
    ok(str_starts_with($rule, 'regex:') && preg_match(substr($rule, 6), 'hsl(221, 34%, 27%)') === 1 && preg_match(substr($rule, 6), 'hsl(221, 34%, 92%)') === 0, 'the background field keeps Nova dark');

    $shell = (string) file_get_contents($pack . '/views/layouts/shell.blade.php');
    ok(str_contains($shell, "in_array(theme('nova_effects', 'full'), ['full', 'calm', 'off'], true)"), 'shell never prints an unchecked effects value');
    ok(str_contains($shell, 'class="nv-skip" href="#main"') && str_contains($shell, 'id="main"'), 'skip link reaches the main content');

    $css = (string) file_get_contents($pack . '/appearance.css');
    ok(str_contains($css, '[data-nv-effects="off"]') && str_contains($css, '[data-nv-effects="calm"]'), 'both reduced effect levels are styled');
    // Every keyframe animation must sit inside a no-preference block, so reduced motion stops all of them.
    $outside = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    $outside = preg_replace('/@keyframes [\w-]+ \{(?:[^{}]|\{[^{}]*\})*\}/', '', (string) $outside);
    ok(preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $outside) === 0, 'no animation runs outside prefers-reduced-motion: no-preference');
    ok(!preg_match('/content:\s*"[A-Za-z]/', $css), 'the stylesheet adds no visible text');

    ok(!is_dir($pack . '/art'), 'Nova brings no pictures');
    // The payment drawing follows the gateway's status: only "credited" is paid, and only these two are under way.
    $script = (string) file_get_contents($pack . '/script.js');
    ok(str_contains($script, "phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : ''"), 'the drawing never calls another status paid');
});
