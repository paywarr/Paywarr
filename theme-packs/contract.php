<?php

/*
 * The contract between a customer design and Paywarr's shared views, described in docs/theme-contract.md.
 *
 * A design that has "contract" => 1 in its theme.php brings every view below and puts the listed parts in it:
 * what they do (payment, access, forms, other extensions' places) is the same in every design, only where and
 * how they are shown differs. A view a design does not have comes from common/views, then from the Paywarr
 * theme, then from Paymenter's default theme.
 */
return [
    'version' => 1,
    'views' => [
        'layouts/shell' => ["@include('parts.layout.content')", '<x-navigation />', '<x-navigation.private />', '<x-navigation.footer />', '<x-notification />', '<x-confirmation />', '<x-impersonating />'],
        'components/navigation/index' => ['<x-navigation.scope', "@include('parts.nav.brand')", "@include('parts.nav.tools')", "@include('parts.nav.drawer')"],
        'components/navigation/private' => ["route('extensions.wizarr.shop-access')", "route('login')", '<livewire:components.locale-switch />'],
        'components/navigation/footer' => ['https://paymenter.org'],
        'components/frame' => ['{{ $slot }}', '$kind'],
        'home' => ['data-pw-headline', 'data-pw-product', "hook('pages.home.top')", "hook('pages.home')", 'id="subscriptions"', '$shopLocked', '$faq'],
        'products/index' => ['$childCategories', '$products', '$categories'],
        'products/show' => ["\$card['buy']", "\$card['available']"],
        'products/checkout' => ["@include('parts.checkout.options')", "@include('parts.checkout.totals')", "@include('parts.checkout.submit')"],
        'cart' => ["@include('parts.cart.options')", "@include('parts.cart.actions')", "@include('parts.cart.coupon')", "@include('parts.cart.totals')", "@include('parts.cart.submit')", "__('product.empty_cart')"],
        'auth/login' => ["@include('parts.auth.login')", 'wire:submit="submit"'],
        'auth/register' => ["@include('parts.auth.register')", 'wire:submit.prevent="submit"'],
        'dashboard/heading' => ['data-pw-headline'],
        'dashboard/content' => ["hook('pages.dashboard.paywarr')", "@include('dashboard.account-summary')"],
        'dashboard/account-summary' => ['data-pw-summary', '$active', '$pending', '$tickets'],
        'services/index' => ['$services->links()', "__('services.no_services')"],
        'services/show' => ["@include('parts.service.alert')", "@include('parts.service.facts')", "@include('parts.service.actions')", "@include('parts.service.extension')"],
        'invoices/index' => ['$invoices->links()', "__('invoices.no_invoices')"],
        'invoices/show' => ["@include('parts.invoice.payment')", "@include('parts.invoice.pdf')", "@include('parts.invoice.parties')", "@include('parts.invoice.dates')", "@include('parts.invoice.status')", "@include('parts.invoice.items')", "@include('parts.invoice.totals')", "@include('parts.invoice.transactions')"],
        'tickets/index' => ['$tickets->links()', "__('ticket.no_tickets')", "route('tickets.create')"],
        'tickets/create' => ["@include('parts.ticket.form')"],
        'tickets/show' => ["@include('parts.ticket.thread')", "@include('parts.ticket.reply')", "@include('parts.ticket.facts')"],
        'client/account/index' => ["@include('parts.account.profile')"],
    ],
    // A design arranges; it does not act, ask the database or decide. "wire:submit" is only for the two sign-in forms above.
    'forbidden' => '/wire:(click|model|poll|init)|\$wire|\$this->|<script|\bDB::|App\\\\(Models|Helpers|Services)|->(where\w*|update|save|create|delete|first)\(|style="[^"]*(position:|z-index)/',
];
