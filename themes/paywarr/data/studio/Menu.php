<?php

namespace Paywarr\Studio;

use InvalidArgumentException;

/** The customer's menu: which places it has, in which order and under which names, and how it is drawn on each kind of screen. */
final class Menu
{
    public const LIMIT = 24;

    /** "theme": as the design draws it. "own": how many are shown before "More". */
    public const PRESETS = [
        'theme' => ['name' => 'As the theme', 'help' => 'The design\'s own menu', 'screens' => ['desktop', 'tablet', 'mobile'], 'own' => 99],
        'sidebar' => ['name' => 'Sidebar', 'help' => 'Room for many links', 'screens' => ['desktop', 'tablet'], 'own' => 99],
        'collapsible' => ['name' => 'Folding sidebar', 'help' => 'Icons until you point at it', 'screens' => ['desktop', 'tablet'], 'own' => 99],
        'top' => ['name' => 'Top bar', 'help' => 'Up to five links, then More', 'screens' => ['desktop', 'tablet', 'mobile'], 'own' => 5],
        'dock' => ['name' => 'Floating dock', 'help' => 'Four links, the rest under More', 'screens' => ['desktop', 'tablet', 'mobile'], 'own' => 4],
        'bottom' => ['name' => 'Bottom bar', 'help' => 'Within reach of the thumb', 'screens' => ['tablet', 'mobile'], 'own' => 4],
        'hybrid' => ['name' => 'Top and bottom', 'help' => 'Account at the top, places at the bottom', 'screens' => ['tablet', 'mobile'], 'own' => 4],
    ];

    /** What a menu starts as, in the order the designs have it. */
    public static function start(): array
    {
        return array_map(fn (string $place): array => ['id' => "m-$place", 'place' => $place], ['home', 'watch', 'stats', 'subscriptions', 'billing', 'support', 'shop', 'account']);
    }

    public static function validate(mixed $menu): void
    {
        if (!is_array($menu) || array_diff(array_keys($menu), ['preset', 'items'])) {
            throw new InvalidArgumentException('Unexpected settings');
        }
        if (!is_array($menu['preset'] ?? [])) {
            throw new InvalidArgumentException('Unexpected settings');
        }
        foreach ($menu['preset'] ?? [] as $screen => $preset) {
            if (!isset(Look::SCREENS[$screen]) || !is_string($preset) || !in_array($screen, self::PRESETS[$preset]['screens'] ?? [], true)) {
                throw new InvalidArgumentException('This kind of menu does not fit that screen');
            }
        }
        if (!array_key_exists('items', $menu)) {
            return;
        }
        $ids = $places = [];
        $count = 0;
        self::items($menu['items'], true, $ids, $places, $count);
        foreach (Links::PLACES as $key => $place) {
            if (isset($place['required']) && !in_array($key, $places, true)) {
                throw new InvalidArgumentException($place['name'] . ' cannot be removed from the menu. ' . $place['required']);
            }
        }
    }

    private static function items(mixed $items, bool $top, array &$ids, array &$places, int &$count): void
    {
        if (!is_array($items) || !array_is_list($items)) {
            throw new InvalidArgumentException('Invalid menu');
        }
        foreach ($items as $item) {
            if (!is_array($item) || array_diff(array_keys($item), ['id', 'place', 'link', 'label', 'icon', 'children', 'when'])) {
                throw new InvalidArgumentException('Unexpected settings');
            }
            if (++$count > self::LIMIT) {
                throw new InvalidArgumentException('A menu has room for ' . self::LIMIT . ' links');
            }
            $id = $item['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $id) || isset($ids[$id])) {
                throw new InvalidArgumentException('Invalid menu');
            }
            $ids[$id] = true;
            $group = array_key_exists('children', $item);
            if (count(array_intersect(['place', 'link', 'children'], array_keys($item))) !== 1 || ($group && !$top)) {
                throw new InvalidArgumentException($group ? 'A group cannot lie in another group' : 'Invalid menu');
            }
            $label = $item['label'] ?? '';
            if (!is_string($label) || mb_strlen($label) > 40 || preg_match('/[[:cntrl:]]/u', $label) || (!isset($item['place']) && trim($label) === '')) {
                throw new InvalidArgumentException('Give every link a name of 1 to 40 characters');
            }
            if (isset($item['icon']) && (!is_string($item['icon']) || !isset(Links::ICONS[$item['icon']]))) {
                throw new InvalidArgumentException('Unknown icon');
            }
            if (isset($item['place'])) {
                if (!is_string($item['place']) || (!isset(Links::places()[$item['place']]) && !preg_match('/^[a-z][a-z0-9]*[.-][a-z0-9_-]+$/D', $item['place'])) || in_array($item['place'], $places, true)) {
                    throw new InvalidArgumentException('A place can be in the menu once');
                }
                $places[] = $item['place'];
            }
            if (isset($item['link'])) {
                Links::check($item['link']);
            }
            if (array_key_exists('when', $item)) {
                Layout::condition($item['when'], ['stages', 'devices']);
                if (isset(Links::PLACES[$item['place'] ?? '']['required'])) {
                    throw new InvalidArgumentException(Links::PLACES[$item['place']]['name'] . ' is always shown. ' . Links::PLACES[$item['place']]['required']);
                }
                foreach ($item['children'] ?? [] as $child) {
                    if (is_array($child) && isset(Links::PLACES[$child['place'] ?? '']['required'])) {
                        throw new InvalidArgumentException(Links::PLACES[$child['place']]['name'] . ' is always shown. ' . Links::PLACES[$child['place']]['required']);
                    }
                }
            }
            if ($group) {
                self::items($item['children'], false, $ids, $places, $count);
            }
        }
    }

    /**
     * The design's places (themes/paywarr/data/places.php) in the owner's order: "places" flat, for the design's own menu, and "tree" with its groups.
     * A place the menu does not name goes under "More": nothing the shop has gained since is ever lost.
     */
    public static function apply(array $menu, array $nav, Audience $audience): array
    {
        $native = $nav['places'];
        $nav['tree'] = $native;
        if (!isset($menu['items'])) {
            return $nav;
        }
        $native['account'] ??= ['key' => 'account', 'name' => __('Account'), 'icon' => Links::ICONS['user'], 'url' => Links::url('account'), 'spa' => true, 'count' => 0, 'count_says' => null, 'links' => [],
            'active' => request()->routeIs('account', 'account.security', 'account.notifications')];
        $used = $flat = $tree = [];
        $here = rtrim((string) url()->current(), '/');
        $make = function (array $item, ?array $screens = null) use (&$make, &$used, &$flat, $native, $audience, $here): ?array {
            if (isset($item['place'])) {
                $used[$item['place']] = true;
            }
            if (isset($item['when']) && !$audience->meets($item['when'])) {
                foreach ($item['children'] ?? [] as $child) {
                    $used[$child['place'] ?? ''] = true;
                }

                return null;
            }
            $screens = isset($item['when']['devices']) ? array_values(array_intersect($item['when']['devices'], $screens ?? array_keys(Look::SCREENS))) : $screens;
            $show = ['screens' => $screens === null || count($screens) === count(Look::SCREENS) ? null : $screens];
            if (isset($item['children'])) {
                $links = array_values(array_filter(array_map(fn (array $child) => $make($child, $screens), $item['children'])));

                return $links ? $show + ['key' => $item['id'], 'name' => $item['label'], 'icon' => Links::ICONS[$item['icon'] ?? 'link'], 'links' => $links, 'group' => true,
                    'active' => in_array(true, array_column($links, 'active'), true), 'count' => array_sum(array_column($links, 'count')), 'count_says' => null] : null;
            }
            $made = isset($item['place']) ? $native[$item['place']] ?? null : null;
            if ($made === null) {
                $place = isset($item['place']) ? Links::places()[$item['place']] ?? null : null;
                // A place the shop's own menu left out is one this customer has no page for.
                if (isset($item['place']) && ($place === null || isset($place['needs']) || in_array($item['place'], ['home', 'subscriptions', 'billing', 'support', 'shop'], true))) {
                    return null;
                }
                $url = Links::url($item['place'] ?? $item['link']);
                if ($url === null) {
                    return null;
                }
                $made = ['key' => $item['place'] ?? $item['id'], 'name' => $place ? __($place['name']) : $item['label'], 'icon' => Links::ICONS[$item['icon'] ?? $place['icon'] ?? 'link'], 'url' => $url,
                    'spa' => !Links::outside($item['link'] ?? '/'), 'active' => rtrim((string) url($url), '/') === $here, 'count' => 0, 'count_says' => null, 'links' => []];
            }
            $made['name'] = trim($item['label'] ?? '') ?: $made['name'];
            $made['icon'] = isset($item['icon']) ? Links::ICONS[$item['icon']] : $made['icon'];

            return $flat[$made['key']] = $show + $made;
        };
        foreach ($menu['items'] as $item) {
            if ($made = $make($item)) {
                $tree[$made['key']] = $made;
            }
        }
        foreach ($native as $key => $place) {
            if (!isset($used[$key])) {
                array_unshift($nav['rest'], $place);
            }
        }

        return ['places' => $flat, 'tree' => $tree, 'dock' => array_slice(array_keys($flat), 0, 4)] + $nav;
    }

    /** What a menu looks like in the editor: the places this shop has, whatever its real customers have now. */
    public static function sample(array $menu, Audience $audience): array
    {
        $places = [];
        foreach (['home', 'watch', 'stats', 'subscriptions', 'billing', 'support', 'shop'] as $key) {
            if (isset(Links::PLACES[$key]['needs']) && !Capabilities::has(Links::PLACES[$key]['needs'])) {
                continue;
            }
            $places[$key] = ['key' => $key, 'name' => __(Links::PLACES[$key]['name']), 'icon' => Links::ICONS[Links::PLACES[$key]['icon']], 'url' => '#', 'spa' => false, 'active' => $key === 'home',
                'count' => $key === 'billing' && $audience->stage() === 'unpaid' ? 1 : 0, 'count_says' => null, 'links' => []];
        }

        return self::apply($menu, ['places' => $places, 'dock' => [], 'rest' => [], 'staff' => null, 'accountLinks' => []], $audience);
    }

    /** The screens on which a kind of menu is chosen, the design's own left out. @return array<string, array<int, string>> preset => screens */
    public static function chosen(array $document): array
    {
        $chosen = [];
        foreach ($document['navigation']['preset'] ?? [] as $screen => $preset) {
            if ($preset !== 'theme') {
                $chosen[$preset][] = $screen;
            }
        }

        return $chosen;
    }

    /** The menus Studio draws itself. "top" stands in the design's own bar, the others beside the page. $icon: fn (string $name): string (SVG). */
    public static function html(array $document, array $nav, bool $bar, callable $icon): string
    {
        $html = '';
        foreach ($document['navigation']['preset'] ?? [] as $screen => $preset) {
            if ($preset === 'theme' || ($preset === 'top') !== $bar) {
                continue;
            }
            $here = fn (array $item): bool => empty($item['screens']) || in_array($screen, $item['screens'], true);
            $items = array_filter($nav['tree'], $here);
            foreach ($items as &$group) {
                $group['links'] = array_filter($group['links'], $here);
            }
            unset($group);
            if ($preset === 'hybrid') {
                // The account is at the top there, in the design's own bar.
                unset($items['account']);
            }
            // The design's own logo and tools share the bar with these.
            $own = $preset === 'top' ? ['desktop' => 5, 'tablet' => 3, 'mobile' => 0][$screen] : self::PRESETS[$preset]['own'];
            $more = array_merge(array_slice($items, $own, null, true), $nav['rest']);
            if ($nav['staff']['staffPanel'] ?? false) {
                $more[] = ['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false];
            }
            $html .= '<nav class="pw-menu is-' . $preset . '" data-pw-places data-screens="' . $screen . '" aria-label="' . Draw::escape(__('Main pages')) . '"><ul>';
            foreach (array_slice($items, 0, $own, true) as $item) {
                $html .= self::item($item, $icon, in_array($preset, ['sidebar', 'collapsible'], true));
            }
            if ($more) {
                $html .= '<li><details class="pw-menu-more" name="pw-menu-' . $screen . '"><summary>' . $icon('ri-more-2-line') . '<span>' . Draw::escape(__('More')) . '</span></summary><ul>';
                foreach ($more as $item) {
                    $html .= self::item($item, $icon, true);
                }
                $html .= '</ul></details></li>';
            }
            $html .= '</ul></nav>';
        }

        return $html;
    }

    private static function item(array $item, callable $icon, bool $open): string
    {
        $inside = ($item['icon'] ?? '') === '' ? '' : $icon($item['icon']);
        $inside .= '<span>' . Draw::escape($item['name']) . '</span>' . (($item['count'] ?? 0) ? '<b>' . (int) $item['count'] . '</b>' : '');
        $li = '<li>';
        if (empty($item['group'])) {
            return $li . '<a href="' . Draw::escape($item['url']) . '"' . (($item['spa'] ?? true) ? ' wire:navigate' : '') . (($item['active'] ?? false) ? ' aria-current="page"' : '')
                . ">$inside</a></li>";
        }
        $links = implode('', array_map(fn (array $link) => self::item($link, $icon, $open), $item['links']));

        return $li . '<details' . ($open && ($item['active'] ?? false) ? ' open' : '') . "><summary>$inside</summary><ul>$links</ul></details></li>";
    }

    /** Takes the design's own menu away on the screens that have another one. $theme: theme.php, whose "menu" says what that is and what it held in place. */
    public static function css(array $document, array $theme): string
    {
        $css = '';
        foreach (self::chosen($document) as $preset => $screens) {
            foreach ($screens as $screen) {
                $css .= '@media ' . Look::SCREENS[$screen] . " {\n" . (isset($theme['menu']['own']) ? "{$theme['menu']['own']} { display: none !important; }\n" : '') . ($theme['menu']['reset'] ?? '') . "\n"
                    . match ($preset) {
                        'sidebar' => 'body { padding-inline-start: 15.5rem !important; } body:not(#_) #paywarr-ask { left: 16.5rem !important; }',
                        'collapsible' => 'body { padding-inline-start: 4.75rem !important; } body:not(#_) #paywarr-ask { left: 5.75rem !important; }',
                        'dock', 'bottom', 'hybrid' => 'body { padding-bottom: calc(5.5rem + env(safe-area-inset-bottom)) !important; --pw-dock: 5.5rem; } body:not(#_) :is(#wizarr-banner, #paywarr-ask, .paywarr-seasons-toggle) { bottom: calc(6rem + env(safe-area-inset-bottom)) !important; }',
                        default => '',
                    } . "\n}\n";
            }
        }

        return $css;
    }
}
