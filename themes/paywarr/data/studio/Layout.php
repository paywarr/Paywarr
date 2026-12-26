<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

require_once __DIR__ . '/Audience.php';
require_once __DIR__ . '/MediaFragments.php';

/** Shared by the optional editor and native customer views. No dependency on Livewire. */
final class Layout
{
    public const MAX_BYTES = 400000;

    public const TOKENS = [
        'radius' => ['name' => 'Corners', 'min' => 0, 'max' => 28, 'step' => 2, 'unit' => 'px'],
        'weight' => ['name' => 'Heading weight', 'min' => 300, 'max' => 800, 'step' => 50, 'unit' => ''],
    ];

    private static function tokens(mixed $values, string $key): void
    {
        self::fields($values, [$key]);
        $rule = self::TOKENS[$key];
        foreach ($values as $number) {
            if (!is_int($number) || $number < $rule['min'] || $number > $rule['max'] || $number % $rule['step'] !== 0) {
                throw new InvalidArgumentException('Invalid design value');
            }
        }
    }

    public static function blank(string $design): array
    {
        return ['schema' => 1, 'contract' => 1, 'parent' => $design, 'pages' => []];
    }

    public static function pages(): array
    {
        $widgets = self::widgets();
        $region = static fn (string $id, string $page) => ['region' => $id, 'limit' => 12,
            'only' => array_keys(array_filter($widgets, fn ($widget) => in_array($page, $widget['pages'], true)))];

        $slot = static fn (string $slot, string $label, string $reason) => compact('slot', 'label', 'reason');
        $outline = static fn (string $name, string $audience, array $layout) => compact('name', 'audience', 'layout') + ['readOnly' => true];

        return [
            'home' => ['name' => 'Front page', 'layout' => [
                $slot('access', 'Shop access', 'The shop controls who may see the catalogue.'), $region('hero', 'home'), $region('main', 'home'), $region('end', 'home'),
            ]],
            'shop' => $outline('Shop', 'all', [
                $slot('products', 'Products and prices', 'Only the catalogue can set prices and stock.'),
            ]),
            'checkout' => $outline('Checkout', 'all', [
                $slot('cart', 'Cart and options', 'Customers must be able to review and change their order.'),
                $slot('totals', 'Total and tax', 'The price must be visible before anyone pays.'),
                $slot('payment', 'Payment', 'The payment provider controls this step.'),
            ]),
            'watch' => $outline('Watch', 'signed', [
                $slot('player', 'Media access', 'Playback requires an authorized media service.'),
            ]),
            'subscriptions' => $outline('Subscriptions', 'signed', [
                $slot('services', 'Subscriptions', 'Customers must always be able to manage their services.'),
            ]),
            'billing' => $outline('Billing', 'signed', [
                $slot('invoices', 'Invoices', 'Customers must always be able to access their invoices.'),
            ]),
            'login' => $outline('Sign in', 'guest', [
                $slot('form', 'Sign-in form', 'Authentication is controlled by the shop.'),
            ]),
            'dashboard' => ['name' => 'Dashboard', 'audience' => 'signed', 'layout' => [
                $slot('membership', 'Membership and notices', 'Access, outages and payment notices must remain visible.'), $region('main', 'dashboard'), $slot('extensions', 'From extensions', 'Installed extensions control this area.'), $region('end', 'dashboard'),
            ]],
        ];
    }

    public static function widgets(): array
    {
        static $registry;
        if (isset($registry)) {
            return $registry;
        }
        $text = ['id' => 'text', 'name' => 'Text', 'type' => 'text', 'max' => 4096, 'default' => ''];
        $title = ['id' => 'title', 'name' => 'Heading', 'max' => 180] + $text;
        $choice = static fn (string $id, string $name, array $choices) => [
            'id' => $id, 'name' => $name, 'type' => 'choice', 'choices' => $choices, 'default' => array_key_first($choices),
        ];
        $base = ['pages' => ['home', 'dashboard'], 'version' => 1, 'category' => 'Content', 'children' => 0, 'capabilities' => [], 'sources' => [],
            'policy' => 'public', 'responsive' => 'fluid', 'states' => ['empty' => 'omit']];
        $commerce = ['category' => 'Commerce', 'policy' => 'owner', 'fields' => [$title], 'variants' => ['list', 'card'],
            'states' => ['empty' => 'No records', 'denied' => 'omit', 'unavailable' => 'Unavailable']] + $base;
        $media = ['category' => 'Media', 'pages' => ['dashboard'], 'capabilities' => ['media'],
            'fields' => [$title, ['id' => 'count', 'name' => 'Items', 'type' => 'range', 'min' => 1, 'max' => 8, 'default' => 5]],
            'states' => ['empty' => 'No records', 'unavailable' => 'Unavailable', 'loading' => 'Loading', 'denied' => 'omit', 'stale' => 'Last known data']] + $commerce;
        $box = ['category' => 'Layout', 'children' => 12] + $base;
        $grid = ['fields' => [['type' => 'range', 'id' => 'columns', 'name' => 'Columns', 'min' => 1, 'max' => 4, 'default' => 2]]] + $box;

        $registry = [
            'core.text' => ['name' => 'Text', 'fields' => [$text], 'variants' => ['body', 'heading']] + $base,
            'core.banner' => ['name' => 'Banner', 'fields' => [$text], 'variants' => ['plain', 'strong']] + $base,
            'core.hero' => ['name' => 'Hero', 'fields' => [$title, $text], 'variants' => ['start', 'center']] + $base,
            'core.faq' => ['name' => 'Questions', 'fields' => [$title, $text], 'variants' => ['closed', 'open']] + $base,
            'core.image' => ['name' => 'Image', 'fields' => [
                $choice('image', 'Theme image', ['art_front' => 'Front page', 'art_door' => 'Sign in', 'art_logo' => 'Logo']),
                ['id' => 'alt', 'name' => 'Describe the picture', 'max' => 250] + $text,
            ], 'variants' => ['natural', 'wide', 'square']] + $base,
            'core.button' => ['name' => 'Button', 'fields' => [$text,
                $choice('link', 'Destination', ['/' => 'Front page', '/products' => 'Shop', '/login' => 'Sign in', '/dashboard' => 'Dashboard']),
            ], 'variants' => ['filled', 'outline']] + $base,
            'core.divider' => ['name' => 'Divider', 'category' => 'Layout', 'fields' => [], 'variants' => ['line', 'space']] + $base,
            'core.section' => ['name' => 'Section', 'root' => true, 'variants' => ['full', 'narrow'],
                'fields' => [$choice('align', 'Alignment', ['start' => 'Start', 'center' => 'Center', 'end' => 'End'])]] + $box,
            'core.columns' => ['name' => 'Columns', 'variants' => ['equal', 'lead']] + $grid,
            'core.grid' => ['name' => 'Grid', 'variants' => ['equal', 'compact']] + $grid,
            'shop.subscriptions' => ['name' => 'Subscriptions', 'variants' => ['list', 'card', 'rings', 'metal'],
                'designs' => ['rings' => [], 'metal' => []], 'sources' => ['own.services']] + $commerce,
            'shop.plans' => ['name' => 'Plans', 'category' => 'Commerce', 'pages' => ['home'],
                'sources' => ['storefront.products'], 'variants' => ['cards', 'rows', 'orbit'], 'designs' => ['orbit' => []],
                'fields' => [$title, ['id' => 'count', 'name' => 'Items', 'type' => 'range', 'min' => 2, 'max' => 4, 'default' => 3]]] + $base,
            'shop.invoices' => ['name' => 'Invoices', 'sources' => ['own.invoices']] + $commerce,
            'shop.credit' => ['name' => 'Account credit', 'sources' => ['own.credits']] + $commerce,
            'media.continue' => ['name' => 'Continue watching', 'sources' => ['own.continue']] + $media,
            'media.added' => ['name' => 'Recently added', 'sources' => ['own.new']] + $media,
            'media.requests' => ['name' => 'Requests', 'sources' => ['own.requests'], 'capabilities' => ['media', 'requests']] + $media,
            'media.status' => ['name' => 'Server status', 'sources' => ['own.servers']] + $media,
            'media.coming' => ['name' => 'Upcoming releases', 'sources' => ['own.coming']] + $media,
            'media.libraries' => ['name' => 'Libraries', 'sources' => ['own.libraries']] + $media,
            'stats.spend' => ['name' => 'Paid this year', 'category' => 'Statistics', 'sources' => ['own.invoices']] + $commerce,
            'stats.minutes' => ['name' => 'Time watched', 'category' => 'Statistics', 'capabilities' => ['media', 'stats'],
                'sources' => ['own.stats'], 'fields' => [$title]] + $media,
            'shop.renewal' => ['name' => 'Next renewal', 'sources' => ['own.services']] + $commerce,
        ];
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

    private static function fields(mixed $value, array $allowed): void
    {
        if (!is_array($value) || array_diff(array_keys($value), $allowed)) {
            throw new InvalidArgumentException('Unexpected settings');
        }
    }

    /** Validate the entire tree, including hidden nodes. IDs are unique across all pages. */
    public static function validate(array $document, string $design, bool $publish = false): void
    {
        $encoded = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 32);
        if ($encoded === false || strlen($encoded) > self::MAX_BYTES || ($document['schema'] ?? null) !== 1
            || ($document['contract'] ?? null) !== 1 || ($document['parent'] ?? null) !== $design) {
            throw new InvalidArgumentException('Incompatible or oversized layout');
        }
        self::fields($document, [...array_keys(self::blank($design)), 'tokens']);
        if (array_key_exists('tokens', $document)) {
            self::tokens($document['tokens'], 'radius');
        }
        $pages = self::pages();
        self::fields($document['pages'] ?? null, array_keys($pages));
        $ids = [];
        foreach ($document['pages'] as $page => $data) {
            self::fields($data, ['regions']);
            $regions = [];
            foreach ($pages[$page]['layout'] as $entry) {
                if (isset($entry['slot']) && is_array($data['regions'] ?? null) && array_key_exists($entry['slot'], $data['regions'])) {
                    throw new InvalidArgumentException($entry['reason']);
                }
                if (isset($entry['region'])) {
                    $regions[$entry['region']] = $entry;
                }
            }
            if (!empty($pages[$page]['readOnly'])) {
                throw new InvalidArgumentException('Not editable yet');
            }
            self::fields($data['regions'] ?? null, array_keys($regions));
            $count = 0;
            foreach ($data['regions'] as $key => $nodes) {
                self::nodes($nodes, $regions[$key], 1, $ids, $count, $publish);
            }
        }
    }

    private static function nodes(mixed $nodes, array $region, int $depth, array &$ids, int &$count, bool $publish): void
    {
        if (!is_array($nodes) || !array_is_list($nodes)) {
            throw new InvalidArgumentException('Invalid placement or too many children');
        }
        if (count($nodes) > $region['limit']) {
            throw new InvalidArgumentException('No room for another part here');
        }
        if ($depth > 4 && $nodes) {
            throw new InvalidArgumentException('Limit of 60 parts and four levels per page');
        }
        $widgets = self::widgets();
        foreach ($nodes as $node) {
            self::fields($node, ['id', 'type', 'version', 'variant', 'props', 'children', 'hidden', 'locked', 'when', 'style']);
            if (array_key_exists('style', $node)) {
                self::tokens($node['style'], 'weight');
            }
            $id = $node['id'] ?? null;
            if (++$count > 60) {
                throw new InvalidArgumentException('Limit of 60 parts and four levels per page');
            }
            if (!in_array($node['type'] ?? null, $region['only'], true)) {
                throw new InvalidArgumentException('This part is unavailable here');
            }
            if (!is_string($id) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id)
                || isset($ids[$id])) {
                throw new InvalidArgumentException('Invalid component identity or placement');
            }
            $ids[$id] = true;
            $widget = $widgets[$node['type']];
            if ($depth > 1 && !empty($widget['root'])) {
                throw new InvalidArgumentException('Sections belong directly on the page');
            }
            if (($node['version'] ?? null) !== $widget['version']
                || (array_key_exists('variant', $node) && !in_array($node['variant'], $widget['variants'], true))) {
                throw new InvalidArgumentException('Incompatible component');
            }
            foreach (['locked', 'hidden'] as $flag) {
                if (array_key_exists($flag, $node) && !is_bool($node[$flag])) {
                    throw new InvalidArgumentException('Invalid component flag');
                }
            }
            if (array_key_exists('when', $node)) {
                self::fields($node['when'], ['stages']);
                $stages = $node['when']['stages'] ?? null;
                if (!is_array($stages) || !array_is_list($stages) || count($stages) > count(Audience::STAGES)) {
                    throw new InvalidArgumentException('Invalid customer stages');
                }
                foreach ($stages as $stage) {
                    if (!in_array($stage, Audience::STAGES, true)) {
                        throw new InvalidArgumentException('Unknown customer stage');
                    }
                }
            }
            $node += ['props' => [], 'children' => []];
            $schema = array_column($widget['fields'], null, 'id');
            self::fields($node['props'], array_keys($schema));
            foreach ($node['props'] as $key => $value) {
                $field = $schema[$key];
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
            if ($publish && $node['type'] === 'core.image' && trim($node['props']['alt'] ?? '') === '') {
                throw new InvalidArgumentException('Describe every image before publishing');
            }
            self::nodes($node['children'], ['limit' => $widget['children']] + $region, $depth + 1, $ids, $count, $publish);
        }
    }

    public static function render(array $document, string $design, string $area, ?Audience $audience = null, ?array $shelves = null): string
    {
        self::validate($document, $design);
        [$page, $region] = explode('.', $area, 2);

        $html = self::draw($document['pages'][$page]['regions'][$region] ?? [], $audience ?? Audience::sample('guest'), $design, $shelves);
        $radius = $document['tokens']['radius'] ?? null;

        return $html !== '' && $radius !== null ? '<div data-radius="' . $radius . '">' . $html . '</div>' : $html;
    }

    /** Only raster files already configured by the native design, never a document-supplied path. */
    private static function image(array $props, string $variant, string $id, string $design): string
    {
        $alt = trim($props['alt'] ?? '');
        if ($alt === '') {
            return '';
        }
        $field = $props['image'] ?? 'art_front';
        $file = config("settings.theme_{$design}_$field");
        if (!is_string($file) || !preg_match('~^(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:png|webp|jpe?g)$~iD', $file)) {
            return '';
        }
        $src = '/storage/' . $file;

        return '<img ' . $id . ' loading="lazy" class="pw-studio-' . $variant . '" alt="' . htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" src="' . $src . '">';
    }

    public static function visible(array $node, Audience $audience): bool
    {
        return empty($node['hidden']) && (!isset($node['when']) || in_array($audience->stage(), $node['when']['stages'], true));
    }

    /** Only product cards prepared by the native storefront. Null denotes a synthetic preview. */
    private static function plans(?array $shelves, int $count, string $variant, string $title, string $id): string
    {
        $shelves ??= [['products' => [
            ['name' => 'Starter', 'price' => '€5', 'period' => __('monthly'), 'url' => '#'],
            ['name' => 'Family', 'price' => '€12', 'period' => __('monthly'), 'url' => '#'],
        ]]];
        $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $items = '';
        foreach ($shelves as $shelf) {
            foreach ($shelf['products'] as $product) {
                $name = $escape($product['name']);
                $url = $escape($product['url']);
                $price = $escape($product['price'] ?? __('Unavailable'));
                $period = $escape($product['period']);
                $items .= "<li><a href=\"$url\"><strong>$name</strong><span>$price $period</span></a></li>";
                if (--$count === 0) {
                    break 2;
                }
            }
        }
        $title = $title ?: $escape(__('Plans'));

        return $items === '' ? '' : "<section $id><h2>$title</h2><ul class=\"pw-studio-plans pw-studio-$variant\">$items</ul></section>";
    }

    private static function draw(array $nodes, Audience $audience, string $design, ?array $shelves): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if (!self::visible($node, $audience)) {
                continue;
            }
            $id = 'data-node="' . $node['id'] . '"';
            if (isset($node['style']['weight'])) {
                $id .= ' data-weight="' . $node['style']['weight'] . '"';
            }
            $text = htmlspecialchars($node['props']['text'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $title = htmlspecialchars($node['props']['title'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $widget = self::widgets()[$node['type']];
            $variant = $node['variant'] ?? $widget['variants'][0];
            if (isset($widget['designs'][$variant]) && !in_array($design, $widget['designs'][$variant], true)) {
                $variant = $widget['variants'][0];
            }
            $align = $node['props']['align'] ?? 'start';
            $link = $node['props']['link'] ?? '/';
            $open = $variant === 'open' ? ' open' : '';
            $columns = $node['props']['columns'] ?? 2;
            if (isset(MediaFragments::SOURCES[$node['type']]) && $audience->isLive()) {
                if ($audience->mediaEnabled($node['type'])) {
                    $heading = $title ?: htmlspecialchars(__(self::widgets()[$node['type']]['name']), ENT_QUOTES, 'UTF-8');
                    $html .= '<section ' . $id . '><h2>' . $heading . '</h2><div data-studio-media id="studio-' . $node['id'] . '" aria-live="polite">' . htmlspecialchars(__('Loading')) . '</div></section>';
                }
                continue;
            }
            if (self::widgets()[$node['type']]['policy'] === 'owner') {
                $rows = $audience->rows($node['type']);
                if ($rows === null) {
                    continue;
                }
                $heading = $title ?: htmlspecialchars(__(self::widgets()[$node['type']]['name']), ENT_QUOTES, 'UTF-8');
                $html .= "<section $id class=\"pw-studio-$variant\"><h2>$heading</h2><ul>";
                foreach (($node['type'] === 'stats.spend' ? $rows : array_slice($rows, 0, $node['props']['count'] ?? 5)) ?: [__('No records')] as $value) {
                    $html .= '<li>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
                }
                $html .= '</ul></section>';
                continue;
            }
            $html .= match ($node['type']) {
                'core.text' => $text === '' ? '' : ($variant === 'heading' ? "<h2 $id>$text</h2>" : "<p $id>$text</p>"),
                'core.banner' => $text === '' ? '' : "<aside $id>" . ($variant === 'strong' ? "<strong>$text</strong>" : $text) . '</aside>',
                'core.divider' => $variant === 'space' ? "<div $id class=\"pw-studio-space\"></div>" : "<hr $id>",
                'shop.plans' => self::plans($shelves, $node['props']['count'] ?? 3, $variant, $title, $id),
                'core.hero' => "<section $id class=\"pw-studio-$variant\"><h2>$title</h2><p>$text</p></section>",
                'core.button' => $text === '' ? '' : "<a $id class=\"pw-studio-button pw-studio-$variant\" href=\"$link\">$text</a>",
                'core.faq' => $title === '' ? '' : "<details $id$open><summary>$title</summary><p>$text</p></details>",
                'core.image' => self::image($node['props'] ?? [], $variant, $id, $design),
                'core.section' => "<section $id class=\"pw-studio-$align pw-studio-$variant\">" . self::draw($node['children'] ?? [], $audience, $design, $shelves) . '</section>',
                'core.grid', 'core.columns' => "<div $id class=\"pw-studio-grid pw-studio-$columns pw-studio-$variant\">" . self::draw($node['children'] ?? [], $audience, $design, $shelves) . '</div>',
                default => throw new InvalidArgumentException('No renderer for component'),
            };
        }

        return $html;
    }
}
