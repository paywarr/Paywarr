<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Models\Category;
use App\Models\Server;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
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
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Guide;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Throwable;

/**
 * Turns one of Paymenter's own create or edit pages into the console's flow. The page keeps its fields,
 * validation, authorization, header actions, relations and saving; only the order and the frame are new.
 */
trait Guided
{
    /** Opened from the Integration Center: the way back leads there. */
    #[Locked]
    public bool $fromCenter = false;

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
        [, , , $guide] = Guide::THINGS[static::getResource()::getSlug()];
        $loose = $this->looseFields(parent::form(Schema::make($this))->getComponents(withHidden: true));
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
        $steps = array_filter($steps, fn (array $step) => $step[3] !== []);

        if (!$this instanceof CreateRecord) {
            return $schema->columns(1)->components(array_map(fn (string $label, array $step) => Section::make(__($label))->description(__($step[1]))->icon($step[0])->columns($step[2])->schema($step[3])->aside(), array_keys($steps), $steps));
        }

        /** @var view-string $review Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $review = 'paywarr-console::parts.review';

        return $schema->columns(1)->components([
            Wizard::make([
                ...array_map(fn (string $label, array $step) => Step::make(__($label))->icon($step[0])->description(__($step[1]))->columns($step[2])->schema($step[3]), array_keys($steps), $steps),
                Step::make(__('Look it over'))->icon('ri-check-double-line')->description(__('Everything on one page'))->schema([View::make($review)->viewData(['review' => fn () => $this->answers()])]),
            ])->submitAction(new HtmlString('<button type="submit" class="c-button is-main" wire:loading.attr="disabled" wire:target="create">' . e(__('Create')) . '</button>')),
        ]);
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

    /** The answers so far, in words. Secrets are never repeated. @return list<array{0: string, 1: string, 2: bool}> question, answer, whether it is missing */
    public function answers(): array
    {
        /** @var list<array{0: string, 1: string, 2: bool}> $answers */
        $answers = [];
        foreach ($this->form->getFlatFields(withHidden: false) as $path => $field) {
            // The rows of a list are told by the list itself.
            if ($field instanceof Repeater || substr_count((string) $path, '.') > 1) {
                if ($field instanceof Repeater && substr_count((string) $path, '.') === 0) {
                    $answers[] = [(string) $field->getLabel(), trans_choice('{0} none|{1} one|[2,*] :count', count((array) $field->getState())), false];
                }
                continue;
            }
            try {
                $state = $field->getState();
                $words = match (true) {
                    $field instanceof TextInput && $field->isPassword() => filled($state) ? __('Filled in') : '',
                    $field instanceof FileUpload => filled($state) ? __('Chosen') : '',
                    is_bool($state) => $state ? __('Yes') : __('No'),
                    method_exists($field, 'getOptionLabel') && filled($state) && !is_array($state) => (string) ($field->getOptionLabel() ?? $state),
                    is_array($state) => trim(self::words($state)),
                    default => trim(strip_tags((string) $state)),
                };
                $answers[] = [trim(strip_tags((string) $field->getLabel())), \Illuminate\Support\Str::limit($words, 140), $words === '' && $field->isRequired()];
            } catch (Throwable $e) {
                report($e);
            }
        }

        $told = [];
        foreach ($answers as $answer) {
            if ($answer[1] !== '' || $answer[2]) {
                $told[] = $answer;
            }
        }

        return $told;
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

    /** The words of a list, or of the rich text editor's document. */
    private static function words(mixed $node): string
    {
        return is_array($node) ? ($node['text'] ?? implode(isset($node['content']) ? ' ' : ', ', array_filter(array_map(self::words(...), $node['content'] ?? $node)))) : (is_scalar($node) ? (string) $node : '');
    }
}
