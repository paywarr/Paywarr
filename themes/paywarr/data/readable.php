<?php

// A color made lighter or darker until it can be read on another, keeping its hue: so one accent works in light and dark.
// "hsl(h, s%, l%)" in and out; a color that already has the contrast comes back as it is. $readable($color, $on, 4.5)
$parse = function (string $color): ?array {
    return preg_match('/([\d.]+)\s*,?\s+([\d.]+)%\s*,?\s*([\d.]+)%/', str_replace(',', ', ', $color), $m) ? [(float) $m[1], min(100, (float) $m[2]), min(100, (float) $m[3])] : null;
};
$light = function (array $hsl): float {
    [$h, $s, $l] = [$hsl[0], $hsl[1] / 100, $hsl[2] / 100];
    $a = $s * min($l, 1 - $l);
    $sum = 0;
    foreach ([[0, .2126], [8, .7152], [4, .0722]] as [$n, $weight]) {
        $k = fmod($n + $h / 30, 12);
        $v = $l - $a * max(-1, min($k - 3, 9 - $k, 1));
        $sum += $weight * ($v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4);
    }

    return $sum;
};
$contrast = function (array $a, array $b) use ($light): float {
    [$low, $high] = [min($light($a), $light($b)), max($light($a), $light($b))];

    return ($high + .05) / ($low + .05);
};

return function (string $color, string $on, float $least = 4.5) use ($parse, $light, $contrast): string {
    [$hsl, $behind] = [$parse($color), $parse($on)];
    if (!$hsl || !$behind) {
        return $color;
    }
    $step = $light($behind) > .18 ? -1 : 1;
    while ($contrast($hsl, $behind) < $least && $hsl[2] > 0 && $hsl[2] < 100) {
        $hsl[2] = max(0, min(100, $hsl[2] + $step));
    }

    return sprintf('hsl(%s, %s%%, %s%%)', ...array_map(fn (float $n): string => (string) round($n, 1), $hsl));
};
