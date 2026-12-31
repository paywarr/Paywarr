<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\CategoryResource;
use App\Admin\Resources\ConfigOptionResource;
use App\Classes\FilamentInput;
use App\Helpers\ExtensionHelper;
use App\Models\ConfigOption;
use App\Models\ConfigOptionProduct;
use App\Models\Product;
use App\Models\Server;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Explain;
use Paymenter\Extensions\Others\PaywarrConsole\Modes;
use Paymenter\Extensions\Others\PaywarrConsole\Quick;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrCapacity;
use Paymenter\Extensions\Servers\Paywarr\Admin\ProductServerFields;
use Paymenter\Extensions\Servers\Paywarr\MediaServers;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\ProductKinds;
use Throwable;

/**
 * The steps of a product, on Paymenter's own create and edit page. What it is decides what is asked: the settings come
 * from the server that delivers it, and what is not shown keeps its value.
 */
trait ProductSteps
{
    use CategorySteps;
    use Modes;
    use OptionSteps;

    /** A product nothing delivers, and one that another service server delivers. */
    private const OTHER_KINDS = ['own' => ['name' => 'You deliver it yourself', 'about' => 'No server does anything. You see the order and take it from there.'], 'other' => ['name' => 'Another service', 'about' => 'One of the shop’s other servers delivers it.']];

    /** Where each setting is asked for. "more": only in Advanced, or when it is already in use. */
    private const PLACES = [
        'Servers and integrations' => ['additional_server_ids' => '', 'seerr_included' => '', 'direct_arr_requests' => 'more', 'requests_radarr' => '', 'requests_sonarr' => '', 'request_server_ids' => 'more', 'discord_role_id' => 'discord'],
        'Terms' => ['trial_days' => 'trial', 'gift_months' => 'gift', 'extra_requests' => 'requests'],
        'Access and limits' => ['server_ids' => '', 'silo_access_group_id' => '', 'library_ids' => '', 'additional_library_ids' => '', 'max_streams' => '', 'extra_users_max' => '', 'extra_users_share_streams' => 'more', 'link_lifetime' => 'more', 'login_url' => 'more'],
        'Availability' => ['require_discord' => 'discord'],
    ];

    /** Kinds that give nobody access themselves, so they have no libraries or limits. */
    private const CODES = ['gift', 'requests'];

    #[Locked]
    public array $optionsBefore = [];

    private static function knows(): bool
    {
        return class_exists(ProductKinds::class);
    }

    private function kind(): string
    {
        return (string) ($this->data['kind'] ?? 'access');
    }

    private function server(): ?Server
    {
        return Server::find($this->data['server_id'] ?? 0);
    }

    private function kindOf(?Server $server, array $settings): string
    {
        return $server === null ? 'own' : ($server->extension === 'Paywarr' ? ProductKinds::of($settings) : 'other');
    }

    /** @return array<string, string> the servers that can deliver a product of this kind */
    private static function servers(string $kind): array
    {
        return Server::where('extension', $kind === 'other' ? '!=' : '=', 'Paywarr')->orderBy('name')->pluck('name', 'id')->all();
    }

    protected function steps(array $loose): array
    {
        if (!self::knows()) {
            return $this->plainSteps($loose);
        }
        $new = $this instanceof CreateRecord;
        $steps = $this->plainSteps(array_filter($loose, fn (string $name) => !str_starts_with($name, 'tab:Server/'), ARRAY_FILTER_USE_KEY));
        foreach ($steps as $label => [, , , $fields]) {
            foreach ($fields as $i => $field) {
                $this->say($field);
                if ($field instanceof Field && $field->getName() === 'email_template' && !$this->advanced() && blank($this->data['email_template'] ?? null)) {
                    $steps[$label][3][$i] = self::unseen($field);
                }
            }
        }
        $steps['Category and type'][3][] = $this->kinds();
        $steps['Servers and integrations'][3] = $this->kind() === 'own' ? [] : [$this->deliveredBy()];
        foreach ($this->settingFields() as $label => $fields) {
            array_push($steps[$label][3], ...$fields);
        }
        if ($this->kind() !== 'access') {
            // Changing to another product is for memberships.
            $steps['Terms'][3] = array_values(array_filter($steps['Terms'][3], fn ($field) => !$field instanceof Select || $field->getName() !== 'upgrades' || filled($this->data['upgrades'] ?? null)));
        }
        $steps['Options'][3] = $this->options();
        foreach ($steps as $label => [, , , $fields]) {
            if ($fields !== [] && array_filter($fields, fn ($field) => !$field instanceof Hidden) === []) {
                // Nothing to ask here: what is saved goes along with a step that is always there.
                array_push($steps['Category and type'][3], ...array_values($fields));
                $steps[$label][3] = [];
            }
        }
        if ($new) {
            // Whether it is for sale is the last thing decided.
            foreach ($steps['Availability'][3] as $i => $field) {
                if ($field instanceof Field && $field->getName() === 'hidden') {
                    unset($steps['Availability'][3][$i]);
                    $steps['Look it over'] = ['', '', 1, [$field]];
                }
            }
        }

        return $steps;
    }

    /** Paymenter's own fields, in the words of this page. */
    private function say(mixed $field): void
    {
        if (!$field instanceof Field) {
            return;
        }
        if ($field instanceof Repeater) {
            $this->planFields($field, $this->advanced());

            return;
        }
        match ($field->getName()) {
            'slug' => $field->label('Address in the shop')->helperText('Follows the name. It is the last part of the product’s address.'),
            'description' => $field->helperText('What customers get, in a sentence or two.'),
            'stock' => $this->stock($field),
            'per_user_limit' => self::hint($field, 'No limit')->label('Most per customer'),
            'allow_quantity' => !$field instanceof Select ? null : $field->label('Can customers buy several?')->options(['disabled' => __('No'), 'separated' => __('Yes, each on its own'), 'combined' => __('Yes, as one with a number')]),
            'hidden' => $field->label('Keep it out of the shop')->hint(null)->helperText('Nobody can see or buy it until you take this away.'),
            'email_template' => $field->label('Extra text in the mail about the order')->hint(null),
            'upgrades' => self::hint($field, 'Choose products')->label('Customers can change to')->helperText('Customers with this product can move to these themselves, and pay the difference.'),
            'image' => $field->helperText('Shown with the product in the shop.'),
            default => null,
        };
        if ($field instanceof Select && $field->getName() === 'category_id') {
            $field->label('Category')->createOptionForm(fn () => array_map($this->sayCategory(...), array_values($this->looseFields(CategoryResource::form(Schema::make($this))->getComponents(withHidden: true)))))
                ->createOptionAction(fn ($action) => $action->label(__('New category'))->slideOver()->modalWidth('2xl')->modalHeading(__('New category'))->visible(CategoryResource::canCreate()));
        }
    }

    /** One place for the number: with a maximum on the media server, Paywarr fills it in and it cannot be typed here. */
    private function stock(Field $field): void
    {
        $id = (int) (($this->record ?? null)?->getKey() ?? 0);
        self::hint($field, 'No limit')->label('In stock');
        if ($id > 0 && Paywarr::stockIsManaged($id)) {
            $field->disabled()->helperText(new HtmlString(e(__('Filled in by Paywarr: the free seats under the maximum of its media server.')) . (PaywarrCapacity::canAccess() ? ' <a style="text-decoration: underline" href="' . e(PaywarrCapacity::getUrl()) . '">' . e(__('See the maximum')) . '</a>' : '')));

            return;
        }
        $field->helperText('How many more can be sold. At 0 it is sold out and customers can join the waiting list. Empty: no limit. A maximum on the media server replaces this number.');
    }

    private function kinds(): Radio
    {
        $kinds = ProductKinds::ALL + self::OTHER_KINDS;
        if ($this->kind() !== 'other' && self::servers('other') === []) {
            unset($kinds['other']);
        }

        return Radio::make('kind')->label('What is it?')->options(array_column(array_map(fn (string $kind, array $about) => [$kind, __($about['name'])], array_keys($kinds), $kinds), 1, 0))->descriptions(array_map(fn (array $about) => __($about['about']), $kinds))
            ->default('access')->required()->live()->dehydrated(false)->extraAttributes(['class' => 'c-cards'])->columnSpanFull()->afterStateUpdated(fn (?string $state, ?string $old) => $this->kindChosen((string) $state, (string) $old));
    }

    private function deliveredBy(): Select
    {
        $kind = $this->kind();
        $field = Select::make('server_id')->label($kind === 'other' ? 'Server' : 'Media server')->options(fn () => self::servers($kind))->searchable()->required()->live()->columnSpanFull()
            ->helperText($kind === 'other' ? 'It delivers what customers buy.' : 'Customers get access here. Its usual libraries and limits are filled in for you.')->afterStateUpdated(fn () => $this->startSettings());

        return $kind === 'other' ? $field : $field->hintAction(Quick::server(function (Server $server): void {
            $this->data['server_id'] = $server->id;
            $this->startSettings();
        }));
    }

    /** @return array<string, list<Component>> step => what the chosen server lets a product decide */
    private function settingFields(): array
    {
        $server = $this->server();
        if ($server === null || $this->kind() === 'own') {
            return [];
        }
        $values = (array) ($this->data['settings'] ?? []);
        try {
            $about = array_column(ExtensionHelper::getProductConfigOnce($server, $values), null, 'name');
            $fields = [];
            foreach ($about as $name => $setting) {
                $fields[] = FilamentInput::convert(['name' => "settings.$name"] + $setting);
            }
        } catch (Throwable $e) {
            report($e);

            return ['Servers and integrations' => [Text::make(__('This server could not say what a product can decide. Look at its connection, and try again.'))->columnSpanFull()]];
        }
        if ($server->extension !== 'Paywarr') {
            return ['Servers and integrations' => $fields];
        }

        $placed = array_fill_keys(array_keys(self::PLACES), []);
        $left = ProductServerFields::named($server, $fields, $values);
        foreach (self::PLACES as $step => $names) {
            foreach ($names as $name => $when) {
                $field = $left["settings.$name"] ?? null;
                unset($left["settings.$name"]);
                if ($field instanceof Field) {
                    $placed[$step][] = $this->asked($name, $when, $about[$name], $values) ? $this->worded($name, $field, $about[$name], $server) : self::unseen($field);
                }
            }
        }
        // The kind of product is chosen by its card; what another version adds is asked for with the limits.
        foreach ($left as $name => $field) {
            $placed['Access and limits'][] = $name === 'settings.free_access' ? self::unseen($field) : $field;
        }

        if (($about['library_ids']['type'] ?? '') === 'text' && !in_array($this->kind(), self::CODES, true)) {
            array_unshift($placed['Access and limits'], Text::make(__('The server does not answer, so its libraries cannot be shown. What was chosen earlier stays.'))->columnSpanFull());
        }

        return $placed;
    }

    private function asked(string $name, string $when, array $about, array $values): bool
    {
        $kind = $this->kind();
        $set = !in_array($values[$name] ?? null, [null, '', false, '0', 0, [], $about['default'] ?? null], true);

        return match (true) {
            // The server does not answer: what was chosen stays, and is not shown as raw numbers.
            in_array($name, ['server_ids', 'library_ids', 'additional_library_ids'], true) && ($about['type'] ?? '') === 'text' => false,
            in_array($when, ['trial', 'gift', 'requests'], true) => $kind === $when,
            in_array($kind, self::CODES, true) => false,
            $when === 'more' => $set || $this->advanced(),
            $when === 'discord' => $set || self::discord(),
            default => true,
        };
    }

    private static function discord(): bool
    {
        $settings = Paywarr::globalSettings() ?? [];

        return filled($settings['discord_bot_token'] ?? null) && filled($settings['discord_guild_id'] ?? null);
    }

    /** Not shown, but saved as it is: Paymenter empties a setting its form does not send. */
    private static function unseen(Field $field): Hidden
    {
        return $field instanceof Hidden ? $field : Hidden::make($field->getName());
    }

    private function worded(string $name, Field $field, array $about, Server $server): Field
    {
        $silo = (new Paywarr(Paywarr::serverSettings($server)))->backendKind() === 'silo';
        if ($name === 'library_ids') {
            $field = CheckboxList::make('settings.library_ids')->label('Libraries')->options(Explain::withGone(array_column($about['options'] ?? [], 'label', 'value'), $this->data['settings']['library_ids'] ?? null))->columns(['md' => 2])->bulkToggleable()->columnSpanFull()
                ->helperText('None chosen: customers get every library the server gives.');
        } elseif ($words = Explain::setting($name, $silo)) {
            $field->helperText($words);
        }
        if (in_array($name, ['trial_days', 'gift_months', 'extra_requests'], true)) {
            $field->label(['trial_days' => 'Days', 'gift_months' => 'Months', 'extra_requests' => 'Requests'][$name])->required();
        }

        return $field;
    }

    /** @return list<Component> */
    private function options(): array
    {
        if (!ConfigOptionResource::canAccess()) {
            return [];
        }
        /** @var view-string $choices Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $choices = 'paywarr-console::parts.choices';

        return [
            Select::make('option_ids')->label('What customers can choose')->multiple()->searchable()->live()->dehydrated(false)->placeholder('Nothing extra')
                ->options(fn () => ConfigOption::whereNull('parent_id')->orderBy('sort')->get()->mapWithKeys(fn (ConfigOption $option) => [$option->id => $option->name . ($option->hidden ? ' (' . __('hidden') . ')' : '')])->all())
                ->helperText('Used on as many products as you like. A change to an option is a change on all of them.')->hintActions($this->optionActions(fn () => array_filter([$this->server()?->extension]))),
            View::make($choices)->viewData(['options' => fn () => $this->chosenOptions()]),
        ];
    }

    /** @return list<array> */
    private function chosenOptions(): array
    {
        return ConfigOption::whereKey(array_filter((array) ($this->data['option_ids'] ?? []), 'is_numeric'))->with('children.plans.prices')->orderBy('sort')->get()
            ->map(fn (ConfigOption $option) => $this->asCustomersSee(self::asForm($option), $this->periods([])))->values()->all();
    }

    /** The settings a product on the chosen server starts with. */
    private function startSettings(): void
    {
        $server = $this->server();
        $before = (array) ($this->data['settings'] ?? []);
        $this->data['settings'] = [];
        if ($server !== null) {
            try {
                foreach (ExtensionHelper::getProductConfigOnce($server, []) as $setting) {
                    $this->data['settings'][$setting['name']] = $setting['default'] ?? (empty($setting['multiple']) ? null : []);
                }
            } catch (Throwable $e) {
                report($e); // Said on the page, where the fields would have been.
            }
            if ($server->extension === 'Paywarr') {
                $marks = array_filter(array_column(ProductKinds::ALL, 'mark'));
                $this->data['settings'] = ProductKinds::make($this->kind(), array_intersect_key($before, array_flip($marks)) + MediaServers::defaults($server) + $this->data['settings']);
            }
        }
        $this->cacheSchema('form', null);
    }

    private function kindChosen(string $kind, string $old): void
    {
        $can = $kind === 'own' ? [] : self::servers($kind);
        if (!isset($can[$this->data['server_id'] ?? 0])) {
            $this->data['server_id'] = count($can) === 1 ? array_key_first($can) : null;
            $this->startSettings();
        }
        if (isset(ProductKinds::ALL[$kind])) {
            $this->data['settings'] = ProductKinds::make($kind, (array) ($this->data['settings'] ?? []));
        }
        if ($this instanceof CreateRecord) {
            $this->suggest($kind, $old);
        }
        $this->cacheSchema('form', null);
    }

    /** What usually goes with this kind, where nothing else has been chosen. */
    private function suggest(string $kind, string $old): void
    {
        $was = ProductKinds::ALL[$old] ?? null;
        $about = ProductKinds::ALL[$kind] ?? ['plan' => ['Standard', 'one-time'], 'fields' => []];
        $plans = (array) ($this->data['plan'] ?? []);
        $first = array_key_first($plans);
        if (count($plans) === 1 && in_array($plans[$first]['name'] ?? '', ['', null, $was ? __($was['plan'][0]) : null, __('Standard')], true)) {
            $this->data['plan'][$first] = ['name' => __($about['plan'][0]), 'type' => $about['plan'][1]] + $plans[$first];
        }
        $start = ['per_user_limit' => null, 'allow_quantity' => 'separated'];
        foreach ($start as $name => $default) {
            if (in_array($this->data[$name] ?? null, [null, '', $default, $was['fields'][$name] ?? $default], true)) {
                $this->data[$name] = $about['fields'][$name] ?? $default;
            }
        }
    }

    /** The options belong to the product, and are kept on the options' own table. */
    private function keepOptions(Product $product): void
    {
        if (!ConfigOptionResource::canAccess()) {
            return;
        }
        $now = array_map('intval', array_filter((array) ($this->data['option_ids'] ?? []), 'is_numeric'));
        $may = fn (array $ids) => ConfigOption::whereNull('parent_id')->whereKey($ids)->get()->filter(fn (ConfigOption $option) => ConfigOptionResource::canEdit($option))->modelKeys();
        foreach ($may(array_diff($now, $this->optionsBefore)) as $id) {
            ConfigOptionProduct::firstOrCreate(['config_option_id' => $id, 'product_id' => $product->id]);
        }
        foreach ($may(array_diff($this->optionsBefore, $now)) as $id) {
            ConfigOptionProduct::where(['config_option_id' => $id, 'product_id' => $product->id])->get()->each->delete();
        }
        $this->optionsBefore = ConfigOptionProduct::where('product_id', $product->id)->pluck('config_option_id')->all();
    }
}
