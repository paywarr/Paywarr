<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Stream';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// A streaming service at night: deep blue-black and one lime light. A color saved in the admin wins over these.
$colors = [
    'night-primary' => 'hsl(74, 82%, 62%)',
    'night-secondary' => 'hsl(196, 70%, 60%)',
    'night-tertiary' => 'hsl(262, 45%, 62%)',
    'night-on-primary' => 'hsl(222, 40%, 6%)',
    'night-neutral' => 'hsl(220, 14%, 22%)',
    'night-base' => 'hsl(210, 25%, 96%)',
    'night-muted' => 'hsl(218, 12%, 66%)',
    'night-inverted' => 'hsl(222, 32%, 5%)',
    'night-background' => 'hsl(222, 32%, 5%)',
    'night-background-secondary' => 'hsl(221, 24%, 9%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

return $theme;
