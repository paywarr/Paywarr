<?php

// The free areas above and below a page that Paymenter or an extension draws (docs/studio-v3): [above, below], '' without a published document.
// Front page and Home place theirs inside the page. The list itself, the cart and the forms are never part of the document.
return static function (): array {
    $areas = [
        'category.show' => ['shop.top', 'shop.end'], 'products.show' => ['shop.top', 'shop.end'],
        'cart' => ['checkout.top', 'checkout.help'], 'products.checkout' => ['checkout.top', 'checkout.help'],
        'login' => ['login.brand', null], 'services' => ['subscriptions.top', 'subscriptions.end'], 'invoices' => ['billing.top', 'billing.end'],
        'extensions.wizarr.watch' => ['watch.main', null], 'legacy.extensions.wizarr.watch' => ['watch.main', null],
    ][(string) request()->route()?->getName()] ?? [null, null];
    $region = require __DIR__ . '/region.php';

    return array_map(static function (?string $area) use ($region): string {
        $html = $area === null ? '' : $region($area);

        return $html === '' ? '' : '<div class="pw-studio-around">' . $html . '</div>';
    }, $areas);
};
