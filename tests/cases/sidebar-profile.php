<?php

test('customer sidebar: no duplicate profile card; account navigation is retained', function () {
    $root = dirname(__DIR__, 2);
    $sidebar = file_get_contents($root . '/themes/paywarr/views/components/navigation/sidebar-links.blade.php');
    ok(!str_contains($sidebar, 'hub-side-profile'), 'redundant nonfunctional profile card must be removed');
    ok(str_contains($sidebar, 'Navigation::getDashboardLinks()'), 'account submenu remains available');
    $top = file_get_contents($root . '/themes/paywarr/views/components/navigation/index.blade.php');
    ok(str_contains($top, 'Navigation::getAccountDropdownLinks()'), 'desktop and mobile account menus remain available');
});


test('customer navigation separates administration and account shortcuts', function () {
    $root = dirname(__DIR__, 2);
    $sidebar = file_get_contents($root . '/themes/paywarr/views/components/navigation/sidebar-links.blade.php');
    $top = file_get_contents($root . '/themes/paywarr/views/components/navigation/index.blade.php');
    ok(str_contains($sidebar, 'paywarr_section'), 'staff tools have a separate navigation section');
    ok(str_contains($sidebar, 'filament.admin.pages.dashboard'), 'staff can reach the admin panel from the sidebar');
    ok(str_contains($sidebar, 'role_id !== null'), 'native admin link is restricted to staff');
    ok(str_contains($top, '$accountLinks'), 'desktop and mobile share account-only links');
    ok(str_contains($top, "route('dashboard')"), 'dashboard is directly reachable');
    ok(str_contains($top, "route('tickets')"), 'duplicate ticket shortcuts are filtered');
    ok(str_contains($top, "route('filament.admin.pages.dashboard')"), 'duplicate admin shortcut is filtered');
});
