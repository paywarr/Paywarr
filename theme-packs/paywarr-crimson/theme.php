<?php

$theme = require dirname(__DIR__) . '/paywarr/theme.php';
$theme['name'] = 'Crimson';
$theme['contract'] = 1;
$theme['settings'] = array_merge($theme['settings'], require dirname(__DIR__) . '/paywarr/data/design-fields.php');

// Crimson's own depth, light and movement. The shared "Moving light in the background" and the visitor's own device can switch the movement off.
$pick = fn (string $name, string $label, array $options, string $default, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'select', 'group' => 'Light and movement', 'options' => $options,
    'default' => $default, 'validation' => 'in:' . implode(',', array_keys($options)), 'description' => $description,
];
$switch = fn (string $name, string $label, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'checkbox', 'group' => 'Light and movement', 'default' => true, 'database_type' => 'boolean', 'description' => $description,
];
array_push(
    $theme['settings'],
    $pick('crimson_effects', 'Movement', ['full' => 'Full: the pulse', 'calm' => 'Calm: short fades', 'off' => 'Off'], 'full', 'Every page works the same with it off.'),
    $pick('crimson_depth', 'Depth', ['slabs' => 'Layers of slabs', 'single' => 'One layer', 'flat' => 'Flat'], 'slabs', 'How far panels stand out from the page.'),
    $pick('crimson_light', 'Strength of the light', ['none' => 'None', 'soft' => 'Soft', 'normal' => 'Normal', 'strong' => 'Strong'], 'normal', 'The pale light on the slabs. The accent is not changed.'),
    $pick('crimson_width', 'Width of headings', ['narrow' => 'Narrow', 'normal' => 'Normal', 'wide' => 'Wide'], 'normal', 'For the design\'s own font.'),
    $switch('crimson_pointer', 'Edges catch the light under the pointer', 'Only with a mouse, and only with full movement.'),
    $switch('crimson_pages', 'Pages come forward', 'A page comes a little closer when it opens.'),
    $switch('crimson_unlock', 'The gate opens when a payment is recorded', 'Once, on the payment page, and it can be skipped. The status itself is always shown.'),
);

// Graphite and white. The accent is what is under way, never a surface.
$colors = [
    'night-primary' => 'hsl(0, 74%, 42%)',
    'night-secondary' => 'hsl(0, 74%, 42%)',
    'night-tertiary' => 'hsl(220, 7%, 75%)',
    'night-on-primary' => 'hsl(0, 0%, 100%)',
    'night-neutral' => 'hsl(220, 6%, 20%)',
    'night-base' => 'hsl(0, 0%, 98%)',
    'night-muted' => 'hsl(222, 7%, 74%)',
    'night-inverted' => 'hsl(220, 8%, 7%)',
    'night-background' => 'hsl(220, 8%, 7%)',
    'night-background-secondary' => 'hsl(225, 7%, 11%)',
    'night-chart-1' => 'hsl(2, 66%, 55%)',
    'night-chart-2' => 'hsl(221, 61%, 61%)',
    'night-chart-3' => 'hsl(168, 67%, 37%)',
    'night-chart-4' => 'hsl(42, 72%, 42%)',
];
$labels = [
    'night-primary' => 'Accent (main button, what is chosen, what is under way)',
    'night-secondary' => 'Second accent for parts from extensions',
    'night-tertiary' => 'Silver details',
    'night-neutral' => 'Edges and lines',
    'night-background-secondary' => 'Panels',
];
foreach ($theme['settings'] as &$field) {
    $field['default'] = $colors[$field['name']] ?? $field['default'];
    $field['label'] = $labels[$field['name']] ?? $field['label'];
    // The light needs a dark ground: a light page color is refused instead of turning Crimson light.
    if (in_array($field['name'], ['night-background', 'night-background-secondary'], true)) {
        $field['validation'] = ['regex:/,\s*([0-2]?\d|30)(\.\d+)?%\s*\)$/'];
        $field['description'] = 'At most 30 % lightness: Crimson is a dark design.';
    }
}
unset($field);
// The accent is a light and a surface here, never text: links and focus are white.
$theme['contrast'] = array_values(array_filter($theme['contrast'], fn (array $pair) => $pair[0] !== 'night-primary'));
$theme['parts']['button'] .= ', .cr-btn';
$theme['parts']['card'] .= ', .cr-pane';
$theme['space'] = ['--cr-gap' => 20, '--cr-pad' => 26];

// The member's own menu, and what it holds in place: gone on the screens where Theme Studio's owner chose another kind. "shape": which of Studio's kinds it looks like, for the preview.
$theme['menu'] = ['shape' => ['desktop' => 'top', 'tablet' => 'bottom', 'mobile' => 'bottom'],
    'own' => 'body .cr-tabs, .cr-member .cr-top .cr-words, .cr-member .cr-head', 'reset' => 'body[data-paywarr-theme="paywarr-crimson"].wh-v2:has(.cr-tabs) { --cr-dock: 0px !important; }'];

return $theme;
