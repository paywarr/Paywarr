<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class TextColumn extends \Filament\Tables\Columns\TextColumn
{
    use Worded;

    public function formatState(mixed $state, mixed ...$more): mixed
    {
        $shown = parent::formatState($state, ...$more);

        return $this->isBadge() && is_string($shown) ? self::say($shown) : $shown;
    }
}
