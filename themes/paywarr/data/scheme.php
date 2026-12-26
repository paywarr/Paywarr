<?php

// Whether the page is light: the design's own background color decides, also in a Theme Studio preview. A design that is both (modes.php)
// starts as the shop or the visitor chose; "device" is light here, and layouts/mode sets it right before the page is painted.
return function (): bool {
    $mode = (require __DIR__ . '/modes.php')();
    if ($mode !== null) {
        return $mode !== 'dark';
    }

    return preg_match('/([\d.]+)%\)?$/', (require __DIR__ . '/color.php')('night-background'), $lightness) === 1 && (float) $lightness[1] > 50;
};
