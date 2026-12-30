<?php

// A design that is both light and dark has 'modes' => true in its theme.php, a "mode" field, and a second set of colors named dark-*.
// null: the design has one scheme, from its background color (scheme.php). Else what is shown first: light, dark or device.
return function (): ?string {
    static $both = [];
    $design = basename((string) config('settings.theme', 'paywarr'));
    $file = base_path("themes/$design/theme.php");
    if (!($both[$design] ??= is_file($file) && !empty((require $file)['modes']))) {
        return null;
    }
    // The visitor's own choice, set in the browser (layouts/mode). Only a color scheme: nothing else is ever read from it.
    $own = theme('mode_visitor', true) ? ($_COOKIE['pw_mode'] ?? '') : '';
    $chosen = in_array($own, ['light', 'dark'], true) ? $own : theme('mode', 'device');

    return in_array($chosen, ['light', 'dark', 'device'], true) ? $chosen : 'device';
};
