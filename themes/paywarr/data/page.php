<?php

// Which of the pages a design's fields can change on their own this is; '' for the others. Printed as data-pw-page on <body>.
return function (): string {
    $route = (string) request()->route()?->getName();

    return match (true) {
        $route === 'home', $route === 'dashboard' => $route,
        $route === 'login' => 'login',
        str_ends_with($route, '.watch') => 'watch',
        in_array($route, ['cart', 'products.checkout'], true) => 'checkout',
        in_array($route, ['category.show', 'products.show'], true) => 'shop',
        str_starts_with($route, 'services') => 'services',
        str_starts_with($route, 'invoices') => 'invoices',
        default => '',
    };
};
