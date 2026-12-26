<?php

// The shop's and the member's links, as Paymenter and the extensions register them, sorted for a menu.
// In a view: @php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
// With true, a design whose menu is "short" gets the less used member links in $more instead of in $sections.
require __DIR__ . '/texts.php';

return function (bool $bar = false): array {
    // On a phone the top bar's links are listed above the dashboard's; a link
    // that is in both (Requests, My stats, Report a problem) is shown once.
    $chosen = require __DIR__ . '/chosen.php';
    $hidden = array_map('mb_strtolower', $chosen('menu_hide'));
    $shown = fn ($link) => !in_array(mb_strtolower(trim((string) ($link['name'] ?? ''))), $hidden, true);
    // Paymenter compares whole addresses. Behind a proxy it does not know, the page is http and its links are https.
    $here = url()->current();
    $mark = function (array $links) use (&$mark, $here): array {
        foreach ($links as &$link) {
            if (!empty($link['children'])) {
                $link['children'] = $mark($link['children']);
            }
            if (rtrim((string) ($link['url'] ?? ''), '/') === $here || in_array(true, array_column($link['children'] ?? [], 'active'), true)) {
                $link['active'] = true;
                if (isset($link['icon'])) {
                    $link['icon'] = preg_replace('/-line$/', '-fill', $link['icon']);
                }
            }
        }

        return $links;
    };
    $topLinks = $mark(\App\Classes\Navigation::getLinks());
    if ($hidden) {
        $topLinks = collect($topLinks)->filter($shown)->map(fn ($link) => empty($link['children']) ? $link : ['children' => array_values(array_filter($link['children'], $shown))] + $link)
            ->reject(fn ($link) => empty($link['children']) && empty($link['url']))->values()->all();
    }
    $topUrls = collect($topLinks)->pluck('url')->filter()->map(fn ($url) => rtrim($url, '/'))->all();
    $allLinks = collect($mark(\App\Classes\Navigation::getDashboardLinks()));
    $dashboardUrls = $allLinks->filter(fn ($link) => empty($link['children']) && !empty($link['url']))->pluck('url')->map(fn ($url) => rtrim($url, '/'))->all();
    $dashboardLinks = $allLinks->filter(fn ($nav) => ($nav['condition'] ?? true) && $shown($nav));
    $staffLinks = $dashboardLinks->filter(fn ($nav) => ($nav['paywarr_section'] ?? '') === 'admin');
    $memberLinks = $dashboardLinks->reject(fn ($nav) => ($nav['paywarr_section'] ?? '') === 'admin');
    $accountUrl = rtrim(route('account'), '/');
    $ticketUrl = rtrim(route('tickets'), '/');
    $accountItems = $memberLinks->filter(fn ($nav) => collect($nav['children'] ?? [])->contains(fn ($child) => rtrim($child['url'] ?? '', '/') === $accountUrl));
    $supportItems = $memberLinks->filter(fn ($nav) => rtrim($nav['url'] ?? '', '/') === $ticketUrl || ($nav['route'] ?? '') === 'extensions.wizarr.report');
    $mainItems = $memberLinks->reject(fn ($nav) => $accountItems->containsStrict($nav) || $supportItems->containsStrict($nav));
    $replies = $supportItems->isNotEmpty() && app()->bound('paywarr.replies') ? (int) app('paywarr.replies') : 0;
    $supportItems = $supportItems->map(fn ($nav) => rtrim($nav['url'] ?? '', '/') === $ticketUrl ? ['count' => $replies] + $nav : $nav);
    $danish = app()->getLocale() === 'da';
    $staffPanel = auth()->check() && auth()->user()->role_id !== null;
    $sections = [
        ['key' => 'main', 'name' => $danish ? 'Medlemscenter' : 'Member center', 'links' => $mainItems],
        ['key' => 'support', 'name' => 'Support', 'links' => $supportItems],
        ['key' => 'account', 'name' => $danish ? 'Konto' : 'Account', 'links' => $accountItems],
        ['key' => 'staff', 'name' => 'Administration', 'links' => $staffLinks, 'staffPanel' => $staffPanel],
    ];
    $more = [];
    if ($bar && auth()->check() && theme('menu', 'short') === 'short') {
        $front = array_map('mb_strtolower', $chosen('menu_front'));
        $usual = array_map(fn ($name) => rtrim(route($name), '/'), ['dashboard', 'services', 'invoices', 'tickets']);
        $address = fn ($link) => $link['url'] ?? $link['children'][0]['url'] ?? '';
        $stays = fn ($link) => $front ? in_array(mb_strtolower(trim((string) $link['name'])), $front, true) : in_array(rtrim($address($link), '/'), $usual, true);
        foreach ($sections as $at => $section) {
            [$sections[$at]['links'], $rest] = collect($section['links'])->partition($stays);
            foreach ($rest as $link) {
                if ($address($link) !== '' && rtrim($address($link), '/') !== $usual[0]) {
                    $more[] = ['name' => $link['name'], 'url' => $address($link), 'spa' => $link['spa'] ?? true, 'active' => $link['active'] ?? false, 'count' => $link['count'] ?? 0, 'count_says' => $link['count_says'] ?? null];
                }
            }
        }
    }
    // Account actions stay in the avatar menu; navigation belongs in the member center.
    $accountLinks = auth()->check() ? array_filter(\App\Classes\Navigation::getAccountDropdownLinks(),
        fn ($link) => !in_array(rtrim($link['url'] ?? '', '/'), array_map(fn ($url) => rtrim($url, '/'), [
            route('dashboard'), route('tickets'), route('filament.admin.pages.dashboard'),
        ]), true)) : [];

    return compact('topLinks', 'topUrls', 'dashboardUrls', 'sections', 'more', 'accountLinks');
};
