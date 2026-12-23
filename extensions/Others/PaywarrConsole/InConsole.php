<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Support\Enums\Width;

/** A page of the console: its own header, the full width, and only in the menu while the console is open. */
trait InConsole
{
    public static function shouldRegisterNavigation(): bool
    {
        return Shell::on();
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }
}
