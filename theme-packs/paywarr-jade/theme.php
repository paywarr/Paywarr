<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Jade';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Jade's own metal, light and movement. The shared "Moving light in the background" and the visitor's own device can switch the movement off.
$switch = fn (string $name, string $label, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'checkbox', 'group' => 'Metal and movement', 'default' => true, 'database_type' => 'boolean', 'description' => $description,
];
array_push(
    $theme['settings'],
    [
        'name' => 'jade_effects', 'label' => 'Movement', 'type' => 'select', 'group' => 'Metal and movement',
        'options' => ['full' => 'Full', 'calm' => 'Calm: short fades', 'off' => 'Off'],
        'default' => 'full', 'validation' => 'in:full,calm,off', 'description' => 'Every page works the same with it off.',
    ],
    [
        'name' => 'jade_metal', 'label' => 'Surface of the plates', 'type' => 'select', 'group' => 'Metal and movement',
        'options' => ['brushed' => 'Brushed metal', 'smooth' => 'Smooth', 'flat' => 'Flat: no metal, no depth'],
        'default' => 'brushed', 'validation' => 'in:brushed,smooth,flat', 'description' => 'The colors are the ones under Colors.',
    ],
    $switch('jade_seams', 'Light in the seams', 'A thin line of the accent color on what is chosen or pressed.'),
    $switch('jade_rim', 'Edges catch the light under the pointer', 'Only with a mouse, and only with full movement.'),
    $switch('jade_pages', 'Pages glide in', 'The large plate of a page grows out of the one before it.'),
    $switch('jade_finish', 'The lock opens when a payment is recorded', 'Once, on the payment page, and it can be skipped. The status itself is always shown.'),
);

// Graphite and silver. The accent is only ever a light in a seam.
$colors = [
    'night-primary' => 'hsl(233, 8%, 80%)',
    'night-secondary' => 'hsl(158, 64%, 52%)',
    'night-tertiary' => 'hsl(230, 9%, 88%)',
    'night-on-primary' => 'hsl(228, 10%, 10%)',
    'night-neutral' => 'hsl(233, 8%, 23%)',
    'night-base' => 'hsl(240, 3%, 94%)',
    'night-muted' => 'hsl(234, 6%, 69%)',
    'night-inverted' => 'hsl(228, 10%, 10%)',
    'night-background' => 'hsl(228, 10%, 10%)',
    'night-background-secondary' => 'hsl(231, 9%, 16%)',
    'night-chart-1' => 'hsl(168, 67%, 37%)',
    'night-chart-2' => 'hsl(236, 50%, 69%)',
    'night-chart-3' => 'hsl(20, 67%, 55%)',
    'night-chart-4' => 'hsl(207, 55%, 59%)',
];
$labels = [
    'night-primary' => 'Silver for links and focus',
    'night-secondary' => 'Accent (light in the seams, what runs, closed bolts)',
    'night-tertiary' => 'Polished silver (buttons, receipts, the chosen card)',
    'night-on-primary' => 'Text on polished silver',
    'night-neutral' => 'Raised parts and lines',
    'night-background-secondary' => 'Plates and panels',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
    $field['label'] = $labels[$field['name']] ?? $field['label'];
    // Metal needs a dark ground: a light page color is refused instead of turning Jade light.
    if (in_array($field['name'], ['night-background', 'night-background-secondary'], true)) {
        $field['validation'] = ['regex:/,\s*([0-2]?\d|30)(\.\d+)?%\s*\)$/'];
        $field['description'] = 'At most 30 % lightness: Jade is a dark design.';
    }
}
unset($field);
$theme['contrast'][] = ['night-on-primary', 'night-tertiary', 4.5];
$theme['parts']['button'] .= ', .jd-btn:not(.is-alt)';
$theme['parts']['card'] .= ', .jd-plate, .jd-blade';
$theme['space'] = ['--jd-gap' => 18, '--jd-pad' => 26];

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'top', 'tablet' => 'bottom', 'mobile' => 'bottom'],
    'own' => 'body .jd-tabs, body .jd-ways', 'reset' => 'body[data-paywarr-theme="paywarr-jade"].wh-v2:has(.jd-tabs) { --jd-deck: 0px !important; }'];

return $theme;
