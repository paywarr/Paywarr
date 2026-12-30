<?php

declare(strict_types=1);

// Ember: movement has levels, it stays dark, its text is readable on the metals and a payment is only drawn from the page.
test('ember: effects setting, reduced motion and accessible shell', function () {
    $pack = dirname(__DIR__, 2) . '/theme-packs/paywarr-ember';
    // theme.php expects the installed Paywarr theme beside it, as tools/build-theme-packs.sh lays it out.
    $tmp = sys_get_temp_dir() . '/pw-ember-' . getmypid();
    @mkdir("$tmp/paywarr-ember", 0777, true);
    @symlink(dirname(__DIR__, 2) . '/themes/paywarr', "$tmp/paywarr");
    copy($pack . '/theme.php', "$tmp/paywarr-ember/theme.php");
    $theme = require "$tmp/paywarr-ember/theme.php";
    unlink("$tmp/paywarr-ember/theme.php") && rmdir("$tmp/paywarr-ember") && unlink("$tmp/paywarr") && rmdir($tmp);
    $field = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'ember_effects'))[0] ?? null;
    ok($field !== null && $field['default'] === 'full' && array_keys($field['options']) === ['full', 'calm', 'off'], 'effects field offers full, calm and off');
    ok($field['validation'] === 'in:full,calm,off', 'effects field only accepts its options');

    $background = array_values(array_filter($theme['settings'], fn ($f) => ($f['name'] ?? '') === 'night-background'))[0]['validation'] ?? '';
    $rule = ((array) $background)[0];
    ok(str_starts_with($rule, 'regex:') && preg_match(substr($rule, 6), 'hsl(24, 7%, 14%)') === 1 && preg_match(substr($rule, 6), 'hsl(24, 7%, 92%)') === 0, 'the background field keeps Ember dark');

    $shell = (string) file_get_contents($pack . '/views/layouts/shell.blade.php');
    ok(str_contains($shell, "in_array(theme('ember_effects', 'full'), ['full', 'calm', 'off'], true)"), 'shell never prints an unchecked effects value');
    ok(str_contains($shell, 'class="em-skip" href="#main"') && str_contains($shell, 'id="main"'), 'skip link reaches the main content');

    $css = (string) file_get_contents($pack . '/appearance.css');
    ok(str_contains($css, '[data-em-effects="off"]') && str_contains($css, '[data-em-effects="calm"]'), 'both reduced effect levels are styled');
    // Every keyframe animation must sit inside a no-preference block, so reduced motion stops all of them.
    $outside = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    $outside = preg_replace('/@keyframes [\w-]+ \{(?:[^{}]|\{[^{}]*\})*\}/', '', (string) $outside);
    ok(preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $outside) === 0, 'no animation runs outside prefers-reduced-motion: no-preference');
    ok(str_contains($css, '@media (scripting: none) { body.wh-v2[x-cloak] { display: block !important; }'), 'the pages can be read without JavaScript');
    ok(!preg_match('/content:\s*"[A-Za-z]/', $css), 'the stylesheet adds no visible text');

    $script = (string) file_get_contents($pack . '/script.js');
    ok(str_contains($script, "phase === 'credited' ? 'paid'") && substr_count($script, 'data-phase') === 2, 'only the recorded payment on the page finishes the drawing');
    ok(!preg_match('/setTimeout\([^;]*(draw|count)\(/', $script), 'no confirmation is counted by a clock');

    // A shop without media plans gets neutral questions, and Ember's own views never speak of watching, but for those only a shop with media servers sees.
    ok(str_contains((string) file_get_contents($pack . '/views/home.blade.php'), '$types ? $faq :'), 'the questions follow what the shop sells');
    $neutral = json_encode(require dirname(__DIR__, 2) . '/themes/paywarr/lang/en/overview.php');
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pack . '/views', FilesystemIterator::SKIP_DOTS)) as $file) if (!str_contains($file->getPathname(), '/views/media/')) $neutral .= preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file->getPathname()));
    ok(!preg_match('/\b(watch(ing)?|movies?|films?|shows?|stream(s|ing)?|TV|screens?)\b(?!["\'\]=-])/', $neutral, $word), 'no word of one trade: ' . ($word[0] ?? ''));
});
