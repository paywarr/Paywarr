<?php

// Whether the design is light: its own background color decides, also in a Theme Studio preview.
return fn (): bool => preg_match('/([\d.]+)%\)?$/', (require __DIR__ . '/color.php')('night-background'), $lightness) === 1 && (float) $lightness[1] > 50;
