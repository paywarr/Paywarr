<?php

use Paywarr\Studio\Documents;
use Paywarr\Studio\Layout;

return static function (string $area): string {
    $design = (string) config('settings.theme');
    foreach (['studio_layout', 'studio_previous'] as $field) {
        $id = (int) theme($field, 0);
        if (!$id) {
            continue;
        }
        require_once __DIR__ . '/studio/Documents.php';
        try {
            $key = "paywarr.layout.$design.$id";
            $attributes = request()->attributes;
            if (!$attributes->has($key)) {
                $attributes->set($key, Documents::read($design, $id));
            }

            return Layout::render($attributes->get($key), $design, $area);
        } catch (InvalidArgumentException|Illuminate\Database\QueryException $error) {
            report($error);
        }
    }

    return '';
};
