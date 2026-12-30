<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class Notification extends \Filament\Notifications\Notification
{
    use Worded;

    public function getTitle(): ?string
    {
        return self::say(parent::getTitle());
    }

    public function getBody(): ?string
    {
        return self::say(parent::getBody());
    }
}
