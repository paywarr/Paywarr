<?php

// The four chart colors of one scheme ("night-" or "dark-") as the design's variables have them: [1 => "h s% l%", …], seen on a panel (3:1).
// A shop with an accent of its own gets its first chart color from it, until it chooses one. A design without these fields gets the ones below.
return function (string $set = 'night-'): array {
    $color = require __DIR__ . '/color.php';
    $readable = require __DIR__ . '/readable.php';
    $same = fn (string $name): bool => str_replace(' ', '', $color($name)) === str_replace(' ', '', $color($name, false));
    $panel = $color($set . 'background-secondary');
    $found = [];
    foreach ([1 => '', 'hsl(20, 67%, 55%)', 'hsl(168, 67%, 37%)', 'hsl(42, 72%, 42%)'] as $i => $else) {
        $chosen = $color($set . "chart-$i");
        if ($i === 1 && ($chosen === '' || ($same($set . 'chart-1') && !($same($set . 'primary') && $same('night-primary'))))) {
            $chosen = $color($set . 'primary') ?: $color('night-primary');
        }
        $found[$i] = str_replace(',', '', (string) preg_replace('/^hsl\((.+)\)$/', '$1', $readable($chosen ?: $else, $panel, 3)));
    }

    return $found;
};
