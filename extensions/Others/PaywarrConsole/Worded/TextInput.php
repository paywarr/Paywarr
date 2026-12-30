<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class TextInput extends \Filament\Forms\Components\TextInput
{
    use Worded;

    public function getPlaceholder(): ?string
    {
        return self::say(parent::getPlaceholder());
    }

    public function getHint(): string|\Illuminate\Contracts\Support\Htmlable|null
    {
        return self::say(parent::getHint());
    }
}
