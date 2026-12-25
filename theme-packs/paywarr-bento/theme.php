<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Bento';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Light, with cobalt and sun. A color saved in the admin wins over these.
$colors = [
    'night-primary' => 'hsl(223, 84%, 45%)',
    'night-secondary' => 'hsl(205, 85%, 36%)',
    'night-tertiary' => 'hsl(45, 96%, 62%)',
    'night-on-primary' => 'hsl(0, 0%, 100%)',
    'night-neutral' => 'hsl(218, 24%, 85%)',
    'night-base' => 'hsl(222, 40%, 14%)',
    'night-muted' => 'hsl(220, 16%, 38%)',
    'night-inverted' => 'hsl(0, 0%, 100%)',
    'night-background' => 'hsl(216, 32%, 94%)',
    'night-background-secondary' => 'hsl(0, 0%, 100%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .bn-button:not(.is-white, .is-ink)';
$theme['parts']['card'] .= ', .bn-tile';
$theme['space'] = ['--bn-gap' => 16];

return $theme;
