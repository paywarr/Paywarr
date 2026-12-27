<?php

use Paywarr\Studio\Layout;
use Paywarr\Studio\MediaFragments;

// A free area of a page ("home.main"), or with $media the parts that were waiting for the media servers' answer.
return static function (string $area, ?array $media = null): string {
    $studio = (require __DIR__ . '/studio.php')();
    if ($studio === null) {
        return '';
    }
    try {
        if ($media !== null) {
            return MediaFragments::render($studio['document'], $media, $studio['audience']);
        }

        return Layout::render($studio['document'], $studio['design'], $area, $studio['audience'], $studio['preview'] ? null : request()->attributes->get('paywarr.studio.shelves', []));
    } catch (InvalidArgumentException|Illuminate\Database\QueryException $error) {
        report($error);

        return '';
    }
};
