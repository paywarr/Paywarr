<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Models\Product;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * The names a Config Option can carry, for the people who set them up: what each does, what it takes and which
 * products it works on. Another extension adds its own by listening to EVENT and returning a list in the shape of
 * own(); only `label` is required there; `name` is
 * what customers read until the admin writes something else. A name that is not listed can still be typed.
 */
final class OptionVariables
{
    public const EVENT = 'paywarr.option-variables';

    /** Names read as another one: written before 1.18.1, still working. */
    private const ALIASES = [Paywarr::SEERR_OPTION => Paywarr::REQUESTS_OPTION];

    /**
     * server: the integration that reads it (null: any); types: Paymenter's option types that suit it; values: offered
     * while typing a choice, or a closure given the chosen products; check: null when a value works, else what is wrong;
     * names: what customers may read for a value; note: what the chosen products still need.
     */
    private static function own(): array
    {
        return [
            Paywarr::REQUESTS_OPTION => [
                'label' => 'Requests and request limits', 'name' => 'Request packages', 'group' => 'Requests', 'server' => 'Paywarr', 'types' => ['select', 'radio', 'slider'],
                'about' => 'Sells requests in Seerr, or in Silo on a Silo server. Seerr applies the limit separately to movies and TV seasons; Silo applies one limit.',
                'takes' => 'A number of requests per number of days such as 10/30, or unlimited, yes (the server\'s own limit) or no.',
                'default' => 'Without a choice, the product\'s own setting decides.',
                'values' => ['no', '10/30', '25/30', 'unlimited', 'yes'],
                'names' => ['no' => 'No requests', '10/30' => '10 every 30 days', '25/30' => '25 every 30 days', 'unlimited' => 'Unlimited', 'yes' => 'Standard'],
                'check' => fn (string $value) => Paywarr::requestPackagePlan($value) !== null || in_array(strtolower($value), ['no', 'nej', 'n', 'none', '0', 'false', 'off'], true)
                    ? null : 'Use a limit such as 10/30, or unlimited, yes or no.',
            ],
            Paywarr::MEDIA_OPTION => [
                'label' => 'Choice of media server', 'name' => 'Media server', 'group' => 'Media servers', 'server' => 'Paywarr', 'types' => ['select', 'radio'],
                'about' => 'Lets customers choose which of the product\'s media servers they get.',
                'takes' => 'A server type (plex, jellyfin or emby), a server\'s name or ID, several with a comma between, or all.',
                'default' => 'Without a choice, customers get every server on the product.',
                'values' => ['all', 'plex', 'jellyfin', 'emby'],
                'names' => ['all' => 'All of them', 'plex' => 'Plex', 'jellyfin' => 'Jellyfin', 'emby' => 'Emby'],
                'note' => fn (Product $product, array $settings) => count(is_array($ids = $settings['server_ids'] ?? []) ? $ids : (json_decode((string) $ids, true) ?: [])) > 1
                    ? null : 'has one media server, so there is nothing to choose.',
            ],
            Paywarr::EXTRA_USERS_OPTION => [
                'label' => 'Extra users', 'group' => 'Users', 'server' => 'Paywarr', 'types' => ['select', 'radio', 'slider'],
                'about' => 'Sells more users on the same subscription. Each gets an invitation of their own.',
                'takes' => 'A whole number, 0 or more.',
                'default' => 'Without a choice, there are no extra users.',
                'values' => fn (array $products) => array_map('strval', range(0, max([3, ...array_map(fn ($product) => (int) ($product['settings']['extra_users_max'] ?? 0), $products)]))),
                'names' => ['0' => 'Only me', '1' => '1 more', '2' => '2 more', '3' => '3 more', '4' => '4 more', '5' => '5 more', '6' => '6 more', '7' => '7 more'],
                'check' => fn (string $value) => ctype_digit($value) ? null : 'Use a whole number, 0 or more.',
                'note' => fn (Product $product, array $settings) => (int) ($settings['extra_users_max'] ?? 0) > 0
                    ? null : 'allows no extra users yet. Set "Extra users: at most" on the product.',
            ],
        ];
    }

    /** @return array<string, array> name => what it is; Paywarr's own first and never replaced */
    public static function all(): array
    {
        $all = self::own();
        foreach (array_filter(Event::dispatch(self::EVENT) ?? [], 'is_array') as $more) {
            foreach ($more as $name => $variable) {
                if (is_string($name) && !isset(self::ALIASES[$name]) && is_array($variable) && ($variable['label'] ?? '') !== '') {
                    $all[$name] ??= $variable;
                }
            }
        }

        return array_map(fn (array $variable) => $variable + ['group' => 'Other', 'server' => null, 'types' => ['select', 'radio', 'slider', 'checkbox', 'text', 'number'],
            'about' => '', 'takes' => '', 'default' => '', 'values' => [], 'names' => [], 'check' => null, 'note' => null], $all);
    }

    /** The listed name behind what is typed, or null. */
    public static function known(?string $name): ?string
    {
        $name = trim((string) $name);
        $name = self::ALIASES[$name] ?? $name;

        return isset(self::all()[$name]) ? $name : null;
    }

    /** Group => name => label, for these products; the one in use is always there. */
    public static function choices(array $productIds, ?string $current = null): array
    {
        $groups = [];
        foreach (self::fitting(array_column(self::products($productIds), 'server'), $current) as $name => $variable) {
            $groups[(string) __($variable['group'])][$name] = __($variable['label']) . ' (' . $name . ')';
        }

        return $groups;
    }

    /** What an option can control on products these integrations deliver; none named: everything. @return array<string, array> */
    public static function fitting(array $servers, ?string $current = null): array
    {
        return array_filter(self::all(), fn (array $variable, string $name) => $name === $current || !$servers || $variable['server'] === null || in_array($variable['server'], $servers, true), ARRAY_FILTER_USE_BOTH);
    }

    /** What to type for a choice: offered, never forced. */
    public static function values(?string $name, array $productIds): array
    {
        $values = self::all()[self::known($name)]['values'] ?? [];

        return $values instanceof Closure ? $values(self::products($productIds)) : $values;
    }

    /** What is wrong with a value, or null. */
    public static function problem(?string $name, ?string $value): ?string
    {
        $check = self::all()[self::known($name)]['check'] ?? null;

        return $check && trim((string) $value) !== '' && ($wrong = $check(trim($value))) ? (string) __($wrong) : null;
    }

    public static function help(?string $name, array $productIds): string
    {
        if (trim((string) $name) === '') {
            return (string) __('The name an integration reads. Streams, libraries and free access are set on the product itself, not sold as options.');
        }
        $variable = self::all()[self::known($name)] ?? null;
        if ($variable === null) {
            return (string) __('Not a name Paywarr knows. It is saved on the subscription, for the integration that reads it.');
        }
        $notes = [];
        foreach ($variable['note'] ? self::products($productIds) : [] as $product) {
            if ($product['server'] === $variable['server'] && $note = $variable['note']($product['model'], $product['settings'])) {
                $notes[] = '"' . $product['model']->name . '" ' . __($note);
            }
        }

        return implode(' ', array_filter([$variable['about'] ? __($variable['about']) : '', $variable['default'] ? __($variable['default']) : '', ...$notes]));
    }

    /** @return list<array{model: Product, server: ?string, settings: array}> */
    private static function products(array $ids): array
    {
        $ids = array_filter($ids, 'is_numeric');

        return $ids ? once(fn () => Product::whereKey($ids)->with(['server', 'settings'])->get()->map(fn (Product $product) => [
            'model' => $product, 'server' => $product->server?->extension, 'settings' => $product->settings->pluck('value', 'key')->all(),
        ])->all()) : [];
    }

    /* ---------- In Paymenter's form (tools/paymenter-config-options.sh) ---------- */

    /** The list above the name. It is not saved: it only fills the name in. */
    public static function picker(): Select
    {
        return Select::make('paywarr_variable')
            ->label('What it controls')
            ->options(fn (Get $get): array => self::choices((array) $get('products'), $get('paywarr_variable')))
            ->searchable()->native(false)->live()->dehydrated(false)
            ->placeholder('Choose, or type a name below')
            ->afterStateHydrated(fn (Select $component, Get $get) => $component->state(self::known($get('env_variable'))))
            ->afterStateUpdated(fn (?string $state, Get $get, Set $set, string $operation) => self::chosen($state, $get, $set, $operation === 'create'));
    }

    /** Fills in what usually goes with a listed name, where nothing else has been chosen. */
    public static function chosen(?string $name, Get $get, Set $set, bool $new): void
    {
        if (!($variable = self::all()[$name] ?? null)) {
            return;
        }
        $set('env_variable', $name);
        if (blank($get('name'))) {
            $set('name', (string) __($variable['name'] ?? $variable['label']));
        }
        if (!in_array($get('type'), $variable['types'], true)) {
            $set('type', $variable['types'][0]);
        }
        if ($new && in_array($get('type'), ['select', 'radio', 'slider'], true)) {
            $set('upgradable', true);
        }
    }

    public static function name(TextInput $field): TextInput
    {
        return $field->live(onBlur: true)
            ->afterStateUpdated(fn (?string $state, Set $set) => $set('paywarr_variable', self::known($state)))
            ->helperText(fn (?string $state, Get $get) => self::help($state, (array) $get('products')));
    }

    public static function value(TextInput $field): TextInput
    {
        return $field->hintActions([RequestOptionFields::quota()])
            ->datalist(fn (Get $get): array => self::values($get('../../env_variable'), (array) $get('../../products')))
            ->helperText(fn (Get $get): ?string => ($takes = self::all()[self::known($get('../../env_variable'))]['takes'] ?? '') ? (string) __($takes) : null)
            // A value saved earlier is let through, so an old option can still be renamed or priced.
            ->rule(fn (Get $get, $record) => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                if ($value !== $record?->getOriginal('env_variable') && $wrong = self::problem($get('../../env_variable'), (string) $value)) {
                    $fail($wrong);
                }
            });
    }
}
