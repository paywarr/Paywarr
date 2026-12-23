<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class Action extends \Filament\Actions\Action
{
    use Worded;

    public function getModalDescription(): string|Htmlable|null
    {
        return self::say(parent::getModalDescription());
    }

    public function getModalHeading(): string|Htmlable
    {
        return self::say(parent::getModalHeading());
    }

    public function getModalSubmitActionLabel(): string
    {
        return self::say(parent::getModalSubmitActionLabel());
    }
}
