<?php

declare(strict_types=1);

use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Others\PaywarrConsole\Shell;

require_once dirname(__DIR__, 2) . '/extensions/Others/PaywarrConsole/Map.php';
require_once dirname(__DIR__, 2) . '/extensions/Others/PaywarrConsole/Shell.php';

test('admin console: every admin page has one place, or a stated reason', function () {
    $root = dirname(__DIR__, 2) . '/extensions/';
    $placed = [];
    foreach (Map::GOALS as $goal => [$label, $icon, $sections]) {
        ok($label !== '' && str_starts_with($icon, 'ri-'), "$goal has a name and an icon");
        foreach ($sections as $pages) {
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

test('admin console: access stays with the pages, and nothing is folded', function () {
    $dir = dirname(__DIR__, 2) . '/extensions/Others/PaywarrConsole/';
    foreach (glob($dir . 'Admin/Pages/*.php') as $file) {
        $code = (string) file_get_contents($file);
        ok(str_contains($code, 'function canAccess(): bool') || str_contains($code, 'extends Settings'), basename($file) . ' says who may open it');
    }
    $directory = (string) file_get_contents($dir . 'Directory.php');
    ok(substr_count($directory, 'abort_unless(') === 3, 'testing and switching an integration ask for permission each time');
    foreach ([...glob($dir . 'resources/views/*.blade.php'), ...glob($dir . 'resources/views/parts/*.blade.php')] as $view) {
        ok(!str_contains((string) file_get_contents($view), '<details'), basename($view) . ' shows everything open');
    }
    $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/paywarr-console/console.css');
    $still = preg_replace('/@media \(prefers-reduced-motion: no-preference\) \{(?:[^{}]|\{[^{}]*\})*\}/', '', $css);
    ok(!preg_match('/(?<![\w-])animation\s*+:\s*+(?!none)/', (string) $still), 'nothing moves for people who asked for less motion');
});
