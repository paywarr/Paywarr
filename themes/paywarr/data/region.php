<?php

use Paywarr\Studio\Audience;
use Paywarr\Studio\Documents;
use Paywarr\Studio\Layout;
use Paywarr\Studio\MediaFragments;

return static function (string $area, ?array $media = null): string {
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

            $audience = $attributes->has('theme-studio') ? Audience::sample('active') : Audience::current();

            if ($media !== null) {
                return $audience->isLive() ? MediaFragments::render($attributes->get($key), $media, $audience) : '';
            }

            return Layout::render($attributes->get($key), $design, $area, $audience,
                $attributes->has('theme-studio') ? null : $attributes->get('paywarr.studio.shelves', []));
        } catch (InvalidArgumentException|Illuminate\Database\QueryException $error) {
            report($error);
        }
    }

    return '';
};
