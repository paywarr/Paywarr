<?php

test('customer sidebar: no duplicate profile card; account navigation is retained', function () {
    $root = dirname(__DIR__, 2);
    $sidebar = file_get_contents($root . '/themes/paywarr/views/components/navigation/sidebar-links.blade.php') . file_get_contents($root . '/themes/paywarr/data/navigation.php');
    ok(!str_contains($sidebar, 'hub-side-profile'), 'redundant nonfunctional profile card must be removed');
    ok(str_contains($sidebar, 'Navigation::getDashboardLinks()'), 'account submenu remains available');
    $top = file_get_contents($root . '/themes/paywarr/views/components/navigation/index.blade.php') . file_get_contents($root . '/themes/paywarr/data/navigation.php') . file_get_contents($root . '/themes/paywarr/views/parts/nav/tools.blade.php');
    ok(str_contains($top, 'Navigation::getAccountDropdownLinks()'), 'desktop and mobile account menus remain available');
});


test('customer navigation separates administration and account shortcuts', function () {
    $root = dirname(__DIR__, 2);
    $sidebar = file_get_contents($root . '/themes/paywarr/views/components/navigation/sidebar-links.blade.php') . file_get_contents($root . '/themes/paywarr/data/navigation.php');
    $top = file_get_contents($root . '/themes/paywarr/views/components/navigation/index.blade.php') . file_get_contents($root . '/themes/paywarr/data/navigation.php') . file_get_contents($root . '/themes/paywarr/views/parts/nav/tools.blade.php');
    ok(str_contains($sidebar, 'paywarr_section'), 'staff tools have a separate navigation section');
    ok(str_contains($sidebar, 'filament.admin.pages.dashboard'), 'staff can reach the admin panel from the sidebar');
    ok(str_contains($sidebar, 'role_id !== null'), 'native admin link is restricted to staff');
    ok(str_contains($top, '$accountLinks'), 'desktop and mobile share account-only links');
    ok(str_contains($top, "route('dashboard')"), 'dashboard is directly reachable');
    ok(str_contains($top, "route('tickets')"), 'duplicate ticket shortcuts are filtered');
    ok(str_contains($top, "route('filament.admin.pages.dashboard')"), 'duplicate admin shortcut is filtered');
});


test('Monero Stagenet diagnostics shares theme-aware wallet surfaces without losing actions', function () {
    $root = dirname(__DIR__, 2);
    $view = file_get_contents($root . '/extensions/Gateways/PaywarrMoneroPay/resources/views/stage.blade.php');
    foreach (['monero-checkout.css', 'monero-wallet.css', 'monero-diagnostics.css', 'pw-monero pw-wallet pw-diagnostics',
        'pw-wallet__card', 'pw-monero__button--primary', 'pw-wallet__table', 'data-monero-stage',
        'data-stage-label', 'data-stage-countdown', 'data-stage-payment', 'data-stage-copy', 'data-stage-checked',
        'extensions.paywarr-moneropay.connection', 'extensions.paywarr-moneropay.create',
        'extensions.paywarr-moneropay.create-fiat', 'extensions.paywarr-moneropay.refresh',
        '$paymentAvailable', '$ratesConfigured', '$selected', '@forelse($history as $row)',
        '$history->links()', 'name="state"', 'name="reference"'] as $required) {
        ok(str_contains($view, $required), 'missing diagnostic layout or behavior: ' . $required);
    }
    ok(substr_count($view, '@csrf') === 4, 'all four diagnostic POST forms retain CSRF');
    ok(str_contains($view, 'Test payments never activate services or credit invoices.'), 'diagnostic scope warning is retained');
});
