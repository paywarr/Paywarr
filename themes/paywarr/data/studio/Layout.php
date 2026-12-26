<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

require_once __DIR__ . '/Audience.php';

/** Shared by the optional editor and native customer views. No dependency on Livewire. */
final class Layout
{
    public const MAX_BYTES = 400000;

    public static function blank(string $design): array
    {
        return ['schema' => 1, 'contract' => 1, 'parent' => $design, 'pages' => []];
    }

    public static function pages(): array
    {
        $region = static fn (string $id) => ['region' => $id, 'limit' => 12, 'only' => array_keys(self::widgets())];

        return [
            'home' => ['name' => 'Front page', 'layout' => [
                ['slot' => 'access'], $region('hero'), $region('main'), $region('end'),
            ]],
            'dashboard' => ['name' => 'Dashboard', 'layout' => [
                ['slot' => 'membership'], $region('main'), ['slot' => 'extensions'], $region('end'),
            ]],
        ];
    }

    public static function widgets(): array
    {
        $text = ['id' => 'text', 'name' => 'Text', 'type' => 'text', 'max' => 4096, 'default' => ''];
        $title = ['id' => 'title', 'name' => 'Heading', 'max' => 180] + $text;
        $choice = static fn (string $id, string $name, array $choices) => [
            'id' => $id, 'name' => $name, 'type' => 'choice', 'choices' => $choices, 'default' => array_key_first($choices),
        ];
        $base = ['version' => 1, 'category' => 'Content', 'children' => 0, 'capabilities' => [], 'sources' => [],
            'policy' => 'public', 'responsive' => 'fluid', 'states' => ['empty' => 'omit']];
        $commerce = ['category' => 'Commerce', 'policy' => 'owner', 'fields' => [$title], 'variants' => ['list', 'card'],
            'states' => ['empty' => 'No records', 'denied' => 'omit', 'unavailable' => 'Unavailable']] + $base;
        $box = ['category' => 'Layout', 'children' => 12] + $base;
        $grid = ['fields' => [['type' => 'range', 'id' => 'columns', 'name' => 'Columns', 'min' => 1, 'max' => 4, 'default' => 2]]] + $box;

        return [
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
            'shop.subscriptions' => ['name' => 'Subscriptions', 'sources' => ['own.services']] + $commerce,
            'shop.invoices' => ['name' => 'Invoices', 'sources' => ['own.invoices']] + $commerce,
            'shop.credit' => ['name' => 'Account credit', 'sources' => ['own.credits']] + $commerce,
            'shop.renewal' => ['name' => 'Next renewal', 'sources' => ['own.services']] + $commerce,
        ];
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
        self::fields($document, array_keys(self::blank($design)));
        $pages = self::pages();
        self::fields($document['pages'] ?? null, array_keys($pages));
        $ids = [];
        foreach ($document['pages'] as $page => $data) {
            self::fields($data, ['regions']);
            $regions = [];
            foreach ($pages[$page]['layout'] as $entry) {
                if (isset($entry['region'])) {
                    $regions[$entry['region']] = $entry;
                }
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
        if (!is_array($nodes) || !array_is_list($nodes) || count($nodes) > $region['limit'] || ($depth > 4 && $nodes)) {
            throw new InvalidArgumentException('Invalid placement or too many children');
        }
        $widgets = self::widgets();
        foreach ($nodes as $node) {
            self::fields($node, ['id', 'type', 'version', 'variant', 'props', 'children', 'hidden', 'locked', 'when']);
            $id = $node['id'] ?? null;
            if (++$count > 60 || !is_string($id) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id)
                || isset($ids[$id]) || !in_array($node['type'] ?? null, $region['only'], true)) {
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

    public static function render(array $document, string $design, string $area, ?Audience $audience = null): string
    {
        self::validate($document, $design);
        [$page, $region] = explode('.', $area, 2);

        return self::draw($document['pages'][$page]['regions'][$region] ?? [], $audience ?? Audience::sample('guest'), $design);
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

    private static function draw(array $nodes, Audience $audience, string $design): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if (($node['hidden'] ?? false) || (isset($node['when']) && !in_array($audience->stage(), $node['when']['stages'], true))) {
                continue;
            }
            $id = 'data-node="' . $node['id'] . '"';
            $text = htmlspecialchars($node['props']['text'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $title = htmlspecialchars($node['props']['title'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $variant = $node['variant'] ?? self::widgets()[$node['type']]['variants'][0];
            $align = $node['props']['align'] ?? 'start';
            $link = $node['props']['link'] ?? '/';
            $open = $variant === 'open' ? ' open' : '';
            $columns = $node['props']['columns'] ?? 2;
            if (str_starts_with($node['type'], 'shop.')) {
                $rows = $audience->rows($node['type']);
                if ($rows === null) {
                    continue;
                }
                $heading = $title ?: htmlspecialchars(__(self::widgets()[$node['type']]['name']), ENT_QUOTES, 'UTF-8');
                $html .= "<section $id class=\"pw-studio-$variant\"><h2>$heading</h2><ul>";
                foreach ($rows ?: [__('No records')] as $value) {
                    $html .= '<li>' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
                }
                $html .= '</ul></section>';
                continue;
            }
            $html .= match ($node['type']) {
                'core.text' => $text === '' ? '' : ($variant === 'heading' ? "<h2 $id>$text</h2>" : "<p $id>$text</p>"),
                'core.banner' => $text === '' ? '' : "<aside $id>" . ($variant === 'strong' ? "<strong>$text</strong>" : $text) . '</aside>',
                'core.divider' => $variant === 'space' ? "<div $id class=\"pw-studio-space\"></div>" : "<hr $id>",
                'core.hero' => "<section $id class=\"pw-studio-$variant\"><h2>$title</h2><p>$text</p></section>",
                'core.button' => $text === '' ? '' : "<a $id class=\"pw-studio-button pw-studio-$variant\" href=\"$link\">$text</a>",
                'core.faq' => $title === '' ? '' : "<details $id$open><summary>$title</summary><p>$text</p></details>",
                'core.image' => self::image($node['props'] ?? [], $variant, $id, $design),
                'core.section' => "<section $id class=\"pw-studio-$align pw-studio-$variant\">" . self::draw($node['children'] ?? [], $audience, $design) . '</section>',
                'core.grid', 'core.columns' => "<div $id class=\"pw-studio-grid pw-studio-$columns pw-studio-$variant\">" . self::draw($node['children'] ?? [], $audience, $design) . '</div>',
                default => throw new InvalidArgumentException('No renderer for component'),
            };
        }

        return $html;
    }
}
