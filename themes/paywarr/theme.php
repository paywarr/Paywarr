<?php

/*
 * Paywarr - a dark Paymenter theme with a graphite and blue look.
 *
 * Built on top of Paymenter's default theme: every page that is not in
 * views/ here comes from themes/default, so Paymenter updates keep working.
 * The default pages get the Paywarr theme's look from css/app.css.
 *
 * Colours are HSL. The admin colour pickers save them as "hsl(h, s%, l%)".
 */

return [
    'name' => 'Paywarr Theme',
    'author' => 'Paywarr',
    'url' => 'https://github.com/Lolles1911/Paywarr',

    'settings' => [
        // --- Front page -----------------------------------------------------
        [
            'name' => 'hero_badge',
            'label' => 'Front page: small label above the headline',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'hero_title',
            'label' => 'Front page: headline',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = "Welcome to <shop name>" in the visitor\'s language. The shop\'s name gets the accent gradient.',
        ],
        [
            'name' => 'home_page_text',
            'label' => 'Front page: text under the headline (Markdown)',
            'type' => 'markdown',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'hero_button',
            'label' => 'Front page: button text',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'show_steps',
            'label' => 'Front page: show "How to get started"',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
        ],
        [
            'name' => 'motion',
            'label' => 'Moving light in the background',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
            'description' => 'The slowly moving light behind the pages. Always off for visitors who ask their device for less motion.',
        ],

        // --- Shape ("design": the design's own; layouts/shape.blade.php) -----
        [
            'name' => 'shape_corners',
            'label' => 'Corners of cards and panels',
            'type' => 'select',
            'group' => 'Shape',
            'options' => ['design' => 'The design\'s own', 'square' => 'Square', 'small' => 'Slightly rounded', 'medium' => 'Rounded', 'large' => 'Very rounded'],
            'default' => 'design',
            'validation' => 'in:design,square,small,medium,large',
        ],
        [
            'name' => 'shape_spacing',
            'label' => 'Space in and between the dashboard\'s membership cards',
            'type' => 'select',
            'group' => 'Shape',
            'options' => ['design' => 'The design\'s own', 'compact' => 'Compact', 'roomy' => 'Roomy'],
            'default' => 'design',
            'validation' => 'in:design,compact,roomy',
        ],
        [
            'name' => 'shape_headline',
            'label' => 'Headline on the front page and dashboard',
            'type' => 'select',
            'group' => 'Shape',
            'options' => ['design' => 'The design\'s own', 'sans' => 'Plain and bold', 'display' => 'Space Grotesk', 'serif' => 'Serif'],
            'default' => 'design',
            'validation' => 'in:design,sans,display,serif',
        ],

        // --- Dashboard (dashboard/arranged.blade.php) ----------------------
        [
            'name' => 'dashboard_layout',
            'label' => 'Dashboard layout',
            'type' => 'select',
            'group' => 'Dashboard',
            'options' => ['design' => 'The design\'s own', 'single' => 'One column', 'rail' => 'Membership with a side column', 'board' => 'Two columns of cards'],
            'default' => 'design',
            'validation' => 'in:design,single,rail,board',
        ],
        [
            'name' => 'dashboard_blocks',
            'label' => 'Dashboard parts, in this order',
            'type' => 'select',
            'group' => 'Dashboard',
            'multiple' => true,
            'options' => ['summary' => 'Account numbers', 'membership' => 'Membership and extensions', 'subscriptions' => 'My subscriptions', 'invoices' => 'Unpaid invoices', 'tickets' => 'Open tickets'],
            'default' => [],
            'database_type' => 'array',
            'description' => 'For every layout but the design\'s own. Empty = all of them. A part you leave out is hidden, except "Membership and extensions": customers need its notices.',
        ],

        // --- Same options as the default theme -----------------------------
        [
            'name' => 'direct_checkout',
            'label' => 'Direct Checkout',
            'type' => 'checkbox',
            'default' => false,
            'database_type' => 'boolean',
            'description' => 'Don\'t show the product overview page, go directly to the checkout page',
        ],
        [
            'name' => 'small_images',
            'label' => 'Small Images',
            'type' => 'checkbox',
            'default' => false,
            'database_type' => 'boolean',
            'description' => 'Show small images in the product overview page',
        ],
        [
            'name' => 'show_category_description',
            'label' => 'Show Category Description',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
            'description' => 'Show the category description in the product overview page/homepage',
        ],
        [
            'name' => 'logo_display',
            'label' => 'Logo display',
            'type' => 'select',
            'options' => [
                'logo-only' => 'Logo only',
                'logo-and-name' => 'Logo and Name',
            ],
            'default' => 'logo-and-name',
        ],

        // --- Colours (dark only) -------------------------------------------
        // The accent gradient runs from Primary to Secondary. The keys start with
        // "night-" so colours saved for an earlier version of the theme don't apply.
        ['name' => 'night-primary', 'label' => 'Primary - Accent (buttons, links)', 'type' => 'color', 'default' => 'hsl(213, 85%, 65%)'],
        ['name' => 'night-secondary', 'label' => 'Secondary - End of the accent gradient', 'type' => 'color', 'default' => 'hsl(200, 65%, 60%)'],
        ['name' => 'night-tertiary', 'label' => 'A third tone (drawn screen on the front page)', 'type' => 'color', 'default' => 'hsl(205, 50%, 50%)'],
        ['name' => 'night-on-primary', 'label' => 'Text on the accent buttons', 'type' => 'color', 'default' => 'hsl(210, 40%, 10%)'],
        ['name' => 'night-neutral', 'label' => 'Borders, Accents...', 'type' => 'color', 'default' => 'hsl(215, 15%, 23%)'],
        ['name' => 'night-base', 'label' => 'Base - Text Color', 'type' => 'color', 'default' => 'hsl(210, 20%, 96%)'],
        ['name' => 'night-muted', 'label' => 'Muted - Text Color', 'type' => 'color', 'default' => 'hsl(215, 12%, 72%)'],
        ['name' => 'night-inverted', 'label' => 'Inverted - Text Color', 'type' => 'color', 'default' => 'hsl(220, 15%, 8%)'],
        ['name' => 'night-background', 'label' => 'Background - Color', 'type' => 'color', 'default' => 'hsl(220, 15%, 8%)'],
        ['name' => 'night-background-secondary', 'label' => 'Background - Cards and panels', 'type' => 'color', 'default' => 'hsl(215, 15%, 12%)'],
    ],

    // Text that must stay readable: [text color, background color, lowest contrast].
    // Paywarr Theme Studio checks it; Paymenter ignores it.
    'contrast' => [
        ['night-base', 'night-background', 4.5],
        ['night-base', 'night-background-secondary', 4.5],
        ['night-muted', 'night-background', 4.5],
        ['night-muted', 'night-background-secondary', 4.5],
        ['night-primary', 'night-background', 4.5],
        ['night-primary', 'night-background-secondary', 4.5],
        ['night-on-primary', 'night-primary', 4.5],
    ],
];
