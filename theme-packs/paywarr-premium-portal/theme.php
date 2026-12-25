<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Premium Portal';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Deep green with brass. A color saved in the admin wins over these.
$colors = [
    'night-primary' => 'hsl(41, 58%, 63%)',
    'night-secondary' => 'hsl(35, 45%, 60%)',
    'night-tertiary' => 'hsl(160, 22%, 42%)',
    'night-on-primary' => 'hsl(164, 40%, 8%)',
    'night-neutral' => 'hsl(162, 16%, 22%)',
    'night-base' => 'hsl(44, 30%, 93%)',
    'night-muted' => 'hsl(150, 9%, 70%)',
    'night-inverted' => 'hsl(164, 34%, 7%)',
    'night-background' => 'hsl(164, 34%, 7%)',
    'night-background-secondary' => 'hsl(163, 26%, 11%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .pp-button:not(.is-quiet)';
// The dashboard's lists have no frame here, so a line around cards leaves them alone.
$theme['parts']['card'] = str_replace('.hub-tile', '.hub-tile:not(.hub-detail)', $theme['parts']['card']) . ', .pp-sheet';

return $theme;
