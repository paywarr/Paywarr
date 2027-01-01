<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Meridian';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');
// Meridian's own decoration: the eclipse rings, lighting and grain. Motion itself follows the shared motion setting.
$theme['settings'][] = [
    'name' => 'meridian_effects', 'label' => 'Light and eclipse effects', 'type' => 'select', 'group' => 'Layout',
    'options' => ['full' => 'Full: eclipse, lighting and grain', 'calm' => 'Calm: lighting only', 'off' => 'Off: plain surfaces'],
    'default' => 'full', 'validation' => 'in:full,calm,off', 'description' => 'Decoration only. Every page works the same with it off.',
];

// Graphite with a champagne accent. A color saved in the admin wins over these;
// a light background turns the design light.
$colors = [
    'night-primary' => 'hsl(40, 62%, 70%)',
    'night-secondary' => 'hsl(168, 38%, 62%)',
    'night-tertiary' => 'hsl(220, 14%, 46%)',
    'night-on-primary' => 'hsl(225, 24%, 8%)',
    'night-neutral' => 'hsl(222, 14%, 20%)',
    'night-base' => 'hsl(220, 20%, 94%)',
    'night-muted' => 'hsl(220, 10%, 66%)',
    'night-inverted' => 'hsl(225, 22%, 6%)',
    'night-background' => 'hsl(225, 22%, 6%)',
    'night-background-secondary' => 'hsl(224, 18%, 9%)',
    'night-chart-1' => 'hsl(40, 60%, 45%)',
    'night-chart-2' => 'hsl(229, 70%, 67%)',
    'night-chart-3' => 'hsl(168, 67%, 37%)',
    'night-chart-4' => 'hsl(292, 39%, 59%)',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .mr-button:not(.is-quiet, .is-ghost)';
// The dashboard's lists have no frame here, so a line around cards leaves them alone.
$theme['parts']['card'] = str_replace('.hub-tile', '.hub-tile:not(.hub-detail)', $theme['parts']['card']) . ', .mr-panel, .mr-sheet';

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'sidebar', 'tablet' => 'bottom', 'mobile' => 'bottom'],
    'own' => 'body .mr-side, body .mr-dock', 'reset' => '.is-member .mr-top, .is-member .mr-stage { margin-inline-start: 0; } .is-member.mr-shell { padding-bottom: 0; } .is-member .mr-top .mr-top-brand { display: block; }'];

return $theme;
