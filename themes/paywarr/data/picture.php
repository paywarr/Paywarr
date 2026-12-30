<?php

// The address of a picture uploaded in the design's fields (art_front, art_door, art_background, art_product), or null.
// In a view: (require base_path('themes/paywarr/data/picture.php'))('art_front')
return function (string $field): ?string {
    $path = theme($field);

    return is_string($path) && $path !== '' ? Illuminate\Support\Facades\Storage::disk('public')->url($path) : null;
};
