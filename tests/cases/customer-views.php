<?php

/** Paywarr's own customer pages are drawn in one place, so a design can bring its own (docs/theme-contract.md). */

test('customer views: every page has a shared view, is in the contract, and no page goes around them', function () {
    $root = dirname(__DIR__, 2);
    $code = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/extensions/Servers/Paywarr", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.php') && !str_ends_with($file->getFilename(), '.blade.php') && $file->getFilename() !== 'CustomerPage.php') {
            $php = php_strip_whitespace($file->getPathname());
            ok(!str_contains($php, "'layouts.app'"), $file->getFilename() . ' draws its page through CustomerPage');
            $code .= $php;
        }
    }
    $contract = file_get_contents("$root/docs/theme-contract.md");
    preg_match_all("/CustomerPage::show\('([a-z-]+)'(?:(?!CustomerPage::show).)*?(?:'wizarr::([a-z.-]+)'\)|\]\))/s", $code, $pages, PREG_SET_ORDER);
    same(substr_count($code, 'CustomerPage::show('), count($pages), 'every call is read');
    ok(count($pages) > 25, 'the pages are found: ' . count($pages));
    foreach ($pages as $page) {
        $view = str_replace('.', '/', ($page[2] ?? '') ?: 'customer.' . $page[1]);
        ok(is_file("$root/extensions/Servers/Paywarr/resources/views/$view.blade.php"), $page[1] . ': the shared view ' . $view);
        ok(str_contains($contract, '`' . $page[1] . '`'), $page[1] . ': in the contract');
    }
});

test('customer views: every form that posts has its token', function () {
    foreach (glob(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/resources/views/customer/*.blade.php') as $file) {
        $view = file_get_contents($file);
        same(preg_match_all('/<form method="post"/i', $view), preg_match_all('/<form method="post"[^>]*>\s*@csrf/i', $view), basename($file));
    }
});

test('customer views: the look of help, pause, invite and friend pass is in the stylesheet', function () {
    $own = dirname(__DIR__, 2) . '/extensions/Servers/Paywarr';
    $css = file_get_contents("$own/resources/customer.css");
    $code = implode('', array_map(fn ($name) => file_get_contents("$own/Concerns/$name.php"), ['Help', 'Loyalty', 'FriendPass']));
    preg_match_all('/\bpw-c-[a-z-]+/', $code, $used);
    ok(count(array_unique($used[0])) > 12, 'the classes are found');
    foreach (array_unique($used[0]) as $class) {
        ok((bool) preg_match('/\.' . $class . '(?![a-z-])/', $css), "$class has a rule");
    }
    same(0, preg_match('/<(?:form|label|h2|section|details)[^>]* style=/', $code), 'not written in the page again');
});
