<?php

declare(strict_types=1);

// Crimson: movement has levels, it stays dark, only its media parts speak of watching, and a payment's number of confirmations is only ever read from the page.
test('crimson: effects setting, reduced motion and accessible shell', function () {
    $pack = dirname(__DIR__, 2) . '/theme-packs/paywarr-crimson';
    // theme.php expects the installed Paywarr theme beside it, as tools/build-theme-packs.sh lays it out.
    $tmp = sys_get_temp_dir() . '/pw-crimson-' . getmypid();
    @mkdir("$tmp/paywarr-crimson", 0777, true);
    @symlink(dirname(__DIR__, 2) . '/themes/paywarr', "$tmp/paywarr");
    copy($pack . '/theme.php', "$tmp/paywarr-crimson/theme.php");
    $theme = require "$tmp/paywarr-crimson/theme.php";
    unlink("$tmp/paywarr-crimson/theme.php") && rmdir("$tmp/paywarr-crimson") && unlink("$tmp/paywarr") && rmdir($tmp);
    $field = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'crimson_effects'))[0] ?? null;
    ok($field !== null && $field['default'] === 'full' && array_keys($field['options']) === ['full', 'calm', 'off'], 'effects field offers full, calm and off');
    ok($field['validation'] === 'in:full,calm,off', 'effects field only accepts its options');

    $background = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'night-background'))[0]['validation'] ?? '';
    $rule = ((array) $background)[0];
    ok(str_starts_with($rule, 'regex:') && preg_match(substr($rule, 6), 'hsl(220, 8%, 7%)') === 1 && preg_match(substr($rule, 6), 'hsl(220, 8%, 41%)') === 0, 'the background field keeps Crimson dark');

    $shell = (string) file_get_contents($pack . '/views/layouts/shell.blade.php');
    ok(str_contains($shell, "\$pick('crimson_effects', ['full', 'calm', 'off'], 'full')") && str_contains($shell, 'return in_array($value, $allowed, true) ? $value : $default;'), 'shell never prints an unchecked effects value');
    ok(str_contains($shell, 'class="cr-skip" href="#main"') && str_contains($shell, 'id="main"'), 'skip link reaches the main content');

    $css = (string) file_get_contents($pack . '/appearance.css');
    ok(str_contains($css, '[data-cr-effects="off"]') && str_contains($css, '[data-cr-effects="calm"]'), 'both reduced effect levels are styled');
    // Every keyframe animation must sit inside a no-preference block, so reduced motion stops all of them.
    $outside = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    $outside = preg_replace('/@keyframes [\w-]+ \{(?:[^{}]|\{[^{}]*\})*\}/', '', (string) $outside);
    ok(preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $outside) === 0, 'no animation runs outside prefers-reduced-motion: no-preference');
    ok(!preg_match('/content:\s*"[A-Za-z]/', $css), 'the stylesheet adds no visible text');

    // The red is too dark to read as text (2.5 : 1), and extensions use the accent for some of theirs.
    foreach (['.wb-link', '.ps-badge-warn', '.ps-server', '.pr-views a[aria-current=page]', '[style*="color:hsl(var(--color-primary))"]'] as $part) {
        ok(preg_match('/^[^{}\n]*' . preg_quote($part, '/') . '[^{}]*\{ color: var\(--cr-text\) !important; \}/m', $css) === 1, $part . ' is not written in the accent');
    }
    ok(str_contains($css, '.cr-hero h1 .text-glow { color: inherit;'), 'nor is the shop\'s name in the headline of a shop with media servers');
    ok(!is_dir($pack . '/art'), 'Crimson brings no pictures');
    // The payment drawing follows the gateway's status and count: only "credited" is paid, and only these two are under way.
    $script = (string) file_get_contents($pack . '/script.js');
    ok(str_contains($script, "phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : ''"), 'the drawing never calls another status paid');
    ok(str_contains($script, 'need: known ? bar.max : 0, count: known ? Math.min(bar.value, bar.max) : 0'), "the gate's doors are the page's own numbers");

    $views = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pack . '/views', FilesystemIterator::SKIP_DOTS)) as $file) {
        $view = (string) file_get_contents((string) $file);
        // What a shop with media servers adds; the shared data is empty without them, and so are these.
        $views .= preg_match('#/views/(media/|components/(servers|running|ways-in|unit|frame|poster|bays|stops|progress-bar)\\.)#', (string) $file) ? '' : $view;
        ok(!preg_match('/\bconfirmations\b/i', $view), basename((string) $file) . ' says nothing about confirmations');
    }
    $views = preg_replace(['/\{\{--.*?--\}\}/s', '/^@php\(.*\)$/m'], '', $views);
    ok(!preg_match('/>[^<{@]*\b(watch(ing)?|movies?|films?|stream(s|ing)?|TV|screens?)\b/', $views), 'no view outside the media parts names a trade');
});
