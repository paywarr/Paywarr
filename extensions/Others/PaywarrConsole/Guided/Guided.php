<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Models\Category;
use App\Models\Server;
use Filament\Forms\Components\Field;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Catalog;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Integrations;
use Paymenter\Extensions\Others\PaywarrConsole\Answers;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Guide;
use Paymenter\Extensions\Others\PaywarrConsole\Map;

/**
 * Turns one of Paymenter's own create or edit pages into the console's flow. The page keeps its fields,
 * validation, authorization, header actions, relations and saving; only the order and the frame are new.
 */
trait Guided
{
    use Answers;

    /** Opened from the Integration Center: the way back leads there. */
    #[Locked]
    public bool $fromCenter = false;

    /** The step it opens on: the second when the page that led here has asked the first already. */
    #[Locked]
    public int $firstStep = 1;

    public function mountGuided(): void
    {
        $this->fromCenter = Map::isFromCenter();
    }

    public function getView(): string
    {
        return 'paywarr-console::guided';
    }

    public function form(Schema $schema): Schema
    {
        $steps = array_filter($this->steps($this->looseFields(parent::form(Schema::make($this))->getComponents(withHidden: true))), fn (array $step) => $step[3] !== []);

        if (!$this instanceof CreateRecord) {
            return $schema->columns(1)->components(array_map(fn (string $label, array $step) => Section::make(__($label))->description(__($step[1]))->icon($step[0])->columns($step[2])->schema($step[3])->aside(), array_keys($steps), $steps));
        }

        /** @var view-string $review Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $review = 'paywarr-console::parts.review';
        $last = $steps['Look it over'][3] ?? [];
        unset($steps['Look it over']);

        return $schema->columns(1)->components([
            Wizard::make([
                ...array_map(function (string $label, array $step): Step {
                    $made = Step::make(__($label))->icon($step[0])->description(__($step[1]))->columns($step[2])->schema($step[3]);

                    return isset($step[4]) ? $made->afterValidation($step[4]) : $made;
                }, array_keys($steps), $steps),
                Step::make(__('Look it over'))->icon('ri-check-double-line')->description(__('Everything on one page'))->schema([View::make($review)->viewData(['review' => fn () => $this->answers(array_map(fn ($field) => $field->getName(), $last))]), ...$last]),
            ])->startOnStep(fn () => $this->firstStep)->submitAction(new HtmlString('<button type="submit" class="c-button is-main" wire:loading.attr="disabled" wire:target="create">' . e(__('Create')) . '</button>')),
        ]);
    }

    /**
     * The page's fields in the order they are asked for. A page with more to say has its own.
     *
     * @param  array<string, Component>  $loose
     * @return array<string, array> label => icon, what it settles, columns, fields and, where a step must pass something, what
     */
    protected function steps(array $loose): array
    {
        return $this->arrange($loose, Guide::THINGS[static::getResource()::getSlug()][3]);
    }

    /** Fields in the steps that name them; one named nowhere lands in the last. */
    private function arrange(array $loose, array $guide): array
    {
        $steps = [];
        foreach ($guide as $label => [$icon, $about, $columns, $names]) {
            $fields = [];
            foreach ($names as $name) {
                foreach (array_keys($loose) as $key) {
                    if ($key === $name || (str_starts_with($name, 'tab:') && str_starts_with($key, "$name/"))) {
                        $fields[] = $loose[$key];
                        unset($loose[$key]);
                    }
                }
            }
            $steps[$label] = [$icon, $about, $columns, $fields];
        }
        array_push($steps[array_key_last($steps)][3], ...array_values($loose));

        return $steps;
    }

    /** Every top field by name, tabs opened; "tab:Name/..." for what a tab holds besides the general ones. @return array<string, Component> */
    private function looseFields(array $components, string $tab = ''): array
    {
        $loose = [];
        foreach ($components as $i => $component) {
            if ($component instanceof Tabs) {
                /** @var list<Tabs\Tab> $pages */
                $pages = $component->getDefaultChildComponents();
                foreach ($pages as $page) {
                    // Paymenter's own name for the tab, before any translation.
                    $label = (function () { return is_string($this->label) ? $this->label : ''; })->call($page);
                    $loose += $this->looseFields($page->getDefaultChildComponents(), $label === 'General' ? '' : "tab:$label/");
                }
            } else {
                $loose[$tab . ($component instanceof Field ? $component->getName() : "part-$i")] = $component;
            }
        }

        return $loose;
    }

    protected function fillForm(): void
    {
        parent::fillForm();
        if ($this instanceof CreateRecord) {
            foreach (Guide::PREFILL as $name) {
                $value = request()->query($name);
                // As if chosen in the form: its own rules and saving still decide.
                if (is_string($value) && preg_match('/^\w{1,60}$/', $value) && array_key_exists($name, $this->data ?? [])) {
                    $this->data[$name] = $value;
                }
            }
            if (method_exists($this, 'takeUpDraft') && is_string($draft = request()->query('draft'))) {
                $this->takeUpDraft($draft);
            }
        }
    }

    protected function getHeaderActions(): array
    {
        $actions = parent::getHeaderActions();
        foreach ($actions as $action) {
            match ($action->getName()) {
                'audits' => $action->label(__('History'))->icon('ri-history-line'),
                'delete' => $action->icon('ri-delete-bin-line')->outlined(),
                default => $action->color('gray'),
            };
        }

        return $actions;
    }

    protected function getFormActions(): array
    {
        return $this instanceof CreateRecord ? [] : parent::getFormActions();
    }

    public function getTitle(): string|Htmlable
    {
        return $this instanceof CreateRecord ? __(Guide::THINGS[static::getResource()::getSlug()][2]) : $this->nameOfRecord();
    }

    private function nameOfRecord(): string
    {
        $record = $this->getRecord();
        $what = \Illuminate\Support\Str::ucfirst(static::getResource()::getModelLabel());

        return (string) match (true) {
            filled($record->name ?? null) => $record->name,
            $record instanceof \App\Models\Service => ($record->user->name ?? $what) . ': ' . ($record->product->name ?? '#' . $record->id),
            default => $what . ' ' . ($record->number ?? $record->code ?? $record->key ?? $record->getKey()),
        };
    }

    public function getHeading(): string|Htmlable|null
    {
        return $this->getTitle();
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    /** The page this one belongs to: a studio, or null for the resource's own list. @return ?class-string<\Filament\Pages\Page> */
    public function home(): ?string
    {
        return match (true) {
            $this->fromCenter => Integrations::class,
            in_array(static::getResource()::getSlug(), ['products', 'categories', 'config-options'], true) && Catalog::canAccess() => Catalog::class,
            default => null,
        };
    }

    /** The product as the shop will show it, from the answers so far. */
    public function shopCard(): array
    {
        $data = $this->data ?? [];
        $prices = [];
        foreach ((array) ($data['plan'] ?? []) as $plan) {
            $period = match ($plan['type'] ?? '') {
                'recurring' => '/ ' . ((int) ($plan['billing_period'] ?? 1) > 1 ? (int) $plan['billing_period'] . ' ' : '') . __($plan['billing_unit'] ?? 'month'), 'one-time' => __('once'), default => '' };
            if (($plan['type'] ?? '') === 'free') {
                $prices[] = [($plan['name'] ?? '') ?: __('Plan'), __('Free'), ''];
                continue;
            }
            foreach ((array) ($plan['pricing'] ?? []) as $price) {
                $prices[] = [($plan['name'] ?? '') ?: __('Plan'), is_numeric($price['price'] ?? null) ? Figures::money((float) $price['price'], $price['currency_code'] ?? null) : '—', $period];
            }
        }
        $text = $data['description'] ?? '';

        return ['name' => trim((string) ($data['name'] ?? '')), 'category' => Category::find($data['category_id'] ?? 0)?->name, 'server' => Server::find($data['server_id'] ?? 0)?->name,
            'text' => is_string($text) ? trim(strip_tags($text)) : trim(self::words($text)), 'prices' => $prices, 'hidden' => !empty($data['hidden']), 'stock' => $data['stock'] ?? null];
    }
}
