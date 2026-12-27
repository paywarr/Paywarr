<?php

// The page document this request shows (Theme Studio's Storyline, docs/theme-studio.md) and who sees it; null for a design without one.
// A published document that cannot be read gives way to the last good one, then to the design's own pages, and staff are told in Theme Studio.
use Paywarr\Studio\Audience;
use Paywarr\Studio\Documents;

return static function (): ?array {
    $attributes = request()->attributes;
    $design = (string) config('settings.theme');
    $key = "paywarr.studio.$design." . (int) theme('studio_layout', 0);
    if ($attributes->has($key)) {
        return $attributes->get($key);
    }
    $found = null;
    foreach (['studio_layout', 'studio_previous'] as $field) {
        $id = (int) theme($field, 0);
        if (!$id) {
            continue;
        }
        require_once __DIR__ . '/studio/Documents.php';
        try {
            $preview = $attributes->has('theme-studio');
            $found = ['document' => Documents::read($design, $id), 'design' => $design, 'preview' => $preview, 'audience' => $preview ? Audience::sample('active') : Audience::current()];
            break;
        } catch (InvalidArgumentException|Illuminate\Database\QueryException $error) {
            report($error);
        }
    }
    $attributes->set($key, $found);

    return $found;
};
