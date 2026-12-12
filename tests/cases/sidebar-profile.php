<?php

test('customer sidebar: no duplicate profile card; account navigation is retained', function () {
    $root = dirname(__DIR__, 2);
    $sidebar = file_get_contents($root . '/themes/paywarr/views/components/navigation/sidebar-links.blade.php');
    ok(!str_contains($sidebar, 'hub-side-profile'), 'redundant nonfunctional profile card must be removed');
    ok(str_contains($sidebar, 'Navigation::getDashboardLinks()'), 'account submenu remains available');
    $top = file_get_contents($root . '/themes/paywarr/views/components/navigation/index.blade.php');
    ok(str_contains($top, 'Navigation::getAccountDropdownLinks()'), 'desktop and mobile account menus remain available');
});
