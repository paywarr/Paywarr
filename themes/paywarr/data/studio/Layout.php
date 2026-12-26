<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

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
        $base = ['version' => 1, 'category' => 'Content', 'children' => 0, 'capabilities' => [], 'sources' => [],
            'policy' => 'public', 'responsive' => 'fluid', 'states' => ['empty' => 'omit']];

        return [
            'core.text' => ['name' => 'Text', 'fields' => [$text], 'variants' => ['body', 'heading']] + $base,
            'core.banner' => ['name' => 'Banner', 'fields' => [$text], 'variants' => ['plain', 'strong']] + $base,
            'core.divider' => ['name' => 'Divider', 'category' => 'Layout', 'fields' => [], 'variants' => ['line']] + $base,
            'core.columns' => ['name' => 'Columns', 'category' => 'Layout', 'children' => 12,
                'fields' => [['type' => 'range', 'id' => 'columns', 'name' => 'Columns', 'min' => 1, 'max' => 4, 'default' => 2]],
                'variants' => ['equal']] + $base,
        ];
    }

    private static function fields(mixed $value, array $allowed): void
    {
        if (!is_array($value) || array_diff(array_keys($value), $allowed)) {
            throw new InvalidArgumentException('Unexpected settings');
        }
    }

    /** Validate the entire tree, including hidden nodes. IDs are unique across all pages. */
    public static function validate(array $document, string $design): void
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
                self::nodes($nodes, $regions[$key], 1, $ids, $count);
            }
        }
    }

    private static function nodes(mixed $nodes, array $region, int $depth, array &$ids, int &$count): void
    {
        if (!is_array($nodes) || !array_is_list($nodes) || count($nodes) > $region['limit'] || ($depth > 4 && $nodes)) {
            throw new InvalidArgumentException('Invalid placement or too many children');
        }
        $widgets = self::widgets();
        foreach ($nodes as $node) {
            self::fields($node, ['id', 'type', 'version', 'variant', 'props', 'children', 'hidden', 'locked']);
            $id = $node['id'] ?? null;
            if (++$count > 60 || !is_string($id) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id)
                || isset($ids[$id]) || !in_array($node['type'] ?? null, $region['only'], true)) {
                throw new InvalidArgumentException('Invalid component identity or placement');
            }
            $ids[$id] = true;
            $widget = $widgets[$node['type']];
            if (($node['version'] ?? null) !== $widget['version']
                || (array_key_exists('variant', $node) && !in_array($node['variant'], $widget['variants'], true))) {
                throw new InvalidArgumentException('Incompatible component');
            }
            foreach (['locked', 'hidden'] as $flag) {
                if (array_key_exists($flag, $node) && !is_bool($node[$flag])) {
                    throw new InvalidArgumentException('Invalid component flag');
                }
            }
            $node += ['props' => [], 'children' => []];
            $schema = array_column($widget['fields'], null, 'id');
            self::fields($node['props'], array_keys($schema));
            foreach ($node['props'] as $key => $value) {
                $field = $schema[$key];
                $valid = match ($field['type']) {
                    'text' => is_string($value) && strlen($value) <= $field['max'],
                    'range' => is_int($value) && $value >= $field['min'] && $value <= $field['max'],
                    default => false,
                };
                if (!$valid) {
                    throw new InvalidArgumentException('Invalid component value');
                }
            }
            self::nodes($node['children'], ['limit' => $widget['children']] + $region, $depth + 1, $ids, $count);
        }
    }

    public static function render(array $document, string $design, string $area): string
    {
        self::validate($document, $design);
        [$page, $region] = explode('.', $area, 2);

        return self::draw($document['pages'][$page]['regions'][$region] ?? []);
    }

    private static function draw(array $nodes): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if ($node['hidden'] ?? false) {
                continue;
            }
            $id = 'data-node="' . $node['id'] . '"';
            $text = htmlspecialchars($node['props']['text'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $variant = $node['variant'] ?? '';
            $columns = $node['props']['columns'] ?? 2;
            $html .= match ($node['type']) {
                'core.text' => $text === '' ? '' : ($variant === 'heading' ? "<h2 $id>$text</h2>" : "<p $id>$text</p>"),
                'core.banner' => $text === '' ? '' : "<aside $id>" . ($variant === 'strong' ? "<strong>$text</strong>" : $text) . '</aside>',
                'core.divider' => "<hr $id>",
                'core.columns' => "<div $id class=\"pw-studio-grid pw-studio-$columns\">" . self::draw($node['children']) . '</div>',
                default => throw new InvalidArgumentException('No renderer for component'),
            };
        }

        return $html;
    }
}
