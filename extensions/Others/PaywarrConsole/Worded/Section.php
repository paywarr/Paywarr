<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class Section extends \Filament\Schemas\Components\Section
{
    use Worded;

    public function getDescription(): string|Htmlable|null
    {
        return self::say(parent::getDescription());
    }
}
