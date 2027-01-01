<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Paywarr Default';
$theme['contract'] = 1;
// Light and dark: night-* are the colors in light, dark-* the same in dark.
$theme['modes'] = true;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

$dayColors = [
    'night-primary' => 'hsl(229, 69%, 50%)',
    'night-secondary' => 'hsl(213, 9%, 37%)',
    'night-tertiary' => 'hsl(214, 14%, 58%)',
    'night-on-primary' => 'hsl(0, 0%, 100%)',
    'night-neutral' => 'hsl(214, 13%, 84%)',
    'night-base' => 'hsl(214, 17%, 11%)',
    'night-muted' => 'hsl(213, 9%, 36%)',
    'night-inverted' => 'hsl(0, 0%, 100%)',
    'night-background' => 'hsl(214, 20%, 94%)',
    'night-background-secondary' => 'hsl(210, 33%, 99%)',
    'night-chart-1' => 'hsl(228, 69%, 50%)',
    'night-chart-2' => 'hsl(20, 67%, 49%)',
    'night-chart-3' => 'hsl(168, 76%, 30%)',
    'night-chart-4' => 'hsl(40, 83%, 38%)',
];
$nightColors = [
    'dark-primary' => '',
    'dark-secondary' => 'hsl(213, 8%, 69%)',
    'dark-tertiary' => 'hsl(214, 10%, 46%)',
    'dark-on-primary' => 'hsl(220, 25%, 10%)',
    'dark-neutral' => 'hsl(214, 12%, 21%)',
    'dark-base' => 'hsl(214, 14%, 95%)',
    'dark-muted' => 'hsl(213, 8%, 69%)',
    'dark-inverted' => 'hsl(215, 13%, 7%)',
    'dark-background' => 'hsl(215, 13%, 7%)',
    'dark-background-secondary' => 'hsl(214, 14%, 11%)',
    'dark-chart-1' => 'hsl(229, 70%, 67%)',
    'dark-chart-2' => 'hsl(20, 67%, 55%)',
    'dark-chart-3' => 'hsl(168, 67%, 37%)',
    'dark-chart-4' => 'hsl(42, 72%, 42%)',
];
$darkFields = [];
foreach ($theme['settings'] as &$field) {
    if (!isset($dayColors[$field['name']])) {
        continue;
    }
    $color = substr($field['name'], 6);
    $field['default'] = $dayColors[$field['name']];
    $darkFields[] = ['name' => "dark-$color", 'label' => $field['label'] . ', in dark', 'default' => $nightColors["dark-$color"], 'group' => 'Dark colors']
        + ($color === 'primary' ? ['required' => false, 'description' => 'Empty = the accent above, made light enough to read.'] : []) + $field;
}
unset($field);
array_push($theme['settings'], ...$darkFields, ...[
    [
        'name' => 'mode', 'label' => 'Light or dark', 'type' => 'select', 'group' => 'Layout',
        'options' => ['device' => 'As the visitor\'s device', 'light' => 'Light', 'dark' => 'Dark'], 'default' => 'device', 'validation' => 'in:device,light,dark',
    ],
    ['name' => 'mode_visitor', 'label' => 'Visitors can switch between light and dark', 'type' => 'checkbox', 'group' => 'Layout', 'default' => true, 'database_type' => 'boolean', 'description' => 'Their choice is kept on their own device.'],
    [
        'name' => 'side', 'label' => 'Member menu on a computer', 'type' => 'select', 'group' => 'Menu',
        'options' => ['names' => 'Icons and names', 'icons' => 'Icons only'], 'default' => 'names', 'validation' => 'in:names,icons', 'description' => 'On a tablet it is icons, on a phone a bar at the bottom.',
    ],
    [
        'name' => 'home_parts', 'page' => 'dashboard', 'sections' => true, 'keep' => ['calendar'], 'needs' => ['dashboard_layout' => 'design'], 'label' => 'Member\'s Home: parts, in this order', 'type' => 'select', 'group' => 'Dashboard', 'multiple' => true,
        'options' => ['calendar' => 'Subscriptions on a calendar', 'continue' => 'Go on watching', 'servers' => 'Servers and what plays now', 'activity' => 'Requests and the last 30 days', 'titles' => 'New, popular and coming titles', 'account' => 'Invoices and support', 'more' => 'Invitations, gifts and challenges'],
        'default' => [], 'database_type' => 'array', 'description' => 'Empty = all of them. A part you leave out is hidden, except the calendar. A part with nothing in it is not shown.',
    ],
    [
        'name' => 'film_back', 'page' => 'dashboard', 'label' => 'Film picture behind "Go on watching"', 'type' => 'select', 'group' => 'Media servers',
        'options' => ['clear' => 'Clear', 'soft' => 'Soft', 'none' => 'None'], 'default' => 'clear', 'validation' => 'in:clear,soft,none',
    ],
    [
        'name' => 'movement', 'label' => 'Movement', 'type' => 'select', 'group' => 'Movement',
        'options' => ['full' => 'Full', 'calm' => 'Calm: only what answers a click', 'off' => 'Off'], 'default' => 'full', 'validation' => 'in:full,calm,off',
        'description' => 'Visitors who ask their device for less motion get none.',
    ],
]);
// This design has no light that wanders behind the pages: "Movement" is its one switch.
$theme['settings'] = array_values(array_filter($theme['settings'], fn (array $field): bool => $field['name'] !== 'motion'));

// The accent is made readable when it is used (data/readable.php), so only the other colors can be chosen wrong.
$theme['contrast'] = [];
foreach (['night', 'dark'] as $set) {
    foreach (['base', 'muted'] as $text) {
        array_push($theme['contrast'], ["$set-$text", "$set-background", 4.5], ["$set-$text", "$set-background-secondary", 4.5]);
    }
}

$theme['parts']['button'] .= ', .pd-btn.is-main';
$theme['parts']['card'] = str_replace('.hub-tile', '.hub-tile:not(.hub-detail)', $theme['parts']['card']) . ', .pd-card';
$theme['space'] = ['--pd-g' => 20, '--pd-p' => 24];

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'sidebar', 'tablet' => 'collapsible', 'mobile' => 'bottom'],
    'own' => 'body .pd-side, body .pd-dock', 'reset' => '.is-member.pd-shell { padding-inline-start: 0; padding-bottom: 0; } .is-member .pd-top .pd-top-brand { display: block; } body .is-member .pd-tools button[aria-label][x-ref="menuToggle"] { position: relative; inset: auto; width: 44px; height: 44px; }'];

return $theme;
