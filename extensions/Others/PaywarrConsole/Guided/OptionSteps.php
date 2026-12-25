<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\ConfigOptionResource;
use App\Models\ConfigOption;
use App\Models\ConfigOptionProduct;
use App\Models\Plan;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\Guide;
use Paymenter\Extensions\Others\PaywarrConsole\OptionSets;
use Paymenter\Extensions\Servers\Paywarr\Admin\OptionVariables;

/** What customers can add: the steps of a Custom Option, on its own page and in the panel beside a product. */
trait OptionSteps
{
    use PlanFields;

    /**
     * Paymenter's fields for an option, in steps.
     *
     * @param  array<string, mixed>  $loose
     * @param  \Closure(): list<string>  $servers  the integrations its products are delivered by; none: not known
     */
    private function optionSteps(array $loose, bool $new, \Closure $servers): array
    {
        $steps = $this->arrange($loose, Guide::THINGS['config-options'][3]);
        if (!class_exists(OptionVariables::class)) {
            return $steps;
        }
        foreach ($steps as $label => [, , , $fields]) {
            foreach ($fields as $i => $field) {
                if (!$field instanceof Field) {
                    continue;
                }
                match ($field->getName()) {
                    'paywarr_variable' => $steps[$label][3][$i] = $this->controls($new, $servers),
                    'env_variable' => $field->label('Name an integration reads')->placeholder('extra_backups')->columnSpanFull()->visible(fn (Get $get) => $this->advancedOption() || $get('paywarr_variable') === 'other'),
                    'name' => $field->label('What customers read')->placeholder(__('Request packages')),
                    'description' => $field->label('Explanation')->placeholder(__('Shown under the name'))->columnSpan(1),
                    'type' => $field instanceof Select ? $field->label('How they choose')->options(fn (Get $get) => self::types($get('paywarr_variable'))) : null,
                    'hidden' => $field->label('Hide it from customers'),
                    'upgradable' => $field->label('Can be changed later')->helperText('Customers can change their choice on a running subscription, and pay the difference.'),
                    'products' => $field->label('Products it belongs to')->placeholder('Choose products')->live(),
                    'Options' => $field instanceof Repeater ? $steps[$label][3][$i] = $this->choicesOf($field) : null,
                    default => null,
                };
            }
        }

        return $steps;
    }

    private function advancedOption(): bool
    {
        return method_exists($this, 'advanced') && $this->advanced();
    }

    /** What an option does is chosen from what the integrations read, never typed. A name of one's own stays possible. */
    private function controls(bool $new, \Closure $servers): Radio
    {
        $fitting = fn (?string $current) => OptionVariables::fitting($servers(), $current);

        return Radio::make('paywarr_variable')->label('What does it control?')->live()->dehydrated(false)->columnSpanFull()->extraAttributes(['class' => 'c-cards'])
            ->options(fn (?string $state) => array_map(fn (array $variable) => __($variable['label']), $fitting($state)) + ['other' => __('Something else')])
            ->descriptions(fn (?string $state) => array_map(fn (array $variable) => __($variable['about']), $fitting($state)) + ['other' => __('Another integration reads it, or only you do. You give it a name yourself.')])
            ->afterStateHydrated(fn (Radio $component, Get $get) => $component->state(OptionVariables::known($get('env_variable')) ?? (filled($get('env_variable')) ? 'other' : null)))
            ->required($new)
            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $state === 'other' ? $set('env_variable', null) : OptionVariables::chosen($state, $get, $set, $new));
    }

    /** @return array<string, string> Paymenter's types, as far as they suit what the option controls */
    private static function types(?string $variable): array
    {
        $types = ['select' => __('From a list'), 'radio' => __('With buttons'), 'slider' => __('On a slider'), 'checkbox' => __('Yes or no'), 'number' => __('They type a number'), 'text' => __('They type a text')];

        return isset(OptionVariables::all()[$variable]) ? array_intersect_key($types, array_flip(OptionVariables::all()[$variable]['types'])) : $types;
    }

    /** Paymenter's list of choices with its own fields, open, and with a plan ready for each period the products are sold in. */
    private function choicesOf(Repeater $native): Repeater
    {
        $fields = $native->getDefaultChildComponents();
        foreach ($fields = is_array($fields) ? $fields : [] as $field) {
            match (true) {
                $field instanceof Repeater => $this->planFields($field, $this->advancedOption(), true)->default(fn (Get $get) => $this->startPlans((array) $get('../../products'))),
                $field instanceof TextInput && $field->getName() === 'name' => $field->label('What customers read')->placeholder(null),
                $field instanceof TextInput && $field->getName() === 'env_variable' => $field->label('Value')->placeholder(null),
                default => null,
            };
        }

        return Repeater::make('Options')->relationship('children')->label('Choices')->addActionLabel('Add a choice')->columnSpanFull()->itemLabel(fn (array $state) => $state['name'] ?? null)
            ->visible(fn (Get $get) => in_array($get('type'), ['select', 'radio', 'slider', 'checkbox'], true))->cloneable()->reorderable()->orderColumn('sort')->columns(['md' => 2])
            ->minItems(1)->maxItems(fn (Get $get) => $get('type') === 'checkbox' ? 1 : null)->schema($fields)->hintAction($this->usualChoices());
    }

    /** @return list<array> a plan to fill the price into, for each period */
    private function startPlans(array $products): array
    {
        return array_map(fn (array $period) => ['name' => __($period[0]), 'type' => $period[1], 'billing_period' => $period[2], 'billing_unit' => $period[3],
            'pricing' => [(string) Str::uuid() => ['currency_code' => config('settings.default_currency'), 'price' => null, 'setup_fee' => null]]], $this->periods($products));
    }

    /** One choice per value the integration takes, named, with a price to fill in for each period the products are sold in. */
    private function usualChoices(): Action
    {
        return Action::make('usual')->label('Add the usual choices')->icon('ri-magic-line')
            ->visible(fn (Get $get) => OptionVariables::values($get('env_variable'), (array) $get('products')) !== [])
            ->action(function (Repeater $component, Get $get): void {
                $name = $get('env_variable');
                $names = OptionVariables::all()[OptionVariables::known($name)]['names'];
                $items = array_filter((array) $component->getRawState(), fn ($item) => filled($item['name'] ?? null) || filled($item['env_variable'] ?? null));
                $have = array_column($items, 'env_variable');
                foreach (OptionVariables::values($name, (array) $get('products')) as $i => $value) {
                    if (in_array($value, $have, true)) {
                        continue;
                    }
                    $items[$id = (string) Str::uuid()] = [];
                    $component->rawState($items);
                    $component->getChildSchema($id)->fill();
                    $items = $component->getRawState();
                    $items[$id] = ['name' => __($names[$value] ?? Str::ucfirst($value)), 'env_variable' => $value] + $items[$id];
                    if ($i === 0) {
                        // The first is what customers have without choosing.
                        $plan = array_key_first($items[$id]['plan']);
                        $items[$id]['plan'] = [$plan => ['name' => __('Free'), 'type' => 'free'] + $items[$id]['plan'][$plan]];
                    }
                }
                $component->rawState($items);
            });
    }

    /** The periods these products are sold in; a choice needs a price for each. @return list<array{0: string, 1: string, 2: int, 3: string}> */
    private function periods(array $products): array
    {
        $plans = $products !== [] ? Plan::whereIn('priceable_id', array_filter($products, 'is_numeric'))->where('priceable_type', (new Product())->getMorphClass())->get()->toArray() : array_values((array) ($this->data['plan'] ?? []));
        $periods = [];
        foreach ($plans as $plan) {
            if (($plan['type'] ?? '') !== 'free') {
                $periods[$plan['type'] . $plan['billing_period'] . $plan['billing_unit']] = [(string) ($plan['name'] ?? '') ?: 'Monthly', (string) $plan['type'], (int) ($plan['billing_period'] ?? 1) ?: 1, (string) ($plan['billing_unit'] ?? 'month') ?: 'month'];
            }
        }

        return array_values($periods) ?: [['Monthly', 'recurring', 1, 'month']];
    }

    /**
     * An option as the shop shows it: from the form, or from what is saved.
     *
     * @param  list<array{0: string, 1: string, 2: int, 3: string}>  $periods  what it has to have a price for
     * @return array{name: string, about: string, type: string, choices: list<array{name: string, price: string}>, missing: list<string>}
     */
    private function asCustomersSee(array $option, array $periods): array
    {
        $choices = $missing = [];
        foreach ((array) ($option['Options'] ?? []) as $choice) {
            $plans = array_values((array) ($choice['plan'] ?? []));
            $free = in_array('free', array_column($plans, 'type'), true);
            $price = '';
            foreach ($free ? [] : $periods as $i => [$label, $type, $every, $unit]) {
                $fits = array_values(array_filter($plans, fn (array $plan) => $type !== 'recurring' || ((int) ($plan['billing_period'] ?? 0) === $every && ($plan['billing_unit'] ?? '') === $unit)));
                $amount = array_values((array) ($fits[0]['pricing'] ?? []))[0] ?? null;
                if (!is_numeric($amount['price'] ?? null)) {
                    $missing[$label] = __($label);
                } elseif ($price === '') {
                    $price = '+ ' . Figures::money((float) $amount['price'], $amount['currency_code'] ?? null) . ($type === 'recurring' ? ' / ' . ($every > 1 ? "$every " : '') . __($unit) : '');
                }
            }
            $choices[] = ['name' => trim((string) ($choice['name'] ?? '')), 'price' => $price];
        }

        return ['name' => trim((string) ($option['name'] ?? '')), 'about' => trim((string) ($option['description'] ?? '')), 'type' => (string) ($option['type'] ?? 'select'), 'choices' => $choices, 'missing' => array_values($missing)];
    }

    /** A saved option in the shape of the form. */
    private static function asForm(ConfigOption $option): array
    {
        return ['Options' => $option->children->map(fn (ConfigOption $choice) => ['name' => $choice->name, 'plan' => $choice->plans->map(fn (Plan $plan) => ['pricing' => $plan->prices->toArray()] + $plan->toArray())->all()])->all()] + $option->toArray();
    }

    /** Beside a product: a new option, all of another product's, or a set. @return list<Action> */
    private function optionActions(): array
    {
        $add = function (array $ids): void {
            $this->data['option_ids'] = array_values(array_unique([...array_map('intval', (array) ($this->data['option_ids'] ?? [])), ...array_map('intval', $ids)]));
        };

        return [
            Action::make('newOption')->label('New option')->icon('ri-add-line')->slideOver()->modalWidth('3xl')->visible(fn () => ConfigOptionResource::canCreate())
                ->modalHeading(__('New option'))->modalDescription(__('It is added to this product, and can be used on others too.'))->modalSubmitActionLabel(__('Create'))->model(ConfigOption::class)
                ->schema(function (Schema $schema): array {
                    $loose = $this->looseFields(ConfigOptionResource::form(Schema::make($this)->model(ConfigOption::class))->getComponents(withHidden: true));
                    unset($loose['products']);
                    $steps = $this->optionSteps($loose, true, fn () => array_filter([$this->server()?->extension]));

                    return array_map(fn (string $label, array $step) => Section::make(__($label))->description(__($step[1]))->icon($step[0])->columns($step[2])->schema($step[3]), array_keys($steps), $steps);
                })
                ->action(function (array $data, Schema $schema) use ($add): void {
                    abort_unless(ConfigOptionResource::canCreate(), 403);
                    $option = ConfigOption::create(array_intersect_key($data, array_flip(['name', 'description', 'env_variable', 'type', 'hidden', 'upgradable'])));
                    $schema->model($option)->saveRelationships();
                    $add([$option->id]);
                    Notification::make()->success()->title(__(':name is ready', ['name' => $option->name]))->send();
                }),
            Action::make('sameOptions')->label('From a set or a product')->icon('ri-stack-line')->modalWidth('lg')
                ->visible(fn () => OptionSets::all() !== [] || ConfigOptionProduct::exists())
                ->modalHeading(__('Add several options at once'))->modalSubmitActionLabel(__('Add them'))
                ->schema([Select::make('from')->label('Options from')->required()->searchable()->options(fn () => array_filter([
                    __('Sets') => array_combine(array_map(fn (string $name) => "set:$name", array_keys(OptionSets::all())), array_keys(OptionSets::all())),
                    __('Products') => Product::whereIn('id', ConfigOptionProduct::select('product_id'))->orderBy('name')->get()->mapWithKeys(fn (Product $product) => ["product:$product->id" => $product->name])->all(),
                ]))])
                ->action(function (array $data) use ($add): void {
                    [$sort, $which] = explode(':', $data['from'], 2);
                    $add($sort === 'set' ? OptionSets::all()[$which] ?? [] : ConfigOptionProduct::where('product_id', $which)->pluck('config_option_id')->all());
                }),
            Action::make('keepSet')->label('Save as a set')->icon('ri-save-3-line')->modalWidth('md')->visible(fn () => count((array) ($this->data['option_ids'] ?? [])) > 1 && ConfigOptionResource::canCreate())
                ->modalHeading(__('Save these options as a set'))->modalDescription(__('Other products can then get all of them at once.'))->modalSubmitActionLabel(__('Save'))
                ->schema([TextInput::make('name')->label('Name of the set')->required()->maxLength(60)])
                ->action(function (array $data): void {
                    abort_unless(ConfigOptionResource::canCreate(), 403);
                    OptionSets::put($data['name'], (array) $this->data['option_ids']);
                    Notification::make()->success()->title(__('Set saved'))->send();
                }),
        ];
    }
}
