<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

use Illuminate\Contracts\Support\Htmlable;

class TextEntry extends \Filament\Infolists\Components\TextEntry
{
    use Worded;

    public function getPlaceholder(): string|Htmlable|null
    {
        return self::say(parent::getPlaceholder());
    }

    public function formatState(mixed $state, mixed ...$more): mixed
    {
        $shown = parent::formatState($state, ...$more);

        return $this->isBadge() && is_string($shown) ? self::say($shown) : $shown;
    }
}
