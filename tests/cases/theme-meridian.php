<?php

declare(strict_types=1);

// Meridian: decoration is configurable, motion is optional and no customer text is hardcoded in the CSS.
test('meridian: effects setting, reduced motion and accessible shell', function () {
    $pack = dirname(__DIR__, 2) . '/theme-packs/paywarr-meridian';
    // theme.php expects the installed Paywarr theme beside it, as tools/build-theme-packs.sh lays it out.
    $tmp = sys_get_temp_dir() . '/pw-meridian-' . getmypid();
    @mkdir("$tmp/paywarr-meridian", 0777, true);
    @symlink(dirname(__DIR__, 2) . '/themes/paywarr', "$tmp/paywarr");
    copy($pack . '/theme.php', "$tmp/paywarr-meridian/theme.php");
    $theme = require "$tmp/paywarr-meridian/theme.php";
    unlink("$tmp/paywarr-meridian/theme.php") && rmdir("$tmp/paywarr-meridian") && unlink("$tmp/paywarr") && rmdir($tmp);
    $field = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'meridian_effects'))[0] ?? null;
    ok($field !== null && $field['default'] === 'full' && array_keys($field['options']) === ['full', 'calm', 'off'], 'effects field offers full, calm and off');
    ok($field['validation'] === 'in:full,calm,off', 'effects field only accepts its options');

    $shell = (string) file_get_contents($pack . '/views/layouts/shell.blade.php');
    ok(str_contains($shell, "in_array(theme('meridian_effects', 'full'), ['full', 'calm', 'off'], true)"), 'shell never prints an unchecked effects value');
    ok(str_contains($shell, 'class="mr-skip" href="#main"') && str_contains($shell, 'id="main"'), 'skip link reaches the main content');

    $css = (string) file_get_contents($pack . '/appearance.css');
    ok(str_contains($css, '[data-mr-effects="off"]') && str_contains($css, '[data-mr-effects="calm"]'), 'both reduced effect levels are styled');
    // Every keyframe animation must sit inside a no-preference block, so reduced motion stops all of them.
    $outside = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    $outside = preg_replace('/@keyframes [\w-]+ \{(?:[^{}]|\{[^{}]*\})*\}/', '', (string) $outside);
    ok(preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $outside) === 0, 'no animation runs outside prefers-reduced-motion: no-preference');
    ok(!preg_match('/content:\s*"[A-Za-z]/', $css), 'the stylesheet adds no visible text');
});
