<?php

// The customer's media servers (docs/media-experience.md), or the same shape with nothing in it: without the Paywarr extension, or without a subscription to one.
// In a view: @php($media = (require base_path('themes/paywarr/data/media.php'))())
return function (): array {
    if (request()->attributes->has('paywarr.media')) {
        return request()->attributes->get('paywarr.media');
    }
    $media = (app()->bound('wizarr.media') ? (array) app('wizarr.media') : []) + [
        'sells' => false, 'services' => [], 'actions' => [], 'checklist' => null, 'checklistClose' => null, 'notices' => [], 'planned' => [], 'community' => [], 'links' => [], 'later' => null,
    ];
    request()->attributes->set('paywarr.media', $media);

    return $media;
};
