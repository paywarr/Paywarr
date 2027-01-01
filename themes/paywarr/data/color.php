<?php

// One of the design's colors: the saved one, or else the default in its own theme.php (Paymenter's theme() only knows saved ones). $saved false: the default.
return function (string $name, bool $saved = true): string {
    static $defaults = [];
    $design = basename((string) config('settings.theme', 'paywarr'));
    $file = base_path("themes/$design/theme.php");
    $defaults[$design] ??= is_file($file) ? array_column((require $file)['settings'], 'default', 'name') : [];

    return trim((string) (($saved ? theme($name) : null) ?: ($defaults[$design][$name] ?? '')));
};
