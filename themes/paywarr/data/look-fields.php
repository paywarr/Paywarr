<?php

// The look every design can change: text, buttons, cards, movement, background, logo, and each page for itself.
// themes/paywarr/theme.php adds these; layouts/shape.blade.php prints them. "design" is always the design's own look.
// What a button or a card is called in a design's HTML is under "parts" in its theme.php.
// In a function of its own: theme.php is required from many places, and none of these variables may reach them.
return (static function (): array {
    $choice = fn (string $name, string $label, string $group, array $options, string $description = '', array $more = []) => [
        'name' => $name, 'label' => $label, 'type' => 'select', 'group' => $group, 'options' => ['design' => 'The design\'s own'] + $options, 'default' => 'design',
        'validation' => 'in:design,' . implode(',', array_keys($options)), 'description' => $description,
    ] + $more;
    $gradients = ['top' => 'Light from above', 'corner' => 'Light in two corners', 'side' => 'From side to side'];

    $fields = [
        $choice('shape_headline', 'Headline on the front page and dashboard', 'Text', ['sans' => 'Plain and bold', 'display' => 'Space Grotesk', 'serif' => 'Serif'], '', ['part' => 'headline']),
        $choice('headline_size', 'Size of that headline', 'Text', ['small' => 'Smaller', 'large' => 'Larger'], '', ['part' => 'headline']),
        $choice('text_font', 'Typeface of everything else', 'Text', ['sans' => 'The device\'s own', 'display' => 'Space Grotesk', 'serif' => 'Serif']),
        $choice('text_size', 'Size of the text', 'Text', ['small' => 'Smaller', 'large' => 'Larger', 'larger' => 'Much larger'], 'The space around the text follows it.'),

        $choice('button_shape', 'Corners of buttons', 'Buttons', ['square' => 'Square', 'rounded' => 'Rounded', 'pill' => 'Round ends'], '', ['part' => 'button']),
        $choice('button_fill', 'Main buttons', 'Buttons', ['solid' => 'One color', 'gradient' => 'Gradient from Primary to Secondary', 'outline' => 'Outline only'], 'The colors are under Colors.', ['part' => 'button']),
        $choice('button_size', 'Size of buttons', 'Buttons', ['large' => 'Larger', 'wide' => 'Wider'], '', ['part' => 'button']),

        $choice('shape_corners', 'Corners of cards and panels', 'Cards', ['square' => 'Square', 'small' => 'Slightly rounded', 'medium' => 'Rounded', 'large' => 'Very rounded'], '', ['part' => 'card']),
        $choice('shape_spacing', 'Space in and between cards', 'Cards', ['compact' => 'Compact', 'roomy' => 'Roomy'], 'On the dashboard\'s membership cards, and on every card in the designs that allow it.', ['part' => 'card']),
        $choice('card_shadow', 'Shadow under cards', 'Cards', ['none' => 'None', 'soft' => 'Soft', 'deep' => 'Deep'], '', ['part' => 'card']),
        $choice('card_border', 'Line around cards', 'Cards', ['none' => 'None', 'thin' => 'Thin', 'accent' => 'In the accent color'], '', ['part' => 'card']),

        $choice('hover_effect', 'When the pointer is over a subscription or a card that is a link', 'Movement', ['none' => 'Nothing', 'lift' => 'It rises', 'glow' => 'It lights up'], '', ['part' => 'product']),
        $choice('transition_speed', 'Transitions', 'Movement', ['none' => 'None', 'quick' => 'Quick', 'slow' => 'Slow'], 'Visitors who ask their device for less motion get none.'),

        $choice('background_gradient', 'Gradient behind every page', 'Background', $gradients, 'From Primary and Secondary under Colors. A picture behind the pages comes first.'),
        $choice('background_strength', 'Strength of the gradient', 'Background', ['soft' => 'Soft', 'strong' => 'Strong']),

        $choice('logo_size', 'Size of the logo', 'Logo', ['small' => 'Smaller', 'large' => 'Larger', 'larger' => 'Much larger'], 'The logo itself is under Settings → General, or below for this design only.', ['part' => 'logo']),
        [
            'name' => 'art_logo', 'label' => 'Another logo in this design', 'type' => 'file', 'group' => 'Logo', 'required' => false, 'default' => null,
            'accept' => ['image/jpeg', 'image/png', 'image/webp'], 'visibility' => 'public', 'preserve_filenames' => false, 'part' => 'logo',
            'description' => 'JPG, PNG or WebP. Empty = the shop\'s logo.',
        ],
    ];

    // Each page for itself. "page" is what layouts/app.blade.php prints as data-pw-page.
    foreach (['home', 'dashboard', 'shop', 'services', 'invoices', 'checkout'] as $page) {
        array_push(
            $fields,
            $choice("page_{$page}_width", 'Width of this page', 'Page', ['narrow' => 'Narrow', 'wide' => 'Wide', 'full' => 'The whole screen'], '', ['page' => $page]),
            $choice("page_{$page}_background", 'Background of this page', 'Page', ['plain' => 'Only the background color'] + $gradients, '', ['page' => $page]),
            $choice("page_{$page}_heading", 'Size of this page\'s heading', 'Page', ['small' => 'Smaller', 'large' => 'Larger'], '', ['page' => $page, 'part' => 'heading']),
        );
    }
    $fields[array_search('background_strength', array_column($fields, 'name'), true)]['options']['design'] = 'Medium';

    return $fields;
})();
