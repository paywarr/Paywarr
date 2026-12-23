<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Worded;

class ToggleButtons extends \Filament\Forms\Components\ToggleButtons
{
    use Worded;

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
