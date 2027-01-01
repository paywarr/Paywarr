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
            'page' => 'home', 'part' => 'headline',
            'label' => 'Front page: small label above the headline',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'hero_title',
            'page' => 'home', 'part' => 'headline',
            'label' => 'Front page: headline',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = "Welcome to <shop name>" in the visitor\'s language. The shop\'s name gets the accent gradient.',
        ],
        [
            'name' => 'home_page_text',
            'page' => 'home', 'part' => 'lead',
            'label' => 'Front page: text under the headline (Markdown)',
            'type' => 'markdown',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'hero_button',
            'page' => 'home', 'part' => 'button',
            'label' => 'Front page: button text',
            'type' => 'text',
            'default' => '',
            'description' => 'Empty = the default text in the visitor\'s language.',
        ],
        [
            'name' => 'show_steps',
            'page' => 'home',
            'label' => 'Front page: show "How to get started"',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
        ],
        [
            'name' => 'motion',
            'group' => 'Movement',
            'label' => 'Moving light in the background',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
            'description' => 'The slowly moving light behind the pages. Always off for visitors who ask their device for less motion.',
        ],

        // --- Text, buttons, cards, movement, background, logo and each page (layouts/shape.blade.php)
        ...require __DIR__ . '/data/look-fields.php',

        // --- Dashboard (dashboard/arranged.blade.php) ----------------------
        [
            'name' => 'dashboard_layout',
            'page' => 'dashboard',
            'label' => 'Dashboard layout',
            'type' => 'select',
            'group' => 'Dashboard',
            'options' => ['design' => 'The design\'s own', 'single' => 'One column', 'rail' => 'Membership with a side column', 'board' => 'Two columns of cards'],
            'default' => 'design',
            'validation' => 'in:design,single,rail,board',
        ],
        [
            'name' => 'dashboard_blocks',
            'sections' => true,
            'keep' => ['membership'],
            'needs' => ['dashboard_layout' => 'single'],
            'page' => 'dashboard',
            'label' => 'Dashboard parts, in this order',
            'type' => 'select',
            'group' => 'Dashboard',
            'multiple' => true,
            'options' => ['summary' => 'Account numbers', 'membership' => 'Membership and extensions', 'subscriptions' => 'My subscriptions', 'invoices' => 'Unpaid invoices', 'tickets' => 'Open tickets'],
            'default' => [],
            'database_type' => 'array',
            'description' => 'For every layout but the design\'s own. Empty = all of them. A part you leave out is hidden, except "Membership and extensions": customers need its notices.',
        ],

        // --- Media servers on the dashboard (docs/media-experience.md) ------
        ...require __DIR__ . '/data/media-fields.php',

        // --- Same options as the default theme -----------------------------
        [
            'name' => 'direct_checkout',
            'page' => 'shop',
            'label' => 'Direct Checkout',
            'type' => 'checkbox',
            'default' => false,
            'database_type' => 'boolean',
            'description' => 'Don\'t show the product overview page, go directly to the checkout page',
        ],
        [
            'name' => 'small_images',
            'page' => 'shop',
            'label' => 'Small Images',
            'type' => 'checkbox',
            'default' => false,
            'database_type' => 'boolean',
            'description' => 'Show small images in the product overview page',
        ],
        [
            'name' => 'show_category_description',
            'page' => 'shop',
            'label' => 'Show Category Description',
            'type' => 'checkbox',
            'default' => true,
            'database_type' => 'boolean',
            'description' => 'Show the category description in the product overview page/homepage',
        ],
        [
            'name' => 'logo_display',
            'group' => 'Logo', 'part' => 'logo',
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
        ['name' => 'night-primary', 'part' => 'button', 'label' => 'Primary - Accent (buttons, links)', 'type' => 'color', 'default' => 'hsl(213, 85%, 65%)'],
        ['name' => 'night-secondary', 'part' => 'button', 'label' => 'Secondary - End of the accent gradient', 'type' => 'color', 'default' => 'hsl(200, 65%, 60%)'],
        ['name' => 'night-tertiary', 'label' => 'A third tone (drawn screen on the front page)', 'type' => 'color', 'default' => 'hsl(205, 50%, 50%)'],
        ['name' => 'night-on-primary', 'part' => 'button', 'label' => 'Text on the accent buttons', 'type' => 'color', 'default' => 'hsl(210, 40%, 10%)'],
        ['name' => 'night-neutral', 'part' => 'card', 'label' => 'Borders, Accents...', 'type' => 'color', 'default' => 'hsl(215, 15%, 23%)'],
        ['name' => 'night-base', 'part' => ['headline', 'heading'], 'label' => 'Base - Text Color', 'type' => 'color', 'default' => 'hsl(210, 20%, 96%)'],
        ['name' => 'night-muted', 'part' => 'lead', 'label' => 'Muted - Text Color', 'type' => 'color', 'default' => 'hsl(215, 12%, 72%)'],
        ['name' => 'night-inverted', 'label' => 'Inverted - Text Color', 'type' => 'color', 'default' => 'hsl(220, 15%, 8%)'],
        ['name' => 'night-background', 'label' => 'Background - Color', 'type' => 'color', 'default' => 'hsl(220, 15%, 8%)'],
        ['name' => 'night-background-secondary', 'part' => 'card', 'label' => 'Background - Cards and panels', 'type' => 'color', 'default' => 'hsl(215, 15%, 12%)'],
        ['name' => 'night-chart-1', 'label' => 'Charts: first color', 'type' => 'color', 'default' => 'hsl(218, 70%, 67%)', 'description' => 'Most charts use only this one. It follows an accent of your own until you choose another color here. All four are made lighter or darker when they cannot be seen on a panel.'],
        ['name' => 'night-chart-2', 'label' => 'Charts: second color', 'type' => 'color', 'default' => 'hsl(20, 67%, 55%)'],
        ['name' => 'night-chart-3', 'label' => 'Charts: third color', 'type' => 'color', 'default' => 'hsl(168, 67%, 37%)'],
        ['name' => 'night-chart-4', 'label' => 'Charts: fourth color', 'type' => 'color', 'default' => 'hsl(42, 72%, 42%)'],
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
        // Only while the buttons run from one color to the other.
        ['night-on-primary', 'night-secondary', 4.5, ['button_fill' => 'gradient']],
    ],

    // Where the parts that fields name with "part" are on a page (CSS selectors): Theme Studio's preview points at them,
    // and layouts/shape.blade.php changes buttons and cards with them. A design adds its own class names.
    'parts' => [
        'headline' => '[data-pw-headline]',
        'lead' => '[data-pw-headline] ~ p, [data-pw-headline] + div',
        'heading' => 'main h1',
        'button' => '.ag-button:not(.bg-red-700, :has(+ .bg-red-700)), .hub-cta, .hub-account-button, .bg-primary.text-white:is(a, button)',
        'card' => '.ag-card, .hub-tile',
        'product' => '[data-pw-product]',
        'logo' => '[data-pw-logo]',
    ],
];
