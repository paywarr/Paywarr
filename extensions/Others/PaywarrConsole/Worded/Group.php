<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class Group extends \Filament\Tables\Grouping\Group
{
    use Worded;

    public function getLabel(): string|Htmlable
    {
        return self::say(parent::getLabel());
    }
}
