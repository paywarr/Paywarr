<?php

// One word for one thing: the menu says Subscriptions, Billing and Support, so Paymenter's own English does too.
// key => [Paymenter's text, ours]. Only the text it ships with is replaced: a shop's own wording and other languages stay.
return [
    'services.services' => ['Services', 'Subscriptions'],
    'services.status' => ['Status', 'Subscription'],
    'services.statuses.suspended' => ['Suspended', 'Stopped'],
    'services.no_services' => ['No services found', 'No subscriptions yet'],
    'services.upgrade_service' => ['Upgrade Service', 'Change plan'],
    'services.upgrade' => ['Upgrade', 'Change plan'],
    'dashboard.active_services' => ['Active Services', 'Active subscriptions'],
    'navigation.services' => ['Services', 'Subscriptions'],
    'navigation.invoices' => ['Invoices', 'Billing'],
    'navigation.tickets' => ['Tickets', 'Support'],
    'invoices.invoices' => ['Invoices', 'Billing'],
    // A plan's button opens its choices, the button there fills the cart (parts/cart/submit has the last one).
    'product.add_to_cart' => ['Add to cart', 'Choose'],
    'product.checkout' => ['Checkout', 'Add to cart'],
    'ticket.tickets' => ['Tickets', 'Support'],
    'ticket.service' => ['Service', 'Subscription'],
    'ticket.select_service' => ['Select Service', 'Select subscription'],
];
