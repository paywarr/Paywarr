<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Cinema';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// A dark auditorium with one warm light. A color saved in the admin wins over these.
$colors = [
    'night-primary' => 'hsl(16, 92%, 60%)',
    'night-secondary' => 'hsl(32, 90%, 62%)',
    'night-tertiary' => 'hsl(200, 25%, 45%)',
    'night-on-primary' => 'hsl(16, 60%, 7%)',
    'night-neutral' => 'hsl(24, 8%, 20%)',
    'night-base' => 'hsl(36, 30%, 95%)',
    'night-muted' => 'hsl(30, 8%, 70%)',
    'night-inverted' => 'hsl(20, 14%, 4%)',
    'night-background' => 'hsl(20, 14%, 4%)',
    'night-background-secondary' => 'hsl(22, 11%, 9%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .cn-button:not(.is-ghost)';
// The dashboard's lists have no frame here, so a line around cards leaves them alone.
$theme['parts']['card'] = str_replace('.hub-tile', '.hub-tile:not(.hub-detail)', $theme['parts']['card']) . ', .cn-poster';

return $theme;
