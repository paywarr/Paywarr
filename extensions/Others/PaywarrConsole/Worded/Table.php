<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class Table extends \Filament\Tables\Table
{
    use Worded;

    public function getDescription(): string|Htmlable|null
    {
        return self::say(parent::getDescription());
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        return self::say(parent::getEmptyStateDescription());
    }

    public function getEmptyStateHeading(): string|Htmlable
    {
        return self::say(parent::getEmptyStateHeading());
    }
}
