<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Modern Commerce';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// White paper, ink and one green. A color saved in the admin wins over these.
$colors = [
    'night-primary' => 'hsl(160, 84%, 24%)',
    'night-secondary' => 'hsl(160, 60%, 26%)',
    'night-tertiary' => 'hsl(84, 60%, 80%)',
    'night-on-primary' => 'hsl(0, 0%, 100%)',
    'night-neutral' => 'hsl(150, 8%, 84%)',
    'night-base' => 'hsl(160, 25%, 9%)',
    'night-muted' => 'hsl(156, 8%, 36%)',
    'night-inverted' => 'hsl(0, 0%, 100%)',
    'night-background' => 'hsl(0, 0%, 100%)',
    'night-background-secondary' => 'hsl(140, 20%, 97%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .mc-button';
// The dashboard's lists have no frame here, so a line around cards leaves them alone.
$theme['parts']['card'] = str_replace('.hub-tile', '.hub-tile:not(.hub-detail)', $theme['parts']['card']) . ', .mc-sheet, .mc-case';

return $theme;
