<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

/** Simple shows what every shop needs; Advanced shows everything. One choice per person, on every page that has it. */
trait Modes
{
    public function advanced(): bool
    {
        return (bool) Prefs::get('advanced');
    }

    /** Whether there is anything more to show. */
    public function hasMore(): bool
    {
        return true;
    }

    public function mode(bool $advanced): void
    {
        Prefs::put('advanced', $advanced);
    }
}
