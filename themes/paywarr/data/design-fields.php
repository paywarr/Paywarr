<?php

// The fields the Premium Portal, Cinema, Bento and Modern Commerce designs share on top of the Paywarr theme's:
// their layout, menu and pictures. Their theme.php adds these; layouts/shape.blade.php and the data files use them.
$picture = fn (string $name, string $label, string $description) => [
    'name' => $name, 'label' => $label, 'type' => 'file', 'group' => 'Pictures', 'required' => false, 'default' => null,
    'accept' => ['image/jpeg', 'image/png', 'image/webp'], 'visibility' => 'public', 'preserve_filenames' => false,
    'description' => $description . ' JPG, PNG or WebP. Empty = the design\'s own drawing.',
];
$choice = fn (string $name, string $label, string $group, array $options, string $default, string $description = '') => [
    'name' => $name, 'label' => $label, 'type' => 'select', 'group' => $group, 'options' => $options, 'default' => $default,
    'validation' => 'in:' . implode(',', array_keys($options)), 'description' => $description,
];

return [
    $choice('page_width', 'Width of the pages', 'Layout', ['design' => 'The design\'s own', 'narrow' => 'Narrow', 'wide' => 'Wide', 'full' => 'The whole screen'], 'design'),
    ['page' => 'home'] + $choice('hero_layout', 'Front page: the welcome', 'Layout', ['design' => 'The design\'s own', 'mirrored' => 'Sides swapped', 'compact' => 'Low', 'plain' => 'Without a picture'], 'design'),
    ['page' => 'shop', 'part' => 'product'] + $choice('plan_columns', 'Subscriptions beside each other', 'Layout', ['design' => 'The design\'s own', '1' => '1', '2' => '2', '3' => '3', '4' => '4'], 'design', 'On a wide screen. Phones and tablets show fewer.'),
    [
        'name' => 'home_blocks', 'page' => 'home', 'sections' => true, 'label' => 'Front page: parts under the welcome, in this order', 'type' => 'select', 'group' => 'Layout', 'multiple' => true,
        'options' => ['plans' => 'Subscriptions', 'guide' => 'How to get started, and the devices', 'faq' => 'Questions and answers'],
        'default' => [], 'database_type' => 'array', 'description' => 'Empty = all of them. A part you leave out is hidden.',
    ],
    $choice('menu', 'Menu on a computer', 'Menu', ['short' => 'Short: the rest is under "More"', 'full' => 'Every link'], 'short', 'The menu on a phone always has every link.'),
    ['name' => 'menu_front', 'label' => 'Short menu: member links to keep in front', 'type' => 'tags', 'group' => 'Menu', 'default' => [], 'database_type' => 'array', 'description' => 'The links\' names as the menu shows them. Empty = services, invoices and tickets.'],
    ['name' => 'menu_hide', 'label' => 'Links to leave out of every menu', 'type' => 'tags', 'group' => 'Menu', 'default' => [], 'database_type' => 'array', 'description' => 'The links\' names as the menu shows them. The pages still work.'],
    ['page' => 'home'] + $picture('art_front', 'Picture on the front page', 'Shown where the design shows its films.'),
    $picture('art_door', 'Picture at sign-in and on a closed shop', 'Shown beside or behind the form.'),
    ['group' => 'Background'] + $picture('art_background', 'Picture behind every page', 'The background color above covers it as much as you choose below.'),
    $choice('background_shade', 'How much the background color covers that picture', 'Background', ['light' => 'A little', 'medium' => 'Half', 'strong' => 'A lot: easiest to read'], 'strong'),
    ['page' => 'shop', 'part' => 'product'] + $picture('art_product', 'Picture for subscriptions without their own', 'A picture on the product or its category comes first.'),
    ['page' => 'shop', 'part' => 'product'] + $choice('art_plans', 'Subscriptions without any picture', 'Pictures', ['films' => 'Draw a film', 'none' => 'Show no picture'], 'films'),
];
