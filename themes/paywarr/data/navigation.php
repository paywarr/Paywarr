<?php

// The shop's and the member's links, as Paymenter and the extensions register them, sorted for a menu.
// In a view: @php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
require __DIR__ . '/texts.php';

return function (): array {
    // On a phone the top bar's links are listed above the dashboard's; a link
    // that is in both (Requests, My stats, Report a problem) is shown once.
    $chosen = require __DIR__ . '/chosen.php';
    $hidden = array_map('mb_strtolower', $chosen('menu_hide'));
    $shown = fn ($link) => ($link['condition'] ?? true) && !in_array(mb_strtolower(trim((string) ($link['name'] ?? ''))), $hidden, true);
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
    $billingUrls = array_map(fn ($name) => rtrim(route($name), '/'), ['account.credits', 'account.payment-methods']);
    $accountChildren = $accountItems->flatMap(fn ($nav) => array_filter($nav['children'], $shown));
    $billingChildren = $accountChildren->filter(fn ($link) => in_array(rtrim($link['url'] ?? '', '/'), $billingUrls, true));
    $supportItems = $memberLinks->filter(fn ($nav) => rtrim($nav['url'] ?? '', '/') === $ticketUrl || ($nav['route'] ?? '') === 'extensions.wizarr.report');
    $mainItems = $memberLinks->reject(fn ($nav) => $accountItems->containsStrict($nav) || $supportItems->containsStrict($nav));
    $replies = $supportItems->isNotEmpty() && app()->bound('paywarr.replies') ? (int) app('paywarr.replies') : 0;
    $supportItems = $supportItems->map(fn ($nav) => rtrim($nav['url'] ?? '', '/') === $ticketUrl ? ['count' => $replies] + $nav : $nav);
    $danish = app()->getLocale() === 'da';
    $staffPanel = auth()->check() && auth()->user()->role_id !== null;
    $sections = [
        ['key' => 'main', 'name' => $danish ? 'Medlemscenter' : 'Member center', 'links' => $mainItems->merge($billingChildren)],
        ['key' => 'support', 'name' => 'Support', 'links' => $supportItems],
        ['key' => 'account', 'name' => $danish ? 'Konto' : 'Account', 'links' => $accountItems],
        ['key' => 'staff', 'name' => 'Administration', 'links' => $staffLinks, 'staffPanel' => $staffPanel],
    ];
    $accountLinks = [];
    $profileSeen = [];
    if (auth()->check()) {
        $staffUrl = rtrim(route('filament.admin.pages.dashboard'), '/');
        $excluded = [rtrim(route('dashboard'), '/'), $ticketUrl, ...$billingUrls];
        $dropdown = collect($mark(\App\Classes\Navigation::getAccountDropdownLinks()))->filter($shown);
        $sectionsForProfile = [
            $accountChildren,
            $dropdown->reject(fn ($link) => rtrim($link['url'] ?? '', '/') === $staffUrl),
            $staffPanel ? $dropdown->filter(fn ($link) => rtrim($link['url'] ?? '', '/') === $staffUrl) : [],
            $staffLinks,
        ];
        foreach ($sectionsForProfile as $links) {
            foreach ($links as $link) {
                foreach ($link['children'] ?? [$link] as $entry) {
                    $url = rtrim($entry['url'] ?? '', '/');
                    if ($url !== '' && $shown($entry) && !in_array($url, $excluded, true) && !isset($profileSeen[$url])) {
                        $accountLinks[] = $entry;
                        $profileSeen[$url] = true;
                    }
                }
            }
        }
    }

    return compact('topLinks', 'topUrls', 'dashboardUrls', 'sections', 'accountLinks');
};
