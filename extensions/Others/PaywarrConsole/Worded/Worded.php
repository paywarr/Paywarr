<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Filament's own building blocks, saying their fixed words through Laravel's translator when they are shown.
 * Words::install() hands these out in place of Filament's, in the console only. What a page reads from the
 * shop's records (options in a closure, plain column values) is left as it is.
 */
trait Worded
{
    private static function say(string|Htmlable|null $words): string|Htmlable|null
    {
        // A word can also be the name of a language file; that is an array.
        return is_string($words) && $words !== '' && is_string($said = __($words)) ? $said : $words;
    }
}
