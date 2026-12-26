<?php

// Every design's menu is the seven places of data/places.php, and the lists of a place link to its other pages.

test('menu places: every design takes its menu from the same places', function () use ($root) {
    foreach (glob($root . '/theme-packs/paywarr-*', GLOB_ONLYDIR) as $pack) {
        $menu = implode('', array_map('file_get_contents', [...glob($pack . '/views/components/navigation/*.blade.php'), $pack . '/views/layouts/shell.blade.php']));
        ok(str_contains($menu, 'data/places.php') && str_contains($menu, 'data-pw-places'), basename($pack) . ' has a menu of its own');
        foreach (['services' => 'subscriptions', 'invoices' => 'billing', 'tickets' => 'support'] as $page => $place) {
            $list = file_get_contents("$pack/views/$page/index.blade.php");
            ok(str_contains($list, "<x-places-under key=\"$place\" />") && str_contains($list, "places.$place'"), basename($pack) . ": $page is not named and linked as the menu does");
        }
    }
});
