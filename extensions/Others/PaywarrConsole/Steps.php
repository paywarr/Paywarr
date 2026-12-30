<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Closure;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\HtmlString;

/** The one frame every guide has: its steps, and last everything on one page. What a step asks for and how it is saved is the page's own. */
trait Steps
{
    use Answers;

    /**
     * @param  array<string, array>  $steps  label => icon, what it settles, columns, fields and, where a step must pass something, what
     * @param  string  $method  what the last button calls
     * @param  list<Component>  $last  asked for on the last page, under the answers
     */
    private function wizard(array $steps, string $button, string $method, array $last = [], int|Closure $first = 1): Wizard
    {
        /** @var view-string $review Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $review = 'paywarr-console::parts.review';

        return Wizard::make([
            ...array_map(function (string $label, array $step): Step {
                $made = Step::make(__($label))->icon($step[0])->description(__($step[1]))->columns($step[2])->schema($step[3]);

                return isset($step[4]) ? $made->afterValidation($step[4]) : $made;
            }, array_keys($steps), $steps),
            Step::make(__('Look it over'))->icon('ri-check-double-line')->description(__('Everything on one page'))
                ->schema([View::make($review)->viewData(['review' => fn () => $this->answers(array_map(fn ($field) => $field->getName(), $last))]), ...$last]),
        ])->startOnStep($first)->submitAction(new HtmlString('<button type="submit" class="c-button is-main" wire:loading.attr="disabled" wire:target="' . $method . '">' . e(__($button)) . '</button>'));
    }
}
