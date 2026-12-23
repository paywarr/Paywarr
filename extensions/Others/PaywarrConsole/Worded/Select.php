<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class Select extends \Filament\Forms\Components\Select
{
    use Worded;

    public function getPlaceholder(): ?string
    {
        return self::say(parent::getPlaceholder());
    }

    public function getOptions(): array
    {
        $options = parent::getOptions();
        if ($this->options instanceof \Closure) {
            return $options;
        }
        array_walk_recursive($options, function (&$label) {
            $label = self::say($label);
        });

        return $options;
    }
}
