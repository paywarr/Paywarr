<?php

// One of the design's colors: the saved one, or else the default in its own theme.php (Paymenter's theme() only knows saved ones).
return function (string $name): string {
    static $defaults = [];
    $design = basename((string) config('settings.theme', 'paywarr'));
    $file = base_path("themes/$design/theme.php");
    $defaults[$design] ??= is_file($file) ? array_column((require $file)['settings'], 'default', 'name') : [];

    return trim((string) (theme($name) ?: ($defaults[$design][$name] ?? '')));
};
