<?php

// The shop's and the member's links, as Paymenter and the extensions register them, sorted for a menu.
// In a view: @php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
return function (): array {
    // Paymenter 1.5.9 does not register theme translations on its own.
    app('translator')->addNamespace('paywarr-theme', base_path('themes/paywarr/lang'));
    // On a phone the top bar's links are listed above the dashboard's; a link
    // that is in both (Requests, My stats, Report a problem) is shown once.
    $topLinks = \App\Classes\Navigation::getLinks();
    $topUrls = collect($topLinks)->pluck('url')->filter()->map(fn ($url) => rtrim($url, '/'))->all();
    $allLinks = collect(\App\Classes\Navigation::getDashboardLinks());
    $dashboardUrls = $allLinks->filter(fn ($link) => empty($link['children']) && !empty($link['url']))->pluck('url')->map(fn ($url) => rtrim($url, '/'))->all();
    $dashboardLinks = $allLinks->filter(fn ($nav) => $nav['condition'] ?? true);
    $staffLinks = $dashboardLinks->filter(fn ($nav) => ($nav['paywarr_section'] ?? '') === 'admin');
    $memberLinks = $dashboardLinks->reject(fn ($nav) => ($nav['paywarr_section'] ?? '') === 'admin');
    $accountUrl = rtrim(route('account'), '/');
    $ticketUrl = rtrim(route('tickets'), '/');
    $accountItems = $memberLinks->filter(fn ($nav) => collect($nav['children'] ?? [])->contains(fn ($child) => rtrim($child['url'] ?? '', '/') === $accountUrl));
    $supportItems = $memberLinks->filter(fn ($nav) => rtrim($nav['url'] ?? '', '/') === $ticketUrl || ($nav['route'] ?? '') === 'extensions.wizarr.report');
    $mainItems = $memberLinks->reject(fn ($nav) => $accountItems->containsStrict($nav) || $supportItems->containsStrict($nav));
    $danish = app()->getLocale() === 'da';
    $staffPanel = auth()->check() && auth()->user()->role_id !== null;
    $sections = [
        ['key' => 'main', 'name' => $danish ? 'Medlemscenter' : 'Member center', 'links' => $mainItems],
        ['key' => 'support', 'name' => 'Support', 'links' => $supportItems],
        ['key' => 'account', 'name' => $danish ? 'Konto' : 'Account', 'links' => $accountItems],
        ['key' => 'staff', 'name' => 'Administration', 'links' => $staffLinks, 'staffPanel' => $staffPanel],
    ];
    // Account actions stay in the avatar menu; navigation belongs in the member center.
    $accountLinks = auth()->check() ? array_filter(\App\Classes\Navigation::getAccountDropdownLinks(),
        fn ($link) => !in_array(rtrim($link['url'] ?? '', '/'), array_map(fn ($url) => rtrim($url, '/'), [
            route('dashboard'), route('tickets'), route('filament.admin.pages.dashboard'),
        ]), true)) : [];

    return compact('topLinks', 'topUrls', 'dashboardUrls', 'sections', 'accountLinks');
};
