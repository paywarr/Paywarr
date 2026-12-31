<?php

declare(strict_types=1);

use Paymenter\Extensions\Others\PaywarrConsole\Board;
use Paymenter\Extensions\Others\PaywarrConsole\Columns;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\Guide;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Others\PaywarrConsole\Shell;
use Paymenter\Extensions\Others\PaywarrConsole\Words;
use Paymenter\Extensions\Servers\Paywarr\Admin\OptionVariables;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\ProductKinds;

foreach (['Columns', 'Map', 'Shell', 'Guide', 'Board', 'Queue', 'Directory', 'Words'] as $class) {
    require_once dirname(__DIR__, 2) . "/extensions/Others/PaywarrConsole/$class.php";
}

function consoleDir(): string
{
    return dirname(__DIR__, 2) . '/extensions/Others/PaywarrConsole/';
}

test('admin console: every admin page has one place, or a stated reason', function () {
    $root = dirname(__DIR__, 2) . '/extensions/';
    $placed = [];
    same(['today', 'customers', 'sales', 'money', 'media', 'communication', 'experience', 'insights', 'settings', 'system'], array_keys(Map::GOALS), 'ten areas');
    foreach (Map::GOALS as $goal => [$label, $icon, $sections]) {
        ok($label !== '' && str_starts_with($icon, 'ri-'), "$goal has a name and an icon");
        foreach ($sections as $item => $pages) {
            ok($item !== '' && $pages !== [], "$goal: a menu item has a name and a page");
            foreach ($pages as $class => $entry) {
                ok(!isset($placed[$class]), "$class is in one place only");
                ok(count($entry) === 2, "$class has a label and search words");
                $placed[$class] = true;
            }
        }
    }
    $known = $placed + Map::ELSEWHERE;
    // Paywarr's own pages, from the files.
    foreach (['Servers/Paywarr', 'Others/PaywarrStats', 'Others/PaywarrSeasons', 'Others/PaywarrThemeStudio', 'Others/PaywarrConsole'] as $extension) {
        foreach (glob("$root$extension/Admin/Pages/*.php") as $file) {
            $class = 'Paymenter\\Extensions\\' . str_replace('/', '\\', $extension) . '\\Admin\\Pages\\' . basename($file, '.php');
            ok(isset($known[$class]), "$class can be found in the console");
        }
    }
    // Paymenter's, as its panel lists them (1.5.9 and 1.6.1).
    foreach (['AdjustmentNoteResource', 'ApiResource', 'Audits\\AuditResource', 'CategoryResource', 'ConfigOptionResource', 'CouponResource', 'CurrencyResource', 'CustomPropertyResource', 'EmailLogResource',
        'ErrorLogResource', 'ExtensionResource', 'FailedJobResource', 'GatewayResource', 'HttpLogResource', 'InvoiceResource', 'InvoiceTransactions\\InvoiceTransactionResource', 'NotificationTemplateResource', 'OauthClientResource',
        'OrderResource', 'ProductResource', 'RoleResource', 'ServerResource', 'ServiceCancellationResource', 'ServiceResource', 'TaxRateResource', 'TicketResource', 'UserResource'] as $resource) {
        ok(isset($placed['App\\Admin\\Resources\\' . $resource]), "$resource can be found in the console");
    }
    foreach (['CronStats', 'Dashboard', 'Extension', 'Settings', 'Updates'] as $page) {
        ok(isset($known['App\\Admin\\Pages\\' . $page]), "$page can be found in the console");
    }
});

test('admin console: one Email templates group opens Paywarr mail, native templates and branding', function () {
    $groups = Map::GOALS['communication'][2];
    $pages = array_map(fn (string $class) => substr($class, strrpos($class, '\\') + 1), array_keys($groups['Email templates']));
    same(['PaywarrMails', 'NotificationTemplateResource', 'PaywarrMailDesign'], $pages, 'existing template and design pages share one section');
});

test('admin console: the menu takes its sizes and colors from the tokens', function () {
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/paywarr-console/console.css');
    preg_match_all('/^\.c-tabs\b.*$/m', $css, $rules);
    ok(count($rules[0]) > 4, 'the tabs have rules');
    foreach ($rules[0] as $rule) {
        ok(!preg_match('/#[0-9a-f]{3,8}\b|rgb|font-size: ?\d|border-radius: ?\d|transition: [^;]*\d+m?s/i', $rule), "from tokens only: $rule");
    }
    foreach (['font-size: (?:12|13|14|16|18|20|24|30)px', 'border-radius: (?:24|99)px[;}]'] as $written) {
        ok(!preg_match("/$written/", $css), "$written has a token");
    }
    preg_match_all('/var\((--(?:c-t\d|c-r-l|c-round|n-rail|n-places|n-nav[a-z-]*))\)/', $css, $used);
    foreach (array_unique($used[1]) as $token) {
        ok(str_contains($css, "$token: "), "$token has a value");
    }
});

test('admin console: access stays with the pages, and nothing is folded', function () {
    foreach (glob(consoleDir() . 'Admin/Pages/*.php') as $file) {
        $code = (string) file_get_contents($file);
        ok(str_contains($code, 'function canAccess(): bool') || str_contains($code, 'extends Settings'), basename($file) . ' says who may open it');
    }
    $directory = (string) file_get_contents(consoleDir() . 'Directory.php');
    foreach (['test' => 3, 'toggle' => 2, 'duplicate' => 1, 'makeDefault' => 1] as $does => $kinds) {
        preg_match("/public static function $does\\(.*?\\n    \\}\\n/s", $directory, $code);
        same($kinds, substr_count($code[0] ?? '', 'abort_unless('), "$does asks for permission each time, for every kind of integration");
    }
    ok(!preg_match('/\'(sonarr|radarr|seerr|tracearr|tautulli)\'/', $directory . file_get_contents(consoleDir() . 'Admin/Pages/Connection.php')), 'integrations come from their list, so another extension\'s gets the same page');
    foreach (consoleViews() as $view) {
        ok(!str_contains((string) file_get_contents($view), '<details'), basename($view) . ' shows everything open');
    }
    foreach (Guide::THINGS as $thing => [$create, $edit, , $steps]) {
        foreach (array_filter([$create, $edit]) as $page) {
            $name = substr((string) strrchr($page, '\\'), 1);
            $code = (string) @file_get_contents(consoleDir() . "Guided/$name.php");
            ok(str_contains($code, "use $page as Page;") && str_contains($code, 'extends Page'), "$thing: $name is still Paymenter's page");
        }
        $fields = array_merge(...array_column(array_values($steps), 3));
        same(count($fields), count(array_unique($fields)), "$thing: each field is asked for once");
    }
    ok(!preg_match('/function (create|save|handleRecord\w+|mutateFormData\w+|authorizeAccess)\(/', (string) file_get_contents(consoleDir() . 'Guided/Guided.php')), 'the flow never saves or authorizes by itself');
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/paywarr-console/console.css');
    $still = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    ok(!preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $still), 'nothing moves for people who asked for less motion');
});

test('admin console: a dashboard can only name parts, in sizes that fit', function () {
    same([['w' => 'money', 's' => 12], ['w' => 'queue', 's' => 4]], Board::items([['w' => 'money', 's' => 99], ['w' => 'queue', 's' => 1], ['w' => 'money', 's' => 6], ['w' => 'App\\Evil', 's' => 6], 'x', ['s' => 3]]), 'unknown, doubled and broken parts are left out');
    same([], Board::items('text'), 'not a list');
    same([['w' => 'widget:0123456789', 's' => 5]], Board::items([['w' => 'widget:0123456789', 's' => 5]]), 'a module\'s widget is kept by its number');
    foreach (Board::STARTS as $name => $parts) {
        foreach ($parts as [$part, $size]) {
            ok(isset(Board::PARTS[$part]) && $size >= Board::PARTS[$part][3] && $size <= 12, "$name: $part fits");
            ok(is_file(consoleDir() . "resources/views/parts/board/$part.blade.php"), "$part has a view");
        }
    }
    same('My board', Board::name("  My <b>board</b> \n"), 'a name is plain text');
    foreach (['', str_repeat('a', 41), null] as $bad) {
        $refused = false;
        try {
            Board::name($bad);
        } catch (InvalidArgumentException) {
            $refused = true;
        }
        ok($refused, 'a name of ' . strlen((string) $bad) . ' characters is refused');
    }
    foreach (['#a1b2c3' => true, 'hsl(20 50% 50%)' => true, 'red;}body{display:none' => false, 'url(x)' => false] as $color => $safe) {
        same($safe, Shell::color($color) !== null, "color $color");
    }
});

/** @return list<string> */
function consoleViews(): array
{
    $views = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(consoleDir() . 'resources', FilesystemIterator::SKIP_DOTS)) as $file) {
        $views[] = $file->getPathname();
    }

    return $views;
}

test('admin console: every text is in Danish too', function () {
    $texts = [];
    $files = [...consoleViews(), ...glob(consoleDir() . '*.php'), ...glob(consoleDir() . '*/*.php'), ...glob(consoleDir() . 'Admin/Pages/*.php')];
    array_push($files, dirname(consoleDir(), 2) . '/Servers/Paywarr/resources/views/admin/ready.blade.php', dirname(consoleDir(), 2) . '/Servers/Paywarr/Admin/Standing.php', dirname(consoleDir(), 2) . '/Servers/Paywarr/Admin/Pages/PaywarrChecks.php', dirname(consoleDir(), 2) . '/Servers/Paywarr/Admin/StatsConnections.php', dirname(consoleDir(), 2) . '/Servers/Paywarr/Admin/Pages/PaywarrPlex.php');
    foreach (array_unique($files) as $file) {
        preg_match_all("/(?:__|trans_choice)\\(\\(?(?:string\\) )?'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $found);
        array_push($texts, ...array_map('stripslashes', $found[1]));
    }
    // The tables whose words are translated where they are shown.
    $standing = \Paymenter\Extensions\Servers\Paywarr\Admin\Standing::class;
    foreach ((new ReflectionClassConstant($standing, 'PARTS'))->getValue() as [, $name, $fine]) {
        array_push($texts, $name, $fine);
    }
    array_push($texts, ...array_column($standing::WORDS, 0), ...array_values($standing::AREAS), ...array_values(Queue::WHEN), ...array_values(Queue::KINDS));
    foreach (Map::GOALS as [$label, , $sections]) {
        array_push($texts, $label, ...array_keys($sections), ...array_filter(array_merge(...array_map(fn ($pages) => array_column($pages, 0), array_values($sections)))));
    }
    array_push($texts, ...array_values(Columns::WHY));
    foreach (Guide::THINGS as [, , $heading, $steps]) {
        array_push($texts, $heading, ...array_keys($steps), ...array_column($steps, 1));
    }
    array_push($texts, ...array_column(Board::PARTS, 0), ...array_column(Board::PARTS, 1), ...array_keys(Board::STARTS), ...array_values(Directory::GROUPS));
    $about = (new ReflectionClass(Directory::class));
    array_push($texts, ...array_column($about->getConstant('KNOWN'), 2));
    foreach (Connections::types() as $type) {
        array_push($texts, $type['name'], $type['about']);
    }
    // What a test of a connection or a media server answers, and the words of the guided pages.
    foreach (['Connections', 'MediaServers', 'Admin/Probes', 'Admin/MailServer', 'StaffGateways'] as $class) {
        preg_match_all("/(?:'text' => |[a-z]Exception\\(|=> |\\? |: )'((?:[^'\\\\]|\\\\.)* (?:[^'\\\\]|\\\\.)*\\.)'/", (string) file_get_contents(dirname(consoleDir(), 2) . "/Servers/Paywarr/$class.php"), $found);
        ok(count($found[1]) > ($class === 'StaffGateways' ? 0 : 3), "$class has answers");
        array_push($texts, ...array_map('stripslashes', $found[1]));
    }
    foreach ([...glob(consoleDir() . 'Guided/*.php'), consoleDir() . 'Quick.php', consoleDir() . 'Admin/Pages/Connection.php', consoleDir() . 'Admin/Pages/Catalog.php'] as $file) {
        $code = (string) file_get_contents($file);
        preg_match_all("/(?:label|helperText|placeholder|hint)\\((?:\\\$field, |[^()']*\\? )?'((?:[^'\\\\]|\\\\.)*)'/", $code, $labels);
        preg_match_all("/^ +'([A-Z][^']*)' => \\['ri-[a-z0-9-]+', '([^']+)'/m", $code, $steps);
        array_push($texts, ...array_map('stripslashes', $labels[1]), ...$steps[1], ...$steps[2]);
    }
    $ready = (string) file_get_contents(dirname(consoleDir(), 2) . '/Servers/Paywarr/Admin/Standing.php');
    preg_match_all("/\\\$add\\('([^']+)'.*?(?:, '([A-Z][^']*\\.)'.*)?\\);/", $ready, $found);
    ok(count($found[1]) === 6, 'six steps to a sale');
    array_push($texts, ...$found[1], ...array_filter($found[2]));
    // What a product is, what its settings mean and what an option can control.
    foreach (ProductKinds::ALL as $kind) {
        array_push($texts, $kind['name'], $kind['about'], $kind['plan'][0]);
    }
    preg_match_all("/(?:=> |\? |: )'([A-Z][^']*)'/", (string) file_get_contents(consoleDir() . 'Explain.php'), $explained);
    array_push($texts, ...$explained[1]);
    foreach (OptionVariables::all() as $variable) {
        array_push($texts, $variable['label'], $variable['name'] ?? $variable['label'], $variable['about'], ...array_values($variable['names'] ?? []));
    }
    preg_match_all("/'[a-z]+' => '([^']+)'/", (string) preg_replace('/^.*const SEGMENTS = \[|\];.*$/s', '', (string) file_get_contents(consoleDir() . 'Admin/Pages/Customers.php')), $found);
    array_push($texts, ...$found[1]);
    foreach (array_keys(Words::LANGUAGES) as $language) {
        if ($language === 'en') {
            continue;
        }
        $lines = json_decode((string) file_get_contents(consoleDir() . "lang/$language.json"), true, 8, JSON_THROW_ON_ERROR);
        $missing = array_values(array_filter(array_unique($texts), fn ($text) => !isset($lines[$text]) && !str_contains($text, '::') && preg_match('/[a-z]{2}/', $text) && !in_array($text, ['Paymenter', 'Plex', 'Jellyfin', 'Emby', 'extra_backups'], true)));
        same([], $missing, "$language has every text");
        foreach ($lines as $from => $to) {
            preg_match_all('/:[a-z]+/', $from, $a);
            preg_match_all('/:[a-z]+/', $to, $b);
            same([], array_diff(array_unique($b[0]), $a[0]), "\"$from\" fills in the same things");
            same(substr_count($from, '#'), substr_count($to, '#'), "\"$from\" has a place for the same numbers and names");
        }
    }
});

test('What staff and customers read does not name Wizarr', function () {
    $root = dirname(__DIR__, 2);
    $seen = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/extensions", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getPathname(), '.json')) {
            foreach (json_decode((string) file_get_contents($file->getPathname()), true) ?: [] as $key => $text) {
                if (is_string($text) && str_contains("$key $text", 'Wizarr')) {
                    $seen[] = $key;
                }
            }
        } elseif ($file->getExtension() === 'php') {
            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                // A sentence, not the name of a class or a file.
                if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true) && preg_match('/Wizarr\b(?!\.php|\\\\)/', $token[1]) && !str_contains($token[1], 'settings moved from')) {
                    $seen[] = basename($file->getPathname()) . ':' . $token[2] . ' ' . substr($token[1], 0, 80);
                }
            }
        }
    }
    same([], $seen, 'Wizarr is named');
});

test('A clock or a date made from a timestamp is in the shop\'s time zone', function () {
    $seen = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/extensions', FilesystemIterator::SKIP_DOTS)) as $file) {
        // Carbon reads a timestamp as UTC unless told otherwise. "5 minutes ago" is the same everywhere.
        if ($file->getExtension() === 'php' && preg_match_all('/createFromTimestamp\((?:[^(),]|\((?:[^()]|\([^()]*\))*\))+\)(?!->(?:diffForHumans|timezone|setTimezone)\b).{0,60}/', (string) file_get_contents($file->getPathname()), $found)) {
            array_push($seen, ...array_map(fn (string $one) => $file->getBasename() . ': ' . $one, $found[0]));
        }
    }
    same([], $seen, 'shown in UTC');
});
