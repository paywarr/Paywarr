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
        'options' => ['full' => 'Full', 'calm' => 'Calm: slower, and cards stay still', 'off' => 'Off'],
        'default' => 'full', 'validation' => 'in:full,calm,off', 'description' => 'Every page works the same with it off.',
    ],
    [
        'name' => 'nova_warmth', 'label' => 'Amount of dawn light', 'type' => 'select', 'group' => 'Light and movement',
        'options' => ['none' => 'None', 'soft' => 'A little', 'warm' => 'Warm', 'strong' => 'A lot'],
        'default' => 'warm', 'validation' => 'in:none,soft,warm,strong', 'description' => 'Its color is the dawn light under Colors.',
    ],
    $switch('nova_light', 'Living light behind the pages', 'Takes the color of the picture on the page.'),
    $switch('nova_pages', 'Pictures move from page to page', 'The picture on a card becomes the picture on its page.'),
    $switch('nova_cards', 'Cards follow the pointer', 'Only with a mouse, and only with full movement.'),
    $switch('nova_drift', 'Large pictures drift slowly', ''),
);

// A warm evening blue. White is the main action, the primary color is what is chosen, linked or in focus.
$colors = [
    'night-primary' => 'hsl(218, 100%, 82%)',
    'night-secondary' => 'hsl(27, 100%, 82%)',
    'night-tertiary' => 'hsl(265, 45%, 78%)',
    'night-on-primary' => 'hsl(223, 42%, 18%)',
    'night-neutral' => 'hsl(220, 20%, 45%)',
    'night-base' => 'hsl(45, 22%, 96%)',
    'night-muted' => 'hsl(219, 38%, 91%)',
    'night-inverted' => 'hsl(223, 42%, 18%)',
    'night-background' => 'hsl(221, 34%, 27%)',
    'night-background-secondary' => 'hsl(221, 30%, 33%)',
];
$labels = [
    'night-primary' => 'Accent (links, focus, what is chosen)',
    'night-secondary' => 'Dawn light (light behind the pages, progress)',
    'night-on-primary' => 'Text on the light buttons',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
    $field['label'] = $labels[$field['name']] ?? $field['label'];
    // Words stand on pictures, so Nova stays an evening design: a light page color is refused instead of turning it light.
    if (in_array($field['name'], ['night-background', 'night-background-secondary'], true)) {
        $field['validation'] = ['regex:/,\s*([0-3]?\d|40)(\.\d+)?%\s*\)$/'];
        $field['description'] = 'At most 40 % lightness: Nova is a dark design.';
    }
}
unset($field);
// The light buttons: their text on the text color.
$theme['contrast'][] = ['night-on-primary', 'night-base', 4.5];

return $theme;
