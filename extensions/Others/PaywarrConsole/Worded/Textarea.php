<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class Textarea extends \Filament\Forms\Components\Textarea
{
    use Worded;

    public function getPlaceholder(): ?string
    {
        return self::say(parent::getPlaceholder());
    }
}
