<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class DatePicker extends \Filament\Forms\Components\DatePicker
{
    use Worded;

    public function getPlaceholder(): ?string
    {
        return self::say(parent::getPlaceholder());
    }
}
