<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class SelectFilter extends \Filament\Tables\Filters\SelectFilter
{
    use Worded;

    public function getOptions(): array
    {
        $options = parent::getOptions();
        if ($this->options instanceof \Closure) {
            return $options; // Names of the shop's own records.
        }

        return array_map(fn ($label) => is_string($label) ? self::say($label) : $label, $options);
    }
}
