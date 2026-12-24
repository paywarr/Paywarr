<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class TernaryFilter extends \Filament\Tables\Filters\TernaryFilter
{
    use Worded;

    public function getTrueLabel(): ?string
    {
        return self::say(parent::getTrueLabel());
    }

    public function getFalseLabel(): ?string
    {
        return self::say(parent::getFalseLabel());
    }
}
