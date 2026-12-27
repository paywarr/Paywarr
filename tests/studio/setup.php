<?php

// What the editor is opened with, for its own tests: the real contract, and a shop that has everything.
chdir(dirname(__DIR__, 2));
require 'themes/paywarr/data/studio/Layout.php';

use Paywarr\Studio\Layout;

if (!function_exists('__')) {
    function __(string $text, array $values = []): string
    {
        return strtr($text, array_combine(array_map(static fn ($key) => ":$key", array_keys($values)), $values) ?: []);
    }
}
if (!function_exists('report')) {
    function report(Throwable $error): void
    {
    }
}
$base = ['accent' => '#3355cc', 'onAccent' => '#ffffff', 'background' => '#101318', 'surface' => '#181c24', 'ink' => '#f2f4f8', 'muted' => '#9aa3b5', 'line' => '#2b3140', 'radius' => 12];
$document = Layout::blank('paywarr-default');
$document['pages']['dashboard']['regions']['main'] = [
    ['id' => 'one', 'type' => 'core.banner', 'version' => 1, 'props' => ['text' => 'First']],
    ['id' => 'two', 'type' => 'core.columns', 'version' => 1, 'children' => [['id' => 'inner', 'type' => 'core.text', 'version' => 1, 'props' => ['title' => 'Inner']]]],
    ['id' => 'three', 'type' => 'shop.invoices', 'version' => 1],
];
$contract = Layout::contract('paywarr-default');
foreach ($contract['capabilities'] as &$capability) {
    $capability['has'] = true;
}
echo json_encode([
    'parents' => ['paywarr-default' => ['name' => 'Paywarr Default', 'base' => $base, 'dark' => $base, 'menu' => null], 'paywarr-nova' => ['name' => 'Nova', 'base' => $base, 'dark' => null, 'menu' => null]],
    'copies' => new stdClass, 'document' => $document, 'live' => $document, 'version' => 1, 'liveAt' => 1, 'savedAt' => null, 'broken' => false, 'season' => null,
    'may' => ['publish' => true, 'restore' => true, 'import' => true], 'active' => true, 'design' => 'paywarr-default', 'designs' => ['paywarr-default' => 'Paywarr Default', 'paywarr-nova' => 'Nova'], 'user' => 1, 'shop' => 'Test shop',
] + $contract);
