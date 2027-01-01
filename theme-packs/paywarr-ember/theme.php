<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Ember';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Ember's own light and movement. The shared "Moving light in the background" and the visitor's own device can switch all of it off.
$switch = fn (string $name, string $label, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'checkbox', 'group' => 'Light and movement', 'default' => true, 'database_type' => 'boolean', 'description' => $description,
];
array_push(
    $theme['settings'],
    [
        'name' => 'ember_effects', 'label' => 'Movement', 'type' => 'select', 'group' => 'Light and movement',
        'options' => ['full' => 'Full', 'calm' => 'Calm: short and quiet', 'off' => 'Off'],
        'default' => 'full', 'validation' => 'in:full,calm,off', 'description' => 'Every page works the same with it off.',
    ],
    [
        'name' => 'ember_glow', 'label' => 'Amount of light behind the pages', 'type' => 'select', 'group' => 'Light and movement',
        'options' => ['none' => 'None', 'soft' => 'A little', 'warm' => 'Warm'],
        'default' => 'warm', 'validation' => 'in:none,soft,warm', 'description' => 'Its colors are the two metals under Colors.',
    ],
    $switch('ember_pointer', 'Cards catch the light of the pointer', 'Only with a mouse, and only with full movement.'),
    $switch('ember_pages', 'Pages slide in, and a subscription\'s mark follows to its page', ''),
    $switch('ember_payment', 'The payment\'s finish', 'The blocks meet and a pass is struck, once the server has recorded the payment. Off = the same pass, standing still.'),
);

// Warm charcoal. The first metal is what you can do or have chosen, the second what is under way.
$colors = [
    'night-primary' => 'hsl(34, 65%, 83%)',
    'night-secondary' => 'hsl(21, 52%, 61%)',
    'night-tertiary' => 'hsl(30, 7%, 65%)',
    'night-on-primary' => 'hsl(30, 36%, 11%)',
    'night-neutral' => 'hsl(25, 7%, 34%)',
    'night-base' => 'hsl(33, 39%, 95%)',
    'night-muted' => 'hsl(30, 13%, 76%)',
    'night-inverted' => 'hsl(30, 36%, 11%)',
    'night-background' => 'hsl(24, 7%, 14%)',
    'night-background-secondary' => 'hsl(22, 7%, 22%)',
    'night-chart-1' => 'hsl(33, 57%, 51%)',
    'night-chart-2' => 'hsl(219, 57%, 64%)',
    'night-chart-3' => 'hsl(164, 54%, 40%)',
    'night-chart-4' => 'hsl(290, 38%, 63%)',
];
$labels = [
    'night-primary' => 'Champagne (buttons, links, what is chosen)',
    'night-secondary' => 'Copper (progress, what is under way)',
    'night-tertiary' => 'Pewter (the first plan\'s metal)',
    'night-on-primary' => 'Text on the metals',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
    $field['label'] = $labels[$field['name']] ?? $field['label'];
    // Metal needs a dark ground to shine: a light page color is refused instead of turning Ember light.
    if (in_array($field['name'], ['night-background', 'night-background-secondary'], true)) {
        $field['validation'] = ['regex:/,\s*([0-3]?\d|40)(\.\d+)?%\s*\)$/'];
        $field['description'] = 'At most 40 % lightness: Ember is a dark design.';
    }
    if ($field['name'] === 'art_plans') {
        $field['options'] = ['films' => 'Their letter on metal', 'none' => 'Show no mark'];
    }
}
unset($field);

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .em-btn:not(.is-quiet)';
$theme['parts']['card'] .= ', .em-card';
$theme['space'] = ['--em-gap' => 16, '--em-pad' => 22];

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'collapsible', 'tablet' => 'collapsible', 'mobile' => 'bottom'],
    'own' => 'body .em-rail', 'reset' => '.em-shell.is-member { padding-inline-start: 0; padding-bottom: 0; }'];

return $theme;
