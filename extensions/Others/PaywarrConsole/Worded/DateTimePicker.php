<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class DateTimePicker extends \Filament\Forms\Components\DateTimePicker
{
    use Worded;

    public function getPlaceholder(): ?string
    {
        return self::say(parent::getPlaceholder());
    }
}
