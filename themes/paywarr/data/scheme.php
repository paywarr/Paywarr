<?php

// Whether the design is light: its own background color decides, also in a Theme Studio preview.
return fn (): bool => preg_match('/([\d.]+)%\)?\s*$/', trim((string) theme('night-background', 'hsl(220, 15%, 8%)')), $lightness) === 1 && (float) $lightness[1] > 50;
