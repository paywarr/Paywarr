<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Livewire;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ProductResource\Pages\CreateProduct;
use App\Models\Category;
use App\Models\Server;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;

/**
 * Paymenter's own product creation, with the same fields, validation and saving, asked in the order a shop
 * thinks. Fields are moved by name; one this class does not know stays, in the last step.
 */
class Composer extends CreateProduct
{
    protected string $view = 'paywarr-console::composer';

    /** Step => [icon, what it settles, its General fields]. */
    private const STEPS = [
        'What it is' => ['ri-price-tag-3-line', 'Name, category and what customers read', ['name', 'slug', 'category_id', 'image', 'description']],
        'What it costs' => ['ri-money-dollar-circle-line', 'Plans, periods and currencies', []],
        'What they get' => ['ri-server-line', 'The service that delivers it', []],
        'Who can buy' => ['ri-door-open-line', 'Stock, limits and upgrades', ['stock', 'per_user_limit', 'allow_quantity', 'hidden', 'email_template']],
    ];

    public function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (ProductResource::form(Schema::make($this))->getComponents(withHidden: true) as $component) {
            if ($component instanceof Tabs) {
                foreach ($component->getDefaultChildComponents() as $tab) {
                    $tabs[(string) $tab->getLabel()] = $tab->getDefaultChildComponents();
                }
            }
        }
        $general = [];
        foreach ($tabs['General'] ?? [] as $field) {
            $general[$field instanceof Field ? $field->getName() : spl_object_id($field)] = $field;
        }
        $steps = [];
        foreach (self::STEPS as $label => [$icon, $about, $names]) {
            $fields = [];
            foreach ($names as $name) {
                if (isset($general[$name])) {
                    $fields[] = $general[$name];
                    unset($general[$name]);
                }
            }
            $steps[$label] = [$icon, $about, $fields];
        }
        array_push($steps['What it costs'][2], ...($tabs['Pricing'] ?? []));
        array_push($steps['What they get'][2], ...($tabs['Server'] ?? []));
        array_push($steps['Who can buy'][2], ...($tabs['Upgrades'] ?? []), ...array_values($general));
        foreach (array_diff_key($tabs, array_flip(['General', 'Pricing', 'Server', 'Upgrades'])) as $other) {
            array_push($steps['Who can buy'][2], ...$other);
        }

        return $schema->components([
            Wizard::make([
                ...array_map(fn (string $label, array $step) => Step::make(__($label))->icon($step[0])->description(__($step[1]))->columns($step[2] !== [] && $step[2][0] instanceof Field && $step[2][0]->getName() !== 'plan' && $label !== 'What they get' ? 2 : 1)->schema($step[2]), array_keys($steps), $steps),
                Step::make(__('Look it over'))->icon('ri-check-double-line')->description(__('Everything on one page'))
                    ->schema([View::make('paywarr-console::parts.review')->viewData(['review' => fn () => $this->review()])]),
            ])->skippable(false)->persistStepInQueryString('step')
                ->submitAction(new HtmlString('<button type="submit" class="c-button is-main" wire:loading.attr="disabled">' . e(__('Create product')) . '</button>')),
        ])->columns(1);
    }

    protected function getFormActions(): array
    {
        return [];
    }

    /** What the shop will show, from the answers so far. */
    public function preview(): array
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
                $amount = $price['price'] ?? null;
                $prices[] = [($plan['name'] ?? '') ?: __('Plan'), is_numeric($amount) ? Figures::money((float) $amount, $price['currency_code'] ?? null) : '—', $period];
            }
        }
        $text = $data['description'] ?? '';

        return ['name' => trim((string) ($data['name'] ?? '')), 'category' => Category::find($data['category_id'] ?? 0)?->name, 'server' => Server::find($data['server_id'] ?? 0)?->name,
            'text' => is_string($text) ? trim(strip_tags($text)) : trim(self::plain($text)), 'prices' => $prices, 'hidden' => !empty($data['hidden']),
            'stock' => $data['stock'] ?? null, 'limit' => $data['per_user_limit'] ?? null];
    }

    /** @return list<array{0: string, 1: string, 2: bool}> what, answer, whether it needs a look */
    public function review(): array
    {
        $p = $this->preview();

        return [
            [__('Name'), $p['name'] ?: '—', $p['name'] === ''],
            [__('Category'), $p['category'] ?? '—', $p['category'] === null],
            [__('Price'), implode(', ', array_map(fn ($price) => trim("$price[0]: $price[1] $price[2]"), $p['prices'])) ?: '—', $p['prices'] === []],
            [__('Delivered by'), $p['server'] ?? __('Nothing automatic: you deliver it yourself'), false],
            [__('Stock'), filled($p['stock']) ? (string) $p['stock'] : __('Unlimited'), false],
            [__('Per customer'), filled($p['limit']) ? (string) $p['limit'] : __('Unlimited'), false],
            [__('In the shop'), $p['hidden'] ? __('Hidden: only people with the link') : __('Visible as soon as it is created'), false],
        ];
    }

    /** The words of the rich text editor's document. */
    private static function plain(mixed $node): string
    {
        return is_array($node) ? ($node['text'] ?? implode(' ', array_map(self::plain(...), $node['content'] ?? []))) : '';
    }
}
