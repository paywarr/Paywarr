<?php

// The member's menu as the few places a customer looks for things, whatever extensions registered the links
// (docs/theme-contract.md#places-in-the-menu). A place without a page is not there: a shop without media servers has no Watch.
// In a view: @php(extract((require base_path('themes/paywarr/data/places.php'))()))
// $places: key, name, icon, url, spa, active, count and what it says, links (its other pages). $dock: the keys for a phone's bar, at most four beside "More".
// $rest: links no place knows. A link may say where it belongs itself: 'paywarr_place' => 'watch'.
require __DIR__ . '/texts.php';

return function (bool $arranged = true): array {
    $o = 'paywarr-theme::overview.places.';
    $nav = (require __DIR__ . '/navigation.php')();
    $path = fn (?string $url): string => rtrim((string) $url, '/');
    // The first of a place's pages that the customer has is its address; the others are listed under it. Names of routes.
    $known = [
        'home' => ['ri-home-5-line', ['dashboard', 'extensions.wizarr.hub']],
        'watch' => ['ri-film-line', ['extensions.wizarr.watch', 'extensions.wizarr.requests', 'extensions.wizarr.coming', 'extensions.wizarr.catalog', 'extensions.wizarr.devices', 'extensions.wizarr.party', 'extensions.wizarr.challenge']],
        'stats' => ['ri-bar-chart-2-line', ['extensions.paywarr-stats']],
        'subscriptions' => ['ri-stack-line', ['services', 'extensions.wizarr.yearly', 'extensions.wizarr.pass', 'extensions.wizarr.invite']],
        'billing' => ['ri-bill-line', ['invoices', 'account.credits', 'account.payment-methods']],
        'support' => ['ri-chat-3-line', ['tickets', 'extensions.wizarr.report', 'extensions.wizarr.help', 'extensions.wizarr.status-page', 'extensions.wizarr.whats-new']],
        'shop' => ['ri-store-2-line', ['home']],
    ];
    $where = [];
    foreach ($known as $key => [, $routes]) {
        foreach ($routes as $at => $route) {
            if (Route::has($route)) {
                $where[$path(route($route))] = [$key, $at];
            }
        }
    }

    $found = $rest = $seen = [];
    $host = parse_url((string) url('/'), PHP_URL_HOST);
    $sort = function (iterable $links, ?string $parent = null) use (&$sort, &$found, &$rest, &$seen, $where, $path, $host): void {
        foreach ($links as $link) {
            if (!($link['condition'] ?? true)) {
                continue;
            }
            if (!empty($link['children'])) {
                // A category of the shop has no route of its own name; it stays where its menu is.
                $sort($link['children'], ($link['paywarr_place'] ?? null) ?? ($link['name'] === __('navigation.shop') ? 'shop' : $parent));

                continue;
            }
            $url = $path($link['url'] ?? '');
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            [$place, $at] = $where[$url] ?? [$link['paywarr_place'] ?? $parent, 50];
            // A link out of the shop that a media extension registered is the way in to a server.
            $place ??= parse_url($url, PHP_URL_HOST) !== $host && in_array($link['icon'] ?? '', ['ri-play-circle', 'ri-play-circle-line', 'ri-play-circle-fill'], true) ? 'watch' : null;
            $link = ['name' => trim((string) $link['name']), 'url' => $link['url'], 'spa' => $link['spa'] ?? true, 'active' => (bool) ($link['active'] ?? false), 'at' => $at, 'count' => $link['count'] ?? 0, 'count_says' => $link['count_says'] ?? null, 'status' => $link['status'] ?? null];
            $place !== null ? $found[$place][] = $link : $rest[] = $link;
        }
    };
    $sort($nav['topLinks']);
    foreach ($nav['sections'] as $section) {
        if (in_array($section['key'], ['main', 'support'], true)) {
            $sort($section['links']);
        }
    }

    $places = [];
    $here = $path(url()->current());
    foreach ($known as $key => [$icon]) {
        $links = $found[$key] ?? [];
        usort($links, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        // Only a page the place is about can be its address: a way in to a server alone does not make a place.
        if (!$links || $links[0]['at'] === 50) {
            array_push($rest, ...$links);

            continue;
        }
        $main = array_shift($links);
        $under = $key !== 'shop' && $key !== 'home' && str_starts_with($here, $path($main['url']) . '/');
        $places[$key] = ['key' => $key, 'name' => __($o . $key), 'icon' => $icon, 'url' => $main['url'], 'spa' => $main['spa'], 'count' => $main['count'], 'count_says' => $main['count_says'], 'status' => $main['status'], 'links' => $links,
            'active' => $main['active'] || $under || $here === $path($main['url']) || array_filter($links, fn (array $link): bool => $link['active'] || $here === $path($link['url'])) !== []];
    }
    if (isset($places['shop']) && request()->routeIs('category.show', 'products.*', 'cart')) {
        $places['shop']['active'] = true;
    }
    if (isset($places['support'])) {
        $places['support']['count'] = (int) collect($nav['sections'])->firstWhere('key', 'support')['links']->sum('count');
        $places['support']['status'] = collect([$places['support'], ...$places['support']['links']])->pluck('status')->filter()->first();
    }
    if (isset($places['billing']) && auth()->check()) {
        $places['billing']['count'] = auth()->user()->invoices()->where('status', 'pending')->count();
        $places['billing']['count_says'] = __($o . 'to_pay', ['count' => $places['billing']['count']]);
    }
    $studio = (require __DIR__ . '/studio.php')();
    if (isset($places['watch'], $places['stats']) && !isset($studio['document']['navigation']['items'])) {
        $places['watch']['links'][] = $places['stats'];
        $places['watch']['active'] = $places['watch']['active'] || $places['stats']['active'];
        unset($places['stats']);
    }
    $dock = array_values(array_intersect(['home', isset($places['watch']) ? 'watch' : 'shop', 'subscriptions', 'support'], array_keys($places)));
    $staff = collect($nav['sections'])->firstWhere('key', 'staff');

    $all = ['places' => $places, 'dock' => $dock, 'rest' => $rest, 'staff' => $staff, 'accountLinks' => $nav['accountLinks']];
    return $arranged && isset($studio['document']['navigation']) && auth()->check() ? Paywarr\Studio\Menu::apply($studio['document']['navigation'], $all, $studio['audience']) : $all;
};
