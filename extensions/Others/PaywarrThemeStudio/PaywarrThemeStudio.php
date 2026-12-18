<?php

namespace Paymenter\Extensions\Others\PaywarrThemeStudio;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Facades\Event;

/**
 * Edits the fields a design lists in its own theme.php, as a draft that
 * customers don't see until it is published. Knows no design by name: the
 * designs, their fields and the published values are Paymenter's own.
 */
#[ExtensionMeta(
    name: 'Paywarr Theme Studio',
    description: 'Change the shop\'s design in a draft with a live preview, and publish it when it is ready. Works with every design under Settings → Theme.',
    version: '1.0.0',
    author: 'Paywarr',
    url: 'https://github.com/Lolles1911/Paywarr',
)]
class PaywarrThemeStudio extends Extension
{
    public function boot()
    {
        ExtensionHelper::registerMiddleware(Preview::class);
        Event::listen('footer', fn () => Preview::footer());
    }
}
