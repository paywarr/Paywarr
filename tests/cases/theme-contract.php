<?php

/** The views of a design, without their comments. */
function designViews(string $pack): array
{
    $views = [];
    $root = dirname(__DIR__, 2) . "/theme-packs/$pack/views/";
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $views[substr($file->getPathname(), strlen($root), -strlen('.blade.php'))] = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file->getPathname()));
    }

    return $views;
}

test('designs: each one that follows the contract has its own version of every page, with all its parts', function () {
    $root = dirname(__DIR__, 2);
    $contract = require "$root/theme-packs/contract.php";
    foreach ($contract['views'] as $view => $parts) {
        ok(is_file("$root/themes/paywarr/views/$view.blade.php") || is_file("$root/theme-packs/common/views/$view.blade.php"), "$view: a design without it falls back");
        foreach ($parts as $part) {
            if (preg_match("/^@include\\('(parts\\.[a-z.]+)'\\)$/", $part, $m)) {
                ok(is_file("$root/themes/paywarr/views/" . str_replace('.', '/', $m[1]) . '.blade.php'), "$m[1] exists");
            }
        }
    }
    $seen = [];
    foreach (glob("$root/theme-packs/paywarr-*", GLOB_ONLYDIR) as $path) {
        $pack = basename($path);
        $views = designViews($pack);
        foreach ($views as $view => $code) {
            $allowed = in_array($view, ['auth/login', 'auth/register'], true) ? str_replace('wire:submit', '', $code) : $code;
            ok(!preg_match($contract['forbidden'], $allowed, $found), "$pack/$view arranges only: " . ($found[0] ?? ''));
            ok(in_array($view, ['auth/login', 'auth/register'], true) || !str_contains($code, 'wire:submit'), "$pack/$view: forms are shared parts");
            preg_match_all("/@include\\('([a-z.-]+)'/", $code, $includes);
            foreach ($includes[1] as $include) {
                $file = str_replace('.', '/', $include);
                ok(isset($views[$file]) || is_file("$root/themes/paywarr/views/$file.blade.php") || is_file("$root/theme-packs/common/views/$file.blade.php"), "$pack/$view includes $include");
            }
        }
        // The views are read from the source, not through theme.php: that needs the installed Paywarr theme next to it.
        if (!preg_match("/\\['contract'\\] = (\\d+);/", (string) file_get_contents("$path/theme.php"), $version)) {
            continue;
        }
        same($contract['version'], (int) $version[1], "$pack: a known version of the contract");
        foreach ($contract['views'] as $view => $parts) {
            ok(isset($views[$view]), "$pack has its own $view");
            foreach ($parts as $part) {
                ok(str_contains($views[$view], $part), "$pack/$view keeps $part");
            }
            if (!str_starts_with($view, 'layouts/') && !str_starts_with($view, 'components/navigation') && !str_starts_with($view, 'dashboard/')) {
                ok(preg_match('/^\s*(@(props|php)\(.*\)\s*\n\s*)*<[a-z]/', $views[$view]) === 1, "$pack/$view starts with an element, for Livewire");
            }
            if (!str_contains($view, 'components/')) {
                ok(!str_contains($views[$view], 'paywarr-theme::') || str_contains($views[$view], "require base_path('themes/paywarr/data/"), "$pack/$view loads the shared texts it uses");
            }
            $shape = (string) preg_replace('/class="[^"]*"|\s+/', '', $views[$view]);
            ok(!isset($seen[$view][$shape]), "$pack/$view is not " . ($seen[$view][$shape] ?? '') . "'s with other class names");
            $seen[$view][$shape] = $pack;
        }
    }
});

/** Paymenter's helpers, from this test's values. */
if (!function_exists('config')) {
    function config($key, $default = null)
    {
        return $key === 'settings.theme' ? 'paywarr' : $default;
    }
}
if (!function_exists('base_path')) {
    function base_path($path = '')
    {
        return dirname(__DIR__, 2) . "/$path";
    }
}
if (!function_exists('theme')) {
    function theme($key, $default = null)
    {
        return $GLOBALS['__theme'][$key] ?? $default;
    }
}

test('designs: light or dark follows the background color', function () {
    $scheme = require dirname(__DIR__, 2) . '/themes/paywarr/data/scheme.php';
    $was = $GLOBALS['__theme'] ?? [];
    foreach (['hsl(220, 15%, 8%)' => false, 'hsl(40, 20%, 97%)' => true, '40 20% 97%' => true, '' => false, 'red' => false] as $color => $light) {
        $GLOBALS['__theme'] = ['night-background' => $color];
        same($light, $scheme(), "background \"$color\"");
    }
    $GLOBALS['__theme'] = [];
    same('hsl(213, 85%, 65%)', (require dirname(__DIR__, 2) . '/themes/paywarr/data/color.php')('night-primary'), 'nothing saved: the default in the design\'s theme.php');
    $GLOBALS['__theme'] = $was;
});

test('designs: the layout, menu and picture fields are in every design, and each has a value it accepts', function () {
    $root = dirname(__DIR__, 2);
    $own = array_column((require "$root/themes/paywarr/theme.php")['settings'], 'name');
    $fields = array_column(require "$root/themes/paywarr/data/design-fields.php", null, 'name');
    same([], array_intersect($own, array_keys($fields)), 'no field twice');
    foreach ($fields as $name => $field) {
        if ($field['type'] === 'select' && empty($field['multiple'])) {
            ok(isset($field['options'][$field['default']]), "$name: its default is an option");
        }
        if ($field['type'] === 'file') {
            same(['image/jpeg', 'image/png', 'image/webp'], $field['accept'], "$name: pictures without scripts only");
        }
    }
    foreach (glob("$root/theme-packs/paywarr-*/theme.php") as $file) {
        ok(str_contains((string) file_get_contents($file), '/data/design-fields.php'), basename(dirname($file)) . ' has the shared fields');
    }
    $was = $GLOBALS['__theme'] ?? [];
    $chosen = require "$root/themes/paywarr/data/chosen.php";
    foreach ([[['b', 'a'], ['b', 'a']], ['["b","a"]', ['b', 'a']], ['', []], [null, []], ['not json', []]] as [$saved, $wanted]) {
        $GLOBALS['__theme'] = ['home_blocks' => $saved];
        same($wanted, $chosen('home_blocks'), 'chosen: ' . json_encode($saved));
    }
    $GLOBALS['__theme'] = $was;
});

test('designs: a script only moves and lights what is there, and pictures and fonts are in the pack', function () {
    $root = dirname(__DIR__, 2);
    foreach (glob("$root/theme-packs/paywarr-*", GLOB_ONLYDIR) as $path) {
        $pack = basename($path);
        if (is_file("$path/script.js")) {
            $code = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents("$path/script.js"));
            ok(!preg_match('#fetch\(|XMLHttpRequest|WebSocket|sendBeacon|EventSource|importScripts|\bimport\b|\beval\(|new Function|innerHTML|outerHTML|insertAdjacentHTML|document\.(write|cookie)|\$wire|Livewire\.|\.submit\(|\.click\(|\.value\s*=|https?:#', $code, $found), "$pack: script.js only shows: " . ($found[0] ?? ''));
            ok(str_contains($code, 'livewire:navigating') && str_contains($code, 'livewire:navigated'), "$pack: script.js follows wire:navigate");
            ok(str_contains($code, 'prefers-reduced-motion'), "$pack: script.js obeys less motion");
        }
        preg_match_all('#url\(["\']?(?!data:|%)([^)"\']+)#', (string) file_get_contents("$path/appearance.css"), $files);
        foreach ($files[1] as $file) {
            ok(is_file("$path/fonts/$file") || is_file("$path/art/$file"), "$pack: $file is in the pack");
        }
    }
});

test('designs: what they share knows none of them, and a design with a script leans on no other design', function () {
    $root = dirname(__DIR__, 2);
    $read = function (string $path): string {
        $text = '';
        foreach (is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) : [new SplFileInfo($path)] as $file) {
            if (in_array($file->getExtension(), ['php', 'js', 'css', 'sh'], true)) $text .= file_get_contents($file->getPathname());
        }
        return $text;
    };
    $shared = $read("$root/themes/paywarr") . $read("$root/theme-packs/common") . $read("$root/tools/build-theme-packs.sh");
    $packs = glob("$root/theme-packs/paywarr-*", GLOB_ONLYDIR);
    foreach ($packs as $path) {
        if (!is_file("$path/script.js")) continue;
        $name = basename($path);
        // The design's own prefix, from the shell its script looks for.
        ok(preg_match("#'\.([a-z]+)-shell'#", (string) file_get_contents("$path/script.js"), $own) === 1, "$name: script.js finds its own shell");
        $mine = "#$name|(?<![\w-])(data-)?{$own[1]}-[a-z]#";
        ok(!preg_match($mine, $shared, $found), "$name: the shared theme does not know it: " . ($found[0] ?? ''));
        foreach ($packs as $other) {
            if ($other !== $path) ok(!preg_match($mine, $read($other), $found), basename($other) . " uses nothing of $name: " . ($found[0] ?? ''));
        }
    }
});

test('designs: every choice in the look fields changes the page, on its own page only, and nothing else is printed', function () {
    $root = dirname(__DIR__, 2);
    $theme = require "$root/themes/paywarr/theme.php";
    $look = require "$root/themes/paywarr/data/look.php";
    $css = function (array $values, string $page = 'shop') use ($look): string {
        $GLOBALS['__theme'] = $values;

        return $look($page)['css'];
    };
    $was = $GLOBALS['__theme'] ?? [];
    $own = $css([]);
    foreach (require "$root/themes/paywarr/data/look-fields.php" as $field) {
        if ($field['type'] !== 'select') continue;
        same('design', $field['default'], $field['name'] . ' starts as the design\'s own');
        same('in:' . implode(',', array_keys($field['options'])), $field['validation'], $field['name'] . ' accepts its options only');
        ok(isset($field['page']) || ($field['part'] ?? null) === null || isset($theme['parts'][$field['part']]), $field['name'] . ': the part is known');
        $with = $field['name'] === 'background_strength' ? ['background_gradient' => 'top'] : [];
        $seen = [$css($with, $field['page'] ?? 'shop')];
        foreach (array_diff(array_keys($field['options']), ['design']) as $option) {
            $printed = $css([$field['name'] => (string) $option] + $with, $field['page'] ?? 'shop');
            ok(!in_array($printed, $seen, true), "{$field['name']}: $option has a style");
            $seen[] = $printed;
        }
        same($seen[0], $css([$field['name'] => '</style><script>'] + $with, $field['page'] ?? 'shop'), $field['name'] . ': another value prints nothing');
        if (isset($field['page'])) {
            same($own, $css([$field['name'] => 'small', str_replace('_heading', '_width', $field['name']) => 'narrow'], 'tickets'), $field['name'] . ' leaves the other pages alone');
        }
    }
    $GLOBALS['__theme'] = ['background_gradient' => 'top', 'page_checkout_background' => 'plain'];
    ok($look('checkout')['background'] && str_contains($look('checkout')['css'], '--pw-background: none'), 'a page\'s own background comes first');
    ok(str_contains($look('home')['css'], 'radial-gradient'), 'and the others keep the general one');
    $GLOBALS['__theme'] = [];
    ok(!$look('home')['background'], 'nothing chosen: the design\'s own background');
    foreach (glob("$root/theme-packs/paywarr-*/theme.php") as $file) {
        $code = (string) file_get_contents($file);
        ok(str_contains($code, "['parts']['button']") && str_contains($code, "['parts']['card']"), basename(dirname($file)) . ' says what its buttons and cards are called');
    }
    $GLOBALS['__theme'] = $was;
});
