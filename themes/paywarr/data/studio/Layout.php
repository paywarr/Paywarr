<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

foreach (['Extensions', 'Audience', 'MediaFragments', 'Css', 'Look', 'Links', 'Menu', 'Details', 'Capabilities', 'Draw', 'Ideas'] as $part) {
    require_once __DIR__ . "/$part.php";
}

/** Shared by the optional editor and native customer views. No dependency on Livewire. */
final class Layout
{
    public const MAX_BYTES = 400000;

    public const TOKENS = Look::TOKENS;

    /** Same as in the browser: levels, parts on a page, children of a container. */
    private const DEEP = 4;

    private const PARTS = 60;

    private const CHILDREN = 12;

    public static function blank(string $design): array
    {
        return ['schema' => 1, 'contract' => 1, 'parent' => $design, 'pages' => []];
    }

    /** Page contracts. A slot belongs to Paymenter and is never part of a document; a region is free, within "only". */
    public static function pages(): array
    {
        static $pages;
        if (isset($pages)) {
            return $pages;
        }
        $region = static fn (string $id, string $name, ?array $kinds = null) => ['region' => $id, 'name' => $name, 'limit' => self::CHILDREN, 'kinds' => $kinds];
        $slot = static fn (string $slot, string $label, string $reason) => compact('slot', 'label', 'reason');
        $quiet = ['core.text', 'core.banner', 'core.image', 'core.shared'];
        $pages = [
            'home' => ['name' => 'Front page', 'group' => 'before', 'audience' => 'all', 'layout' => [
                $slot('access', 'Shop access', 'The shop controls who may see the catalogue.'), $region('hero', 'Top'), $region('main', 'Main'), $region('end', 'Bottom'),
            ]],
            'shop' => ['name' => 'Shop', 'group' => 'before', 'audience' => 'all', 'layout' => [
                $region('top', 'Above the products', ['core.', 'shop.']), $slot('products', 'Products and prices', 'Only the catalogue can set prices and stock.'), $region('end', 'Below the products', ['core.']),
            ]],
            'login' => ['name' => 'Sign in', 'group' => 'before', 'audience' => 'guest', 'layout' => [
                $region('brand', 'Above the form', $quiet), $slot('form', 'Sign-in form', 'Authentication is controlled by the shop.'),
            ]],
            'checkout' => ['name' => 'Checkout', 'group' => 'before', 'audience' => 'all', 'layout' => [
                $region('top', 'Above the cart', $quiet),
                $slot('cart', 'Cart and options', 'Customers must be able to review and change their order.'),
                $slot('totals', 'Total and tax', 'The price must be visible before anyone pays.'),
                $slot('payment', 'Payment', 'The payment provider controls this step.'),
                $region('help', 'Help below', ['core.text', 'core.faq', 'core.shared']),
            ]],
            'dashboard' => ['name' => 'Home for customers', 'group' => 'customer', 'audience' => 'signed', 'layout' => [
                $slot('membership', 'Membership and notices', 'Access, outages and payment notices must remain visible.'), $region('main', 'Main'), $slot('extensions', 'From extensions', 'Installed extensions control this area.'), $region('end', 'Bottom'),
            ]],
            'watch' => ['name' => 'Watch', 'group' => 'customer', 'audience' => 'signed', 'needs' => 'media', 'layout' => [
                $region('main', 'Above the titles', ['core.', 'media.', 'stats.']), $slot('player', 'Media access', 'Playback requires an authorized media service.'),
            ]],
            'subscriptions' => ['name' => 'Subscriptions', 'group' => 'customer', 'audience' => 'signed', 'layout' => [
                $region('top', 'Above the list', ['core.', 'shop.', 'stats.spend']), $slot('services', 'List of subscriptions', 'Customers must always be able to manage their services.'), $region('end', 'Below the list', ['core.', 'shop.', 'stats.spend']),
            ]],
            'billing' => ['name' => 'Billing', 'group' => 'customer', 'audience' => 'signed', 'layout' => [
                $region('top', 'Above the invoices', ['core.', 'shop.', 'stats.spend']), $slot('invoices', 'Invoices', 'Customers must always be able to access their invoices.'), $region('end', 'Below the invoices', ['core.']),
            ]],
        ];
        $widgets = self::widgets();
        foreach ($pages as $key => &$page) {
            foreach ($page['layout'] as &$area) {
                if (isset($area['region'])) {
                    $area['only'] = array_keys(array_filter($widgets, fn (array $widget, string $type) => in_array($key, $widget['pages'], true) && ($area['kinds'] === null
                        || array_filter($area['kinds'], fn (string $kind) => $kind === $type || (str_ends_with($kind, '.') && str_starts_with($type, $kind)))), ARRAY_FILTER_USE_BOTH));
                    unset($area['kinds']);
                }
            }
            unset($area);
        }

        return $pages;
    }

    /** Forget what was found, for a test that adds an extension. */
    public static function widgets(): array
    {
        static $registry;
        if (isset($registry)) {
            return $registry;
        }
        $everywhere = ['home', 'shop', 'login', 'checkout', 'dashboard', 'watch', 'subscriptions', 'billing'];
        $text = ['id' => 'text', 'name' => 'Text', 'type' => 'text', 'max' => 4096, 'default' => '', 'long' => true, 'details' => true];
        $title = ['id' => 'title', 'name' => 'Heading', 'max' => 180, 'long' => false] + $text;
        $words = ['id' => 'button', 'name' => 'Button', 'max' => 60, 'long' => false, 'details' => false] + $text;
        $link = ['id' => 'link', 'name' => 'Goes to', 'type' => 'link', 'default' => 'shop'];
        $choice = static fn (string $id, string $name, array $choices) => [
            'id' => $id, 'name' => $name, 'type' => 'choice', 'choices' => $choices, 'default' => array_key_first($choices),
        ];
        $count = static fn (int $min, int $max, int $default) => ['id' => 'count', 'name' => 'How many', 'type' => 'range', 'min' => $min, 'max' => $max, 'default' => $default];
        $base = ['pages' => $everywhere, 'version' => 1, 'category' => 'Content', 'children' => 0, 'capabilities' => [], 'sources' => [], 'fields' => [],
            'policy' => 'public', 'responsive' => 'fluid', 'states' => ['empty' => 'omit'], 'by' => 'Paywarr'];
        $commerce = ['category' => 'Commerce', 'policy' => 'owner', 'fields' => [$title], 'variants' => ['list', 'card'], 'pages' => ['home', 'shop', 'dashboard', 'subscriptions', 'billing'],
            'states' => ['empty' => 'No records', 'denied' => 'omit', 'unavailable' => 'Unavailable']] + $base;
        $media = ['category' => 'Media', 'pages' => ['dashboard', 'watch'], 'capabilities' => ['media'],
            'fields' => [$title, $count(1, 8, 5)],
            'states' => ['empty' => 'No records', 'unavailable' => 'Unavailable', 'loading' => 'Loading', 'denied' => 'omit', 'stale' => 'Last known data']] + $commerce;
        $box = ['category' => 'Layout', 'children' => self::CHILDREN] + $base;
        $grid = ['fields' => [['type' => 'range', 'id' => 'columns', 'name' => 'Columns', 'min' => 1, 'max' => 4, 'default' => 2, 'screen' => true]]] + $box;

        $registry = [
            'core.section' => ['name' => 'Section', 'help' => 'A band across the page that holds other parts', 'root' => true, 'variants' => ['full', 'narrow'],
                'fields' => [$choice('align', 'Alignment', ['start' => 'Start', 'center' => 'Center', 'end' => 'End']), $choice('tone', 'Ground', ['page' => 'As the page', 'card' => 'Card', 'accent' => 'Accent'])]] + $box,
            'core.columns' => ['name' => 'Columns', 'help' => 'One to four parts side by side', 'variants' => ['equal', 'lead']] + $grid,
            'core.grid' => ['name' => 'Grid', 'help' => 'Rows of equal parts', 'variants' => ['equal', 'compact']] + $grid,
            'core.divider' => ['name' => 'Divider', 'help' => 'A line between two parts', 'category' => 'Layout', 'variants' => ['line', 'space']] + $base,
            'core.hero' => ['name' => 'Hero', 'help' => 'The first thing people read', 'fields' => [$title, $text, $words, $link], 'variants' => ['start', 'center', 'picture']] + $base,
            'core.text' => ['name' => 'Text', 'help' => 'A heading and a few lines', 'fields' => [$title, $text], 'variants' => ['body', 'heading', 'card']] + $base,
            'core.image' => ['name' => 'Image', 'help' => 'One of the pictures uploaded for the theme', 'fields' => [
                $choice('image', 'Picture', ['art_front' => 'Front page', 'art_door' => 'Sign in', 'art_logo' => 'Logo']),
                ['id' => 'alt', 'name' => 'Describe the picture', 'max' => 250, 'long' => false, 'details' => false, 'help' => 'People who cannot see it hear this text'] + $text,
            ], 'variants' => ['natural', 'wide', 'square']] + $base,
            'core.banner' => ['name' => 'Banner', 'help' => 'One message that should be seen', 'fields' => [['long' => false, 'max' => 400] + $text, $words, $link], 'variants' => ['plain', 'strong']] + $base,
            'core.button' => ['name' => 'Button', 'help' => 'A link that stands out', 'fields' => [['max' => 60, 'long' => false, 'details' => false] + $text, $link], 'variants' => ['filled', 'outline']] + $base,
            'core.faq' => ['name' => 'Question', 'help' => 'A question and its answer, folded', 'fields' => [['name' => 'Question'] + $title, ['name' => 'Answer'] + $text], 'variants' => ['closed', 'open']] + $base,
            'core.shared' => ['name' => 'Reusable part', 'help' => 'Edited in one place, shown in several', 'category' => 'Yours', 'variants' => ['shared'], 'system' => true] + $base,
            'shop.plans' => ['name' => 'Plans', 'help' => 'Your products with price and button', 'category' => 'Commerce', 'pages' => ['home'],
                'sources' => ['storefront.products'], 'variants' => ['cards', 'rows', 'orbit'], 'designs' => ['orbit' => []],
                'fields' => [$title, $count(2, 4, 3)]] + $base,
            'shop.subscriptions' => ['name' => 'Subscriptions', 'help' => 'What the customer has, and when it renews', 'variants' => ['list', 'card', 'rings', 'metal'],
                'designs' => ['rings' => [], 'metal' => []], 'sources' => ['own.services']] + $commerce,
            'shop.invoices' => ['name' => 'Invoices', 'help' => 'The latest invoices and what is due', 'sources' => ['own.invoices'], 'fields' => [$title, $count(1, 5, 3)]] + $commerce,
            'shop.renewal' => ['name' => 'Next renewal', 'help' => 'Counts the days until the next payment', 'sources' => ['own.services']] + $commerce,
            'shop.credit' => ['name' => 'Account credit', 'help' => 'Money that is ready to use', 'sources' => ['own.credits']] + $commerce,
            'media.continue' => ['name' => 'Continue watching', 'help' => 'What the customer has started and not finished', 'sources' => ['own.continue'], 'capabilities' => ['media', 'stats'], 'variants' => ['wide', 'list']] + $media,
            'media.added' => ['name' => 'Recently added', 'help' => 'New on the media servers', 'sources' => ['own.new'], 'variants' => ['posters', 'list']] + $media,
            'media.requests' => ['name' => 'Requests', 'help' => 'What the customer has asked for', 'sources' => ['own.requests'], 'capabilities' => ['media', 'requests']] + $media,
            'media.coming' => ['name' => 'Upcoming releases', 'help' => 'What comes to the servers next', 'sources' => ['own.coming'], 'variants' => ['posters', 'list']] + $media,
            'media.libraries' => ['name' => 'Libraries', 'help' => 'What the customer can choose from', 'sources' => ['own.libraries']] + $media,
            'media.status' => ['name' => 'Server status', 'help' => 'Whether everything is running', 'sources' => ['own.servers'], 'fields' => [$title]] + $media,
            'stats.minutes' => ['name' => 'Time watched', 'help' => 'The last 30 days, from the statistics program', 'category' => 'Statistics', 'capabilities' => ['media', 'stats'],
                'sources' => ['own.stats'], 'variants' => ['bars', 'number'], 'fields' => [$title]] + $media,
            'stats.spend' => ['name' => 'Paid this year', 'help' => 'The sum of paid invoices', 'category' => 'Statistics', 'sources' => ['own.invoices'], 'variants' => ['card', 'list']] + $commerce,
        ];
        foreach (Extensions::of('widgets') as $type => $given) {
            if ($widget = self::contributed($given, $base, $everywhere)) {
                $registry[$type] = $widget;
            }
        }
        foreach (Extensions::of('variants') as $type => $given) {
            foreach (isset($registry[$type]) ? $given : [] as $variant => $about) {
                if (is_string($variant) && preg_match('/^[a-z][a-z0-9-]{0,30}$/D', $variant) && !in_array($variant, $registry[$type]['variants'], true) && is_callable($about['render'] ?? null)) {
                    $registry[$type]['variants'][] = $variant;
                    $registry[$type]['draw'][$variant] = $about['render'];
                    if (is_array($about['designs'] ?? null)) {
                        $registry[$type]['designs'][$variant] = array_values(array_filter($about['designs'], 'is_string'));
                    }
                }
            }
        }
        // Packs can opt into known variants only. Never load executable code from a declaration.
        foreach (glob(dirname(__DIR__, 3) . '/*/studio-variants.json') ?: [] as $file) {
            if (is_link($file) || !is_readable($file) || filesize($file) > 4096) {
                continue;
            }
            $enabled = json_decode((string) file_get_contents($file), true, 5);
            foreach ($registry as $type => $schema) {
                foreach ($schema['designs'] ?? [] as $variant => $designs) {
                    if (is_array($enabled[$type] ?? null) && in_array($variant, $enabled[$type], true)) {
                        $registry[$type]['designs'][$variant][] = basename(dirname($file));
                    }
                }
            }
        }

        return $registry;
    }

    /** An extension's widget in our own words; null when something in it is not as it should be. */
    private static function contributed(array $given, array $base, array $everywhere): ?array
    {
        $fields = [];
        foreach (is_array($given['fields'] ?? []) ? $given['fields'] ?? [] : [] as $field) {
            if (!is_array($field) || !is_string($field['id'] ?? null) || !preg_match('/^[a-z][a-zA-Z0-9]{0,30}$/D', $field['id']) || !is_string($field['name'] ?? null)) {
                return null;
            }
            $field = match ($field['type'] ?? '') {
                'text' => ['max' => min(4096, max(1, (int) ($field['max'] ?? 400))), 'default' => (string) ($field['default'] ?? ''), 'long' => (bool) ($field['long'] ?? false), 'details' => (bool) ($field['details'] ?? false)] + $field,
                'choice' => is_array($field['choices'] ?? null) && $field['choices'] ? ['default' => $field['default'] ?? array_key_first($field['choices'])] + $field : null,
                'range' => isset($field['min'], $field['max']) && is_int($field['min']) && is_int($field['max']) ? ['default' => (int) ($field['default'] ?? $field['min'])] + $field : null,
                'link' => ['default' => 'home'] + $field,
                default => null,
            };
            if ($field === null) {
                return null;
            }
            $fields[] = $field;
        }
        if (!is_string($given['name'] ?? null) || !is_callable($given['render'] ?? null)) {
            return null;
        }
        $variants = array_values(array_filter((array) ($given['variants'] ?? []), fn ($one) => is_string($one) && preg_match('/^[a-z][a-z0-9-]{0,30}$/D', $one))) ?: ['standard'];

        return ['name' => $given['name'], 'help' => (string) ($given['help'] ?? ''), 'by' => (string) ($given['by'] ?? ''), 'category' => 'Extensions', 'fields' => $fields, 'variants' => $variants, 'render' => $given['render'],
            'policy' => ($given['policy'] ?? 'owner') === 'public' ? 'public' : 'owner', 'capabilities' => array_values(array_intersect((array) ($given['capabilities'] ?? []), array_keys(Capabilities::all()))),
            'pages' => array_values(array_intersect((array) ($given['pages'] ?? ['home', 'dashboard']), array_diff($everywhere, ['checkout', 'login'])))] + $base;
    }

    /** The stylesheets of the movements a document uses; empty when nothing in it moves. @return array<string, string> */
    public static function moving(array $document): array
    {
        $used = [];
        if (($document['motion'] ?? '') !== 'off') {
            $known = self::effects();
            array_walk_recursive($document, function (mixed $value, string|int $key) use (&$used, $known): void {
                if ($key === 'effect' && $value !== 'none' && isset($known[$value])) {
                    $used[$value] = $known[$value]['css'] ?? '';
                }
            });
        }

        return $used;
    }

    /** What the browser is told. No callable of an extension leaves the server. */
    public static function contract(string $design): array
    {
        $widgets = array_map(fn (array $widget) => array_diff_key($widget, ['render' => 1, 'draw' => 1]), self::widgets());
        $needs = [];
        foreach (Capabilities::all() as $key => $about) {
            $needs[$key] = $about + ['has' => Capabilities::has($key)];
        }

        return self::translated([
            'widgets' => $widgets, 'pages' => self::pages(), 'tokens' => Look::TOKENS, 'presets' => Look::PRESETS, 'capabilities' => $needs,
            'details' => array_map(fn (array $one) => array_diff_key($one, ['value' => 1, 'sample' => 1]), Details::all()),
            'menus' => Menu::PRESETS, 'menu' => Menu::start(), 'menuLimit' => Menu::LIMIT, 'places' => array_map(fn (array $one) => array_diff_key($one, ['routes' => 1]), Links::places()), 'icons' => array_keys(Links::ICONS),
            'effects' => array_map(fn (array $one) => array_diff_key($one, ['css' => 1]), self::effects()), 'css' => ['targets' => Css::TARGETS, 'properties' => array_keys(Css::PROPERTIES), 'max' => Css::MAX],
            'ideas' => Ideas::all(), 'limits' => ['deep' => self::DEEP, 'parts' => self::PARTS, 'bytes' => self::MAX_BYTES],
        ]);
    }

    private static function translated(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::translated($value);
            } elseif (is_string($value) && $value !== '' && in_array($key, ['name', 'help', 'label', 'reason', 'category', 'group', 'fix', 'required'], true)) {
                $values[$key] = __($value);
            }
        }

        return $values;
    }

    /** @return array<string, array{name: string, help: string, kinds?: array<int, string>, css?: string}> */
    public static function effects(): array
    {
        $more = [];
        foreach (Extensions::of('effects') as $key => $effect) {
            if (is_string($effect['name'] ?? null) && is_string($effect['css'] ?? null) && !str_contains($effect['css'], '<')) {
                $more[$key] = ['name' => $effect['name'], 'help' => (string) ($effect['help'] ?? ''), 'css' => $effect['css']];
            }
        }

        return [
            'none' => ['name' => 'Still', 'help' => 'Nothing moves'],
            'rise' => ['name' => 'Rise into view', 'help' => 'Once, when it is reached'],
            'count' => ['name' => 'Numbers count up', 'help' => 'Only figures; they end where they are', 'kinds' => ['stats.minutes', 'stats.spend', 'shop.credit', 'shop.renewal']],
            'glow' => ['name' => 'Light follows the pointer', 'help' => 'On devices with a pointer', 'kinds' => ['shop.plans', 'shop.subscriptions', 'shop.invoices', 'shop.renewal', 'shop.credit', 'core.hero', 'core.banner', 'core.text']],
        ] + $more;
    }

    private static function fields(mixed $value, array $allowed): void
    {
        if (!is_array($value) || array_diff(array_keys($value), $allowed)) {
            throw new InvalidArgumentException('Unexpected settings');
        }
    }

    /**
     * Validates the whole document, hidden parts included. IDs are unique across all pages.
     * $known: what an extension that is off may still have in it. Null: nothing. True (a reader): everything, and it is not drawn.
     * An array (from unknown()) : what the document already had, unchanged.
     */
    public static function validate(array $document, string $design, bool $publish = false, array|bool|null $known = null): void
    {
        $encoded = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 32);
        if ($encoded === false || strlen($encoded) > self::MAX_BYTES || ($document['schema'] ?? null) !== 1
            || ($document['contract'] ?? null) !== 1 || ($document['parent'] ?? null) !== $design) {
            throw new InvalidArgumentException('Incompatible or oversized layout');
        }
        self::fields($document, [...array_keys(self::blank($design)), 'tokens', 'at', 'motion', 'season', 'navigation', 'css', 'shared', 'templates']);
        if (array_key_exists('tokens', $document)) {
            Look::check($document['tokens']);
        }
        self::screens($document['at'] ?? [], ['tablet', 'mobile', 'dark']);
        if (isset($document['motion']) && !in_array($document['motion'], ['full', 'calm', 'off'], true)) {
            throw new InvalidArgumentException('Unknown movement');
        }
        if (isset($document['season']) && (!is_string($document['season']) || !preg_match('/^[a-z]{2,20}$/D', $document['season']))) {
            throw new InvalidArgumentException('Unknown season');
        }
        if (array_key_exists('navigation', $document)) {
            Menu::validate($document['navigation']);
        }
        $ids = [];
        $all = ['limit' => self::CHILDREN, 'only' => array_keys(self::widgets())];
        $shared = $document['shared'] ?? [];
        self::fields($shared, array_filter(array_keys(is_array($shared) ? $shared : []), fn ($id) => self::id($id)));
        foreach ($shared as $part) {
            self::fields($part, ['name', 'node']);
            self::named($part['name'] ?? null);
            $count = 0;
            self::nodes([$part['node'] ?? null], $all, 1, $ids, $count, ['shared' => [], 'publish' => $publish, 'known' => $known]);
        }
        $templates = $document['templates'] ?? [];
        self::fields($templates, array_filter(array_keys(is_array($templates) ? $templates : []), fn ($id) => self::id($id)));
        $rules = ['shared' => $shared, 'publish' => $publish, 'known' => $known];
        foreach ($templates as $template) {
            self::fields($template, ['name', 'nodes']);
            self::named($template['name'] ?? null);
            $own = [];
            $count = 0;
            // A template is a copy waiting to be used: its parts may have the names of the ones they came from.
            self::nodes($template['nodes'] ?? null, $all, 1, $own, $count, ['publish' => false] + $rules);
        }
        $pages = self::pages();
        self::fields($document['pages'] ?? null, array_keys($pages));
        foreach ($document['pages'] as $page => $data) {
            self::fields($data, ['regions', 'tokens', 'at']);
            if (array_key_exists('tokens', $data)) {
                Look::check($data['tokens']);
            }
            self::screens($data['at'] ?? [], ['tablet', 'mobile']);
            $regions = [];
            foreach ($pages[$page]['layout'] as $entry) {
                if (isset($entry['slot']) && is_array($data['regions'] ?? null) && array_key_exists($entry['slot'], $data['regions'])) {
                    throw new InvalidArgumentException($entry['reason']);
                }
                if (isset($entry['region'])) {
                    $regions[$entry['region']] = $entry;
                }
            }
            self::fields($data['regions'] ?? null, array_keys($regions));
            $count = 0;
            foreach ($data['regions'] as $key => $nodes) {
                self::nodes($nodes, $regions[$key], 1, $ids, $count, $rules);
            }
        }
        if (array_key_exists('css', $document)) {
            self::fields($document['css'], ['global', 'page', 'node']);
            self::fields($document['css']['page'] ?? [], array_diff(array_keys($pages), ['checkout', 'login']));
            self::fields($document['css']['node'] ?? [], array_keys($ids));
            foreach ([$document['css']['global'] ?? '', ...array_values($document['css']['page'] ?? []), ...array_values($document['css']['node'] ?? [])] as $css) {
                if (!is_string($css) || strlen($css) > Css::MAX) {
                    throw new InvalidArgumentException('Your CSS is longer than 8,000 characters');
                }
            }
            if ($publish && ($wrong = self::cssProblems($document))) {
                throw new InvalidArgumentException('Your CSS has a line that cannot be used: ' . $wrong[0]['text'] . '. ' . $wrong[0]['reason']);
            }
        }
    }

    /** Pictures customers can see that say nothing to those who cannot. @return array<int, array{0: string, 1: string}> page and part */
    public static function undescribed(array $document): array
    {
        $found = [];
        $walk = static function (array $nodes, string $page) use (&$walk, &$found): void {
            foreach ($nodes as $node) {
                if ($node['type'] === 'core.image' && empty($node['hidden']) && trim($node['props']['alt'] ?? '') === '') {
                    $found[] = [$page, $node['id']];
                }
                $walk($node['children'] ?? [], $page);
            }
        };
        foreach ($document['pages'] as $page => $data) {
            foreach ($data['regions'] as $nodes) {
                $walk($nodes, $page);
            }
        }
        foreach ($document['shared'] ?? [] as $shared) {
            $walk([$shared['node']], '');
        }

        return $found;
    }

    /** @return array<int, array{where: string, id: string, line: int, text: string, reason: string}> */
    public static function cssProblems(array $document): array
    {
        $css = $document['css'] ?? [];
        $found = [];
        foreach (['global' => ['' => $css['global'] ?? ''], 'page' => $css['page'] ?? [], 'node' => $css['node'] ?? []] as $where => $texts) {
            foreach ($texts as $id => $text) {
                foreach (Css::compile((string) $text, 'x', [], $where === 'node')['problems'] as $problem) {
                    $found[] = ['where' => $where, 'id' => (string) $id] + $problem;
                }
            }
        }

        return $found;
    }

    private static function id(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id) === 1;
    }

    private static function named(mixed $name): void
    {
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 80 || preg_match('/[[:cntrl:]]/u', $name)) {
            throw new InvalidArgumentException('Choose a name of 1 to 80 characters');
        }
    }

    private static function screens(mixed $at, array $allowed): void
    {
        self::fields($at, $allowed);
        foreach ($at as $screen => $own) {
            self::fields($own, ['tokens']);
            Look::check($own['tokens'] ?? [], $screen === 'dark' ? Look::colors() : null);
        }
    }

    /** Who sees a part. Presentation only: it is never what keeps someone's data from others. */
    public static function condition(mixed $when, array $kinds = ['stages', 'devices', 'needs', 'products', 'categories']): void
    {
        self::fields($when, $kinds);
        foreach ($when as $kind => $list) {
            if (!is_array($list) || !array_is_list($list) || count($list) > 50) {
                throw new InvalidArgumentException('Invalid customer stages');
            }
            foreach ($list as $one) {
                $valid = match ($kind) {
                    'stages' => in_array($one, Audience::STAGES, true),
                    'devices' => is_string($one) && isset(Look::SCREENS[$one]),
                    'needs' => is_string($one) && isset(Capabilities::all()[$one]),
                    default => is_int($one) && $one > 0,
                };
                if (!$valid) {
                    throw new InvalidArgumentException($kind === 'stages' ? 'Unknown customer stage' : 'Unknown condition');
                }
            }
        }
    }

    /** The parts and looks in a document that no installed extension provides now. @return array<string, string> */
    public static function unknown(array $document): array
    {
        $widgets = self::widgets();
        $effects = self::effects();
        $found = [];
        $walk = static function (array $nodes) use (&$walk, &$found, $widgets, $effects): void {
            foreach ($nodes as $node) {
                $widget = $widgets[$node['type']] ?? null;
                if ($widget === null) {
                    $found[$node['id'] . ' type'] = json_encode(array_diff_key($node, array_flip(['hidden', 'locked', 'when', 'at', 'style'])));

                    continue;
                }
                if (isset($node['variant']) && !in_array($node['variant'], $widget['variants'], true)) {
                    $found[$node['id'] . ' variant'] = json_encode($node['variant']);
                }
                if (isset($node['effect']) && !isset($effects[$node['effect']])) {
                    $found[$node['id'] . ' effect'] = json_encode($node['effect']);
                }
                $walk($node['children'] ?? []);
            }
        };
        foreach ($document['pages'] ?? [] as $page) {
            array_map($walk, $page['regions']);
        }
        foreach ($document['shared'] ?? [] as $shared) {
            $walk([$shared['node']]);
        }
        foreach ($document['templates'] ?? [] as $template) {
            $walk($template['nodes']);
        }

        return $found;
    }

    private static function tolerated(array|bool|null $known, string $id, string $what, mixed $value): bool
    {
        return $known === true || (is_array($known) && ($known["$id $what"] ?? null) === json_encode($value));
    }

    /** @param array{shared: array<string, mixed>, publish: bool, known: array<string, string>|bool|null} $rules */
    private static function nodes(mixed $nodes, array $region, int $depth, array &$ids, int &$count, array $rules): void
    {
        if (!is_array($nodes) || !array_is_list($nodes)) {
            throw new InvalidArgumentException('Invalid placement or too many children');
        }
        if (count($nodes) > $region['limit']) {
            throw new InvalidArgumentException('No room for another part here');
        }
        if ($depth > self::DEEP && $nodes) {
            throw new InvalidArgumentException('Limit of 60 parts and four levels per page');
        }
        $widgets = self::widgets();
        $effects = self::effects();
        foreach ($nodes as $node) {
            self::fields($node, ['id', 'type', 'version', 'variant', 'props', 'children', 'hidden', 'locked', 'when', 'style', 'at', 'effect', 'ref', 'name']);
            $id = $node['id'] ?? null;
            if (++$count > self::PARTS) {
                throw new InvalidArgumentException('Limit of 60 parts and four levels per page');
            }
            if (!self::id($id) || isset($ids[$id])) {
                throw new InvalidArgumentException('Invalid component identity or placement');
            }
            $ids[$id] = true;
            foreach (['locked', 'hidden'] as $flag) {
                if (array_key_exists($flag, $node) && !is_bool($node[$flag])) {
                    throw new InvalidArgumentException('Invalid component flag');
                }
            }
            if (array_key_exists('when', $node)) {
                self::condition($node['when']);
            }
            if (array_key_exists('style', $node)) {
                Look::check($node['style']);
            }
            if (array_key_exists('name', $node)) {
                self::named($node['name']);
            }
            // Before the part of an extension that is off is let through: its look by screen is ours to check, whatever drew it.
            self::fields($node['at'] ?? [], ['tablet', 'mobile']);
            foreach ($node['at'] ?? [] as $own) {
                self::fields($own, ['props', 'style']);
                Look::check($own['style'] ?? []);
            }
            $widget = $widgets[is_string($node['type'] ?? null) ? $node['type'] : ''] ?? null;
            if ($widget === null && is_string($node['type'] ?? null) && preg_match('/^[a-z][a-z0-9]*[.-][a-z0-9_-]+$/D', $node['type'])
                && self::tolerated($rules['known'], $id, 'type', array_diff_key($node, array_flip(['hidden', 'locked', 'when', 'at', 'style'])))) {
                continue;
            }
            if ($widget === null || !in_array($node['type'], $region['only'], true)) {
                throw new InvalidArgumentException('This part is unavailable here');
            }
            if ($depth > 1 && !empty($widget['root'])) {
                throw new InvalidArgumentException('Sections belong directly on the page');
            }
            if (($node['version'] ?? null) !== $widget['version'] || (array_key_exists('variant', $node) && !in_array($node['variant'], $widget['variants'], true)
                && !(is_string($node['variant']) && preg_match('/^[a-z][a-z0-9-]{0,30}$/D', $node['variant']) && self::tolerated($rules['known'], $id, 'variant', $node['variant'])))) {
                throw new InvalidArgumentException('Incompatible component');
            }
            if (array_key_exists('effect', $node)) {
                $effect = is_string($node['effect']) ? $effects[$node['effect']] ?? null : null;
                if (($effect === null && !(is_string($node['effect']) && preg_match('/^[a-z][a-z0-9._-]{0,60}$/D', $node['effect']) && self::tolerated($rules['known'], $id, 'effect', $node['effect'])))
                    || ($effect !== null && isset($effect['kinds']) && !in_array($node['type'], $effect['kinds'], true))) {
                    throw new InvalidArgumentException('This movement does not fit this part');
                }
            }
            $schema = array_column($widget['fields'], null, 'id');
            self::values($node['props'] ?? [], $schema);
            foreach ($node['at'] ?? [] as $own) {
                self::values($own['props'] ?? [], array_filter($schema, fn (array $field) => !empty($field['screen'])));
            }
            if ($rules['publish'] && $node['type'] === 'core.image' && empty($node['hidden']) && trim($node['props']['alt'] ?? '') === '') {
                throw new InvalidArgumentException('Describe every image before publishing');
            }
            if ($node['type'] === 'core.shared') {
                $ref = $node['ref'] ?? null;
                if (!is_string($ref) || !isset($rules['shared'][$ref])) {
                    throw new InvalidArgumentException('A reusable part cannot lie in another one, and has to exist');
                }
                // What it holds has to fit here too, and counts as much as if it had been placed by hand.
                $inside = [];
                self::nodes([$rules['shared'][$ref]['node']], ['limit' => 1] + $region, $depth, $inside, $count, ['shared' => []] + $rules);
            } elseif (array_key_exists('ref', $node)) {
                throw new InvalidArgumentException('Unexpected settings');
            }
            self::nodes($node['children'] ?? [], ['limit' => $widget['children']] + $region, $depth + 1, $ids, $count, $rules);
        }
    }

    private static function values(mixed $values, array $schema): void
    {
        self::fields($values, array_keys($schema));
        foreach ($values as $key => $value) {
            $field = $schema[$key];
            if ($field['type'] === 'link') {
                Links::check($value);

                continue;
            }
            $valid = match ($field['type']) {
                'text' => is_string($value) && strlen($value) <= $field['max'],
                'choice' => is_string($value) && array_key_exists($value, $field['choices']),
                'range' => is_int($value) && $value >= $field['min'] && $value <= $field['max'],
                default => false,
            };
            if (!$valid) {
                throw new InvalidArgumentException('Invalid component value');
            }
        }
    }

    public static function render(array $document, string $design, string $area, ?Audience $audience = null, ?array $shelves = null): string
    {
        self::validate($document, $design, false, true);
        [$page, $region] = explode('.', $area, 2);

        return (new Draw($document, $design, $audience ?? Audience::sample('guest'), $shelves))->nodes($document['pages'][$page]['regions'][$region] ?? []);
    }

    public static function visible(array $node, Audience $audience): bool
    {
        return empty($node['hidden']) && (!isset($node['when']) || $audience->meets($node['when']));
    }
}
