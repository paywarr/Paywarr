<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Nova';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Nova's own light and movement. The shared "Moving light in the background" and the visitor's own device can switch all of it off.
$switch = fn (string $name, string $label, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'checkbox', 'group' => 'Light and movement', 'default' => true, 'database_type' => 'boolean', 'description' => $description,
];
array_push(
    $theme['settings'],
    [
        'name' => 'nova_effects', 'label' => 'Movement', 'type' => 'select', 'group' => 'Light and movement',
        'options' => ['full' => 'Full', 'calm' => 'Calm: short, and the light stands still', 'off' => 'Off'],
        'default' => 'full', 'validation' => 'in:full,calm,off', 'description' => 'Every page works the same with it off.',
    ],
    [
        'name' => 'nova_warmth', 'label' => 'Amount of northern light', 'type' => 'select', 'group' => 'Light and movement',
        'options' => ['none' => 'None', 'soft' => 'A little', 'warm' => 'Normal', 'strong' => 'A lot'],
        'default' => 'warm', 'validation' => 'in:none,soft,warm,strong', 'description' => 'Its colors are the first two under Colors.',
    ],
    $switch('nova_light', 'The northern light moves behind the pages', 'Slowly, and only with full movement.'),
    $switch('nova_pages', 'Pages open from the side', 'A line of light crosses the page, forwards or back.'),
    $switch('nova_cards', 'Panels catch the light under the pointer', 'Only with a mouse, and only with full movement.'),
    $switch('nova_drift', 'The strands of light move', 'On the chosen subscription and a payment under way.'),
);

// Slate and ice. White is the next step, ice blue is what is chosen or in focus, turquoise is what runs.
$colors = [
    'night-primary' => 'hsl(195, 88%, 80%)',
    'night-secondary' => 'hsl(168, 62%, 70%)',
    'night-tertiary' => 'hsl(222, 78%, 80%)',
    'night-on-primary' => 'hsl(209, 45%, 14%)',
    'night-neutral' => 'hsl(208, 20%, 46%)',
    'night-base' => 'hsl(204, 42%, 97%)',
    'night-muted' => 'hsl(206, 34%, 86%)',
    'night-inverted' => 'hsl(209, 45%, 14%)',
    'night-background' => 'hsl(211, 44%, 15%)',
    'night-background-secondary' => 'hsl(207, 38%, 28%)',
    'night-chart-1' => 'hsl(197, 53%, 51%)',
    'night-chart-2' => 'hsl(20, 68%, 58%)',
    'night-chart-3' => 'hsl(160, 49%, 44%)',
    'night-chart-4' => 'hsl(263, 55%, 70%)',
];
$labels = [
    'night-primary' => 'Ice blue (links, focus, what is chosen, northern light)',
    'night-secondary' => 'Turquoise (time that is paid for, progress, northern light)',
    'night-on-primary' => 'Text on the light buttons',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
    $field['label'] = $labels[$field['name']] ?? $field['label'];
    // Light needs a dark ground: a light page color is refused instead of turning Nova light.
    if (in_array($field['name'], ['night-background', 'night-background-secondary'], true)) {
        $field['validation'] = ['regex:/,\s*([0-3]?\d|40)(\.\d+)?%\s*\)$/'];
        $field['description'] = 'At most 40 % lightness: Nova is a dark design.';
    }
}
unset($field);
// The light buttons: their text on the text color.
$theme['contrast'][] = ['night-on-primary', 'night-base', 4.5];

// What its buttons and cards are called.
$theme['parts']['button'] .= ', .nv-btn:not(.is-quiet)';
$theme['parts']['card'] .= ', .nv-pane';
$theme['space'] = ['--nv-gap' => 18, '--nv-pad' => 26];

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'dock', 'tablet' => 'dock', 'mobile' => 'bottom'],
    'own' => 'body .nv-deck', 'reset' => 'body[data-paywarr-theme="paywarr-nova"].wh-v2:has(.nv-deck) { --nv-deck: 0px !important; }'];

return $theme;
