<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\View;
use Paymenter\Extensions\Others\PaywarrConsole\Modes;

/** A Custom Option on its own page. */
trait OptionPage
{
    use Modes;
    use OptionSteps;

    protected function steps(array $loose): array
    {
        $steps = $this->optionSteps($loose, $this instanceof CreateRecord, fn () => Product::whereKey($this->chosenProducts())->with('server')->get()->pluck('server.extension')->filter()->unique()->values()->all());
        /** @var view-string $choices Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $choices = 'paywarr-console::parts.choices';
        $steps['The choices'][3][] = View::make($choices)->viewData(['options' => fn () => [$this->asCustomersSee($this->data ?? [], $this->periods($this->chosenProducts()))]]);

        return $steps;
    }

    private function chosenProducts(): array
    {
        return array_filter((array) ($this->data['products'] ?? []), 'is_numeric');
    }
}
