<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

/**
 * What a document says about the look: design values for the shop, a page or a part, on every screen or one kind, and the owner's own CSS.
 * Everything printed is made here from checked values and the design's own selectors; no text from a document reaches the page as CSS.
 */
final class Look
{
    /** "var": the design's own colour it replaces. "simple": shown before Advanced is chosen. */
    public const TOKENS = [
        'accent' => ['name' => 'Accent', 'group' => 'Colours', 'type' => 'color', 'var' => 'primary', 'simple' => true, 'help' => 'Main buttons and what is chosen'],
        'onAccent' => ['name' => 'Text on accent', 'group' => 'Colours', 'type' => 'color', 'var' => 'on-primary'],
        'background' => ['name' => 'Page', 'group' => 'Colours', 'type' => 'color', 'var' => 'background', 'simple' => true],
        'surface' => ['name' => 'Cards', 'group' => 'Colours', 'type' => 'color', 'var' => 'background-secondary'],
        'ink' => ['name' => 'Text', 'group' => 'Colours', 'type' => 'color', 'var' => 'base'],
        'muted' => ['name' => 'Quiet text', 'group' => 'Colours', 'type' => 'color', 'var' => 'muted'],
        'line' => ['name' => 'Lines', 'group' => 'Colours', 'type' => 'color', 'var' => 'neutral'],
        'scale' => ['name' => 'Text size', 'group' => 'Type', 'type' => 'range', 'min' => 85, 'max' => 130, 'step' => 5, 'unit' => '%', 'simple' => true],
        'weight' => ['name' => 'Heading weight', 'group' => 'Type', 'type' => 'range', 'min' => 300, 'max' => 800, 'step' => 50, 'unit' => ''],
        'space' => ['name' => 'Room between parts', 'group' => 'Space', 'type' => 'range', 'min' => 8, 'max' => 56, 'step' => 4, 'unit' => 'px', 'simple' => true],
        'radius' => ['name' => 'Corners', 'group' => 'Shape', 'type' => 'range', 'min' => 0, 'max' => 28, 'step' => 2, 'unit' => 'px', 'simple' => true],
        'border' => ['name' => 'Border', 'group' => 'Shape', 'type' => 'range', 'min' => 0, 'max' => 3, 'step' => 1, 'unit' => 'px'],
        'shadow' => ['name' => 'Shadow', 'group' => 'Shape', 'type' => 'choice', 'choices' => ['none' => 'None', 'soft' => 'Soft', 'deep' => 'Deep'], 'simple' => true],
    ];

    /** Shape and room, never colours. */
    public const PRESETS = [
        'theme' => ['name' => 'As the theme', 'tokens' => []],
        'calm' => ['name' => 'Calm', 'tokens' => ['space' => 36, 'radius' => 20, 'scale' => 105, 'shadow' => 'none']],
        'compact' => ['name' => 'Compact', 'tokens' => ['space' => 12, 'radius' => 4, 'scale' => 90]],
        'bold' => ['name' => 'Bold', 'tokens' => ['weight' => 800, 'scale' => 115, 'radius' => 0, 'border' => 2, 'shadow' => 'none']],
    ];

    public const SCREENS = [
        'desktop' => '(min-width: 64rem)',
        'tablet' => '(min-width: 48rem) and (max-width: 63.99rem)',
        'mobile' => '(max-width: 47.99rem)',
    ];

    /** The names of our pages as layouts/app prints them in data-pw-page. */
    public const PAGE_NAMES = ['subscriptions' => 'services', 'billing' => 'invoices'];

    private const BODY = 'body.wh-v2[data-paywarr-theme]';

    /** @param array<int, string>|null $only */
    public static function check(mixed $values, ?array $only = null): void
    {
        if (!is_array($values) || array_diff_key($values, self::TOKENS) || ($only !== null && array_diff(array_keys($values), $only))) {
            throw new InvalidArgumentException('Unexpected settings');
        }
        foreach ($values as $key => $value) {
            $rule = self::TOKENS[$key];
            $valid = match ($rule['type']) {
                'color' => is_string($value) && preg_match('/^#[0-9a-f]{6}$/D', $value) === 1,
                'choice' => is_string($value) && isset($rule['choices'][$value]),
                'range' => is_int($value) && $value >= $rule['min'] && $value <= $rule['max'] && ($value - $rule['min']) % $rule['step'] === 0,
            };
            if (!$valid) {
                throw new InvalidArgumentException('Invalid design value');
            }
        }
    }

    /** @return array<int, string> */
    public static function colors(): array
    {
        return array_keys(array_filter(self::TOKENS, fn (array $rule): bool => $rule['type'] === 'color'));
    }

    /** "#rrggbb" as the designs' own variables have it. */
    public static function hsl(string $hex): string
    {
        [$r, $g, $b] = array_map(fn (string $part): float => hexdec($part) / 255, str_split(substr($hex, 1), 2));
        [$high, $low] = [max($r, $g, $b), min($r, $g, $b)];
        $light = ($high + $low) / 2;
        $span = $high - $low;
        if ($span == 0) {
            return sprintf('0 0%% %s%%', round($light * 100, 1));
        }
        $hue = match ($high) {
            $r => fmod(($g - $b) / $span + 6, 6),
            $g => ($b - $r) / $span + 2,
            default => ($r - $g) / $span + 4,
        };

        return sprintf('%s %s%% %s%%', round($hue * 60, 1), round($span / (1 - abs(2 * $light - 1)) * 100, 1), round($light * 100, 1));
    }

    /** The colours a document chose that cannot be read on each other. $base: the design's own, as "#rrggbb". @return array<int, string> */
    public static function unreadable(array $document, array $base): array
    {
        $light = static function (string $hex): float {
            $sum = 0;
            foreach (str_split(substr($hex, 1), 2) as $i => $part) {
                $v = hexdec($part) / 255;
                $sum += [.2126, .7152, .0722][$i] * ($v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4);
            }

            return $sum;
        };
        $found = [];
        $sets = ['' => $document['tokens'] ?? []];
        foreach ($document['pages'] ?? [] as $page => $data) {
            $sets[$page] = ($data['tokens'] ?? []) + $sets[''];
        }
        foreach ($sets as $where => $own) {
            $now = $own + $base;
            foreach ([['ink', 'background', 4.5], ['ink', 'surface', 4.5], ['muted', 'background', 4.5], ['muted', 'surface', 4.5], ['onAccent', 'accent', 4.5], ['accent', 'background', 3]] as [$text, $behind, $least]) {
                // Only what this document changed is its responsibility.
                if ((!isset($own[$text]) && !isset($own[$behind])) || !isset($now[$text], $now[$behind])) {
                    continue;
                }
                [$a, $b] = [$light($now[$text]), $light($now[$behind])];
                $ratio = (max($a, $b) + .05) / (min($a, $b) + .05);
                if ($ratio < $least) {
                    $found["$text.$behind"] ??= ['where' => (string) $where, 'text' => $text, 'on' => $behind, 'ratio' => floor($ratio * 10) / 10, 'least' => $least];
                }
            }
        }

        return array_values($found);
    }

    /** @param array{parts?: array<string, string>, space?: array<string, int>, modes?: bool} $theme the design's theme.php */
    public static function css(array $document, array $theme): string
    {
        $parts = $theme['parts'] ?? [];
        $css = self::rules('shop', '', $document['tokens'] ?? [], $theme);
        foreach ($document['at'] ?? [] as $screen => $own) {
            $css .= $screen === 'dark'
                ? (empty($theme['modes']) ? '' : self::variables('.dark', $own['tokens'] ?? []))
                : self::on($screen, self::rules('shop', '', $own['tokens'] ?? [], $theme));
        }
        foreach ($document['pages'] ?? [] as $page => $data) {
            $name = self::PAGE_NAMES[$page] ?? $page;
            $css .= self::rules('page', $name, $data['tokens'] ?? [], $theme);
            foreach ($data['at'] ?? [] as $screen => $own) {
                $css .= self::on($screen, self::rules('page', $name, $own['tokens'] ?? [], $theme));
            }
            foreach ($data['regions'] as $nodes) {
                $css .= self::nodes($nodes, $theme);
            }
        }
        foreach ($document['shared'] ?? [] as $shared) {
            $css .= self::nodes([$shared['node']], $theme);
        }
        $own = $document['css'] ?? [];
        // Never the pages where people pay or sign in: a rule of the owner's own must not be able to hide a price or a form (data-pw-guarded in layouts/app).
        $css .= Css::compile((string) ($own['global'] ?? ''), self::BODY . ':not([data-pw-guarded]) main', $parts)['css'];
        foreach ($own['page'] ?? [] as $page => $text) {
            $css .= Css::compile($text, self::BODY . '[data-pw-page="' . (self::PAGE_NAMES[$page] ?? $page) . '"]:not([data-pw-guarded]) main', $parts)['css'];
        }
        foreach ($own['node'] ?? [] as $id => $text) {
            $css .= Css::compile($text, self::BODY . ' [data-node="' . $id . '"]', $parts, true)['css'];
        }

        return $css;
    }

    private static function on(string $screen, string $css): string
    {
        return $css === '' ? '' : '@media ' . self::SCREENS[$screen] . " {\n$css}\n";
    }

    private static function variables(string $selector, array $tokens): string
    {
        $vars = '';
        foreach ($tokens as $key => $value) {
            if (isset(self::TOKENS[$key]['var'])) {
                $vars .= ' --color-' . self::TOKENS[$key]['var'] . ': ' . self::hsl($value) . ';';
            }
        }

        return $vars === '' ? '' : "$selector {{$vars} }\n";
    }

    private static function nodes(array $nodes, array $theme): string
    {
        $css = '';
        foreach ($nodes as $node) {
            if (!isset(Layout::widgets()[$node['type']])) {
                // An extension's part that is not drawn now needs no look, and nobody has checked what is in it.
                continue;
            }
            $css .= self::rules('part', $node['id'], $node['style'] ?? [], $theme);
            $self = self::BODY . ' [data-node="' . $node['id'] . '"]';
            foreach ($node['at'] ?? [] as $screen => $own) {
                $rules = self::rules('part', $node['id'], $own['style'] ?? [], $theme);
                if (isset($own['props']['columns'])) {
                    $rules .= "$self { grid-template-columns: repeat(" . (int) $own['props']['columns'] . ', minmax(0, 1fr)) !important; }' . "\n";
                }
                $css .= self::on($screen, $rules);
            }
            foreach (isset($node['when']['devices']) ? array_diff(array_keys(self::SCREENS), $node['when']['devices']) : [] as $screen) {
                $css .= self::on($screen, "$self { display: none !important; }\n");
            }
            $css .= self::nodes($node['children'] ?? [], $theme);
        }

        return $css;
    }

    private static function rules(string $level, string $name, array $tokens, array $theme): string
    {
        if (!$tokens) {
            return '';
        }
        $scope = match ($level) {
            'shop' => self::BODY,
            'page' => self::BODY . "[data-pw-page=\"$name\"]",
            default => self::BODY . " [data-node=\"$name\"]",
        };
        // A design that is both light and dark keeps its own dark ground; its accent is one for both.
        $modes = $level === 'shop' && !empty($theme['modes']);
        $accent = array_flip(['accent', 'onAccent']);
        $css = $level !== 'shop' ? self::variables($scope, $tokens)
            : self::variables(':root, .dark', $modes ? array_intersect_key($tokens, $accent) : $tokens) . ($modes ? self::variables(':root:not(.dark)', array_diff_key($tokens, $accent)) : '');
        if ($level === 'part') {
            $own = (isset($tokens['ink']) ? ' color: hsl(var(--color-base));' : '') . (isset($tokens['background']) ? ' background: hsl(var(--color-background));' : '')
                . (isset($tokens['scale']) ? ' font-size: ' . $tokens['scale'] / 100 . 'rem;' : '');
            $css .= $own === '' ? '' : "$scope {{$own} }\n";
        } elseif (isset($tokens['scale'])) {
            $css .= ($level === 'shop' ? 'html' : "html:has($scope)") . " { font-size: {$tokens['scale']}%; }\n";
        }
        if (isset($tokens['weight'])) {
            $css .= "$scope" . ($level === 'part' ? ':is(h2), ' . $scope : '') . " :is(h1, h2, h3, summary, [data-pw-headline]) { font-weight: {$tokens['weight']} !important; }\n";
        }
        $vars = '';
        if (isset($tokens['space'])) {
            $vars .= " --pw-studio-space: {$tokens['space']}px; --pw-dash-card-gap: {$tokens['space']}px; --pw-dash-grid-gap: {$tokens['space']}px;";
            foreach ($level === 'part' ? [] : $theme['space'] ?? [] as $variable => $pixels) {
                $vars .= " $variable: " . round($pixels * $tokens['space'] / 24) . 'px;';
            }
        }
        if (isset($tokens['radius'])) {
            foreach (['--pw-studio-radius', '--wh-radius', '--pw-dash-card-radius', '--pw-dash-action-radius', '--pw-dash-shortcut-radius'] as $variable) {
                $vars .= " $variable: {$tokens['radius']}px;";
            }
        }
        $css .= $vars === '' ? '' : "$scope {{$vars} }\n";
        $parts = $theme['parts'] ?? [];
        $cards = implode(', ', array_filter([$parts['card'] ?? '', '.pw-studio-card']));
        $buttons = implode(', ', array_filter([$parts['button'] ?? '', '.pw-studio-button']));
        if (isset($tokens['radius'])) {
            $css .= "$scope :is($cards, $buttons) { border-radius: {$tokens['radius']}px !important; }\n";
        }
        $card = isset($tokens['border']) ? ($tokens['border'] ? " border: {$tokens['border']}px solid hsl(var(--color-neutral)) !important;" : ' border-color: transparent !important;') : '';
        $card .= isset($tokens['shadow']) ? ' box-shadow: ' . ['none' => 'none', 'soft' => '0 10px 30px -18px rgb(0 0 0 / .45)', 'deep' => '0 26px 60px -22px rgb(0 0 0 / .7)'][$tokens['shadow']] . ' !important;' : '';

        return $css . ($card === '' ? '' : "$scope :is($cards) {{$card} }\n");
    }
}
