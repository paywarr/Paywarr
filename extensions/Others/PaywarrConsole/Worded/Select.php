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
        // Paymenter's settings give their fixed choices in a closure; any other closure reads the shop's records.
        if ($this->options instanceof \Closure && (new \ReflectionFunction($this->options))->getClosureScopeClass()?->getName() !== \App\Classes\FilamentInput::class) {
            return $options;
        }
        array_walk_recursive($options, function (&$label) {
            $label = self::say($label);
        });

        return $options;
    }
}
