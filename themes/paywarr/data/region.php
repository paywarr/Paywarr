<?php

use Paywarr\Studio\Layout;

return static function (string $area): string {
    $design = (string) config('settings.theme');
    foreach (['studio_layout', 'studio_previous'] as $field) {
        $value = theme($field, []);
        if (!$value) {
            continue;
        }
        require_once __DIR__ . '/studio/Layout.php';
        try {
            $document = is_string($value) ? json_decode($value, true, 32) : $value;
            if (is_array($document)) {
                return Layout::render($document, $design, $area);
            }
        } catch (InvalidArgumentException $error) {
            report($error);
        }
    }

    return '';
};
