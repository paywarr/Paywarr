<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Throwable;

/**
 * Where everything is: ten areas, their menu items and every admin page in them. A page not named here (another
 * extension's, or a new one) is still shown, under Settings, Extensions. Access is always the page's own.
 */
final class Map
{
    private const R = 'App\\Admin\\Resources\\';
    private const C = 'App\\Admin\\Pages\\';
    private const W = 'Paymenter\\Extensions\\Servers\\Paywarr\\Admin\\Pages\\Paywarr';
    private const T = 'Paymenter\\Extensions\\Others\\PaywarrStats\\Admin\\Pages\\Stats';
    private const E = 'Paymenter\\Extensions\\Others\\PaywarrSeasons\\Admin\\Pages\\Seasons';
    private const N = __NAMESPACE__ . '\\Admin\\Pages\\';

    /** area => [label, icon, [menu item => [class => [the page's name, or null for its own, words to find it by]]]]. An item with several pages shows them as tabs. */
    public const GOALS = [
        'today' => ['Overview', 'ri-dashboard-3-line', [
            'Dashboard' => [self::N . 'Today' => [null, 'today home overview start']],
            'Needs action' => [self::N . 'Waiting' => [null, 'waits for you queue inbox tasks todo problems']],
        ]],
        'customers' => ['Customers', 'ri-user-3-line', [
            'Customers' => [
                self::N . 'Customers' => [null, 'people users clients'],
                self::R . 'UserResource' => ['All accounts', 'users staff credits impersonate'],
                self::W . 'AtRisk' => ['At risk', 'churn'],
            ],
            'Subscriptions' => [self::R . 'ServiceResource' => ['Subscriptions', 'services renewals'], self::R . 'ServiceCancellationResource' => ['Cancellations', 'churn leaving']],
            'Access' => [
                self::N . 'Access' => ['Access methods', 'ways in overview applications seats'],
                self::W . 'ShopAccess' => ['Applications and seats', 'shop access premium portal texts'],
                self::W . 'Invitations' => ['Invitations', 'links codes'],
                self::W . 'Waitlist' => ['Waiting list', 'queue'],
            ],
            'Free access' => [self::W . 'Free' => ['Free access', 'complimentary gift'], self::W . 'Paid' => ['Moved to paid', 'trial conversion']],
            'Support' => [self::R . 'TicketResource' => ['Tickets', 'helpdesk replies']],
        ]],
        'sales' => ['Sales', 'ri-store-2-line', [
            'Catalog' => [
                self::N . 'Catalog' => [null, 'products categories options sets shop order'],
                self::R . 'ProductResource' => ['Products', 'plans pricing'],
                self::R . 'CategoryResource' => ['Categories', 'groups'],
                self::R . 'ConfigOptionResource' => ['Options', 'custom config options extras variables'],
            ],
            'Discount codes' => [self::R . 'CouponResource' => ['Coupons', 'discount'], self::W . 'Codes' => ['Discount codes', 'coupon gift']],
            'Campaigns' => [self::W . 'Campaigns' => ['Campaigns', 'promotion']],
            'Referrals' => [self::W . 'Referrals' => ['Referrals', 'invite a friend']],
            'Price changes' => [self::W . 'Prices' => ['Price changes', 'increase']],
        ]],
        'money' => ['Money', 'ri-wallet-3-line', [
            'Overview' => [self::N . 'Money' => ['Overview', 'finance revenue cash outstanding']],
            'Invoices' => [self::R . 'InvoiceResource' => ['Invoices', 'bills']],
            'Payments' => [self::R . 'InvoiceTransactions\\InvoiceTransactionResource' => ['Payments', 'transactions refunds']],
            'Orders' => [self::R . 'OrderResource' => ['Orders', 'purchases']],
            'Credit notes' => [self::R . 'AdjustmentNoteResource' => ['Credit notes', 'adjustment']],
        ]],
        'media' => ['Media', 'ri-film-line', [
            'Servers' => [
                self::W . 'Status' => ['Server status', 'online connections answers'],
                self::R . 'ServerResource' => ['All servers', 'service media jellyfin plex emby silo panel'],
                self::W . 'Capacity' => ['Capacity', 'seats limits'],
                self::W . 'Libraries' => ['Libraries', 'products'],
            ],
            'Accounts' => [
                self::W . 'Customers' => ['Account setup', 'provisioning media wizarr invitation status plex'],
                self::W . 'Users' => ['Server users', 'media accounts'],
                self::W . 'Plex' => ['Plex shares', 'audit'],
            ],
            'Streams and sharing' => [self::W . 'Sharing' => ['Streams and sharing', 'limits']],
            'Media operations' => [self::W . 'MediaOperations' => ['Media operations', 'requests downloads sonarr radarr prowlarr uptime kuma subtitles indexers']],
            'Most wanted' => [self::W . 'Wishes' => ['Most wanted', 'requests']],
        ]],
        'communication' => ['Communication', 'ri-megaphone-line', [
            'Messages' => [
                self::W . 'Messages' => ['Write to customers', 'message broadcast'],
                self::W . 'MailSent' => ['Sent', 'history'],
                self::W . 'MailRecipients' => ['Recipients', 'newsletter'],
            ],
            'Email templates' => [
                self::W . 'Mails' => ['Automatic mail', 'reminders welcome'],
                self::R . 'NotificationTemplateResource' => ['Notification texts', 'templates notification email'],
                self::W . 'MailDesign' => ['Mail design', ''],
            ],
            "What's new" => [self::W . 'WhatsNew' => ["What's new", 'news']],
            'Status page' => [self::W . 'Notices' => ['Status page', 'incident maintenance']],
            'Help page' => [self::W . 'Help' => ['Help page', 'guides faq']],
        ]],
        'experience' => ['Experience', 'ri-sparkling-2-line', [
            'Theme Studio' => [
                'Paymenter\\Extensions\\Others\\PaywarrThemeStudio\\Admin\\Pages\\ThemeStudio' => ['Theme Studio', 'design appearance theme colors eclipse meridian nova ember jade crimson'],
            ],
            'Seasons' => [self::E . 'Effects' => ['Seasons', 'effects snow seasonal halloween easter schedule']],
            'Christmas calendar' => [self::E . 'Calendar' => ['Christmas calendar', 'advent'], self::E . 'Rewards' => ['Christmas rewards', ''], self::E . 'Winners' => ['Christmas winners', '']],
            'Movie nights' => [self::W . 'Parties' => ['Movie nights', 'events']],
            'Challenges' => [self::W . 'Challenges' => ['Challenges', '']],
            'Cards and votes' => [self::E . 'EventCards' => ['Event cards', ''], self::E . 'Votes' => ['Votes', 'poll']],
        ]],
        'insights' => ['Insights', 'ri-line-chart-line', [
            'The shop' => [self::W . 'Insights' => ['Insights', 'income revenue retention statistics figures trends']],
            'Explore' => [self::W . 'Explore' => ['Explore', 'compare figures timeline day trends analytics']],
            'Monthly reports' => [self::W . 'Reports' => ['Monthly reports', 'revenue']],
            'Viewing' => [
                self::T . 'Customers' => ['Viewing per customer', 'playback stats'],
                self::T . 'Servers' => ['Viewing per server', 'playback stats'],
                self::T . 'Trends' => ['Rankings and trends', 'popular'],
            ],
            'Satisfaction' => [self::W . 'Satisfaction' => ['Satisfaction', 'nps feedback']],
        ]],
        'settings' => ['Settings', 'ri-equalizer-line', [
            'All settings' => [
                self::N . 'Setup' => ['All settings', 'shop settings membership configuration general paywarr reminders loyalty discord smtp'],
                self::N . 'Start' => ['Getting started', 'first start set up new shop guide wizard'],
                self::R . 'GatewayResource' => ['Payment methods', 'gateways stripe paypal bitcoin monero'],
                self::R . 'CurrencyResource' => ['Currencies', ''],
                self::R . 'TaxRateResource' => ['Taxes', 'vat'],
            ],
            'Integrations' => [self::N . 'Integrations' => ['Integration Center', 'connect btcpay monero discord silo plugins sonarr radarr lidarr prowlarr bazarr uptime kuma seerr tracearr tautulli']],
            'Team' => [self::N . 'Staff' => ['Staff', 'team people two-step sign-in security'], self::R . 'RoleResource' => ['Team roles', 'permissions staff']],
            'API and sign-in' => [self::R . 'ApiResource' => ['API keys', 'token'], self::R . 'OauthClientResource' => ['Sign-in clients', 'oauth']],
            'Customer fields' => [self::R . 'CustomPropertyResource' => ['Customer fields', 'custom properties']],
            'Extensions' => [self::R . 'ExtensionResource' => ['Extension records', 'modules install advanced']],
        ]],
        'system' => ['System', 'ri-pulse-line', [
            'Health' => [self::W . 'Checks' => ['Checks', 'problems setup'], self::C . 'CronStats' => ['Scheduled jobs', 'cron'], self::R . 'FailedJobResource' => ['Failed jobs', 'queue']],
            'Logs' => [
                self::R . 'Audits\\AuditResource' => ['Audit log', 'history changes'],
                self::R . 'EmailLogResource' => ['Mail log', 'emails'],
                self::R . 'ErrorLogResource' => ['Error log', 'debug'],
                self::R . 'HttpLogResource' => ['HTTP log', 'debug'],
            ],
            'Updates' => [self::W . 'Updates' => ['Updates', 'paywarr paymenter channel compatibility version']],
            'Backup' => [self::W . 'Backup' => ['Backup', 'restore export']],
            'About' => [self::N . 'About' => ['About', 'version licence credits']],
        ]],
    ];

    /** These stand apart, at the end of the menu. */
    public const LOW = ['settings', 'system'];

    /** Not in the navigation, and where its function is instead. */
    public const ELSEWHERE = [
        self::C . 'Dashboard' => 'Dashboard; the old one is in the classic admin',
        self::C . 'Settings' => 'All settings (saved the same way)',
        self::W . 'Settings' => 'All settings (saved the same way); the connections are in the Integration Center',
        self::C . 'Updates' => 'Updates; native platform management is available in the classic admin',
        self::C . 'Extension' => 'Not in the console: Paymenter\'s marketplace. The classic admin still has it',
        self::W . 'Overview' => 'The navigation itself',
        self::N . 'Customer' => 'Customers',
        self::N . 'Connection' => 'Integration Center',
        self::N . 'Walkthrough' => 'Getting started',
        self::N . 'Compose' => 'Opens from each list and record',
        'App\\Admin\\Clusters\\Extensions' => 'Groups pages only',
        'App\\Admin\\Clusters\\InvoiceCluster' => 'Groups pages only',
        'App\\Admin\\Clusters\\Services' => 'Groups pages only',
    ];

    /** @return array<string, array{label: string, icon: string, items: array<string, array{label: string, url: string, badge: ?string, tone: string, pages: list<array>}>}> what this person may open */
    public static function goals(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has('paywarr.console.map')) {
            return $attributes->get('paywarr.console.map');
        }
        $all = self::GOALS;
        foreach (self::unplaced() as $class) {
            $all['settings'][2]['Extensions'][$class] = [null, 'extension module'];
        }
        $goals = [];
        foreach ($all as $id => [$label, $icon, $items]) {
            foreach ($items as $item => $pages) {
                $open = [];
                foreach ($pages as $class => [$name, $words]) {
                    if ($place = self::place($class, $name, $words)) {
                        $open[] = $place;
                    }
                }
                if ($open) {
                    $goals[$id] ??= ['label' => __($label), 'icon' => $icon, 'items' => []];
                    $goals[$id]['items'][$item] = ['label' => __($item), 'url' => $open[0]['url'], 'pages' => $open] + self::badge($open);
                }
            }
        }
        $attributes->set('paywarr.console.map', $goals);

        return $goals;
    }

    /** One number for a menu item: the pages' own, added up, in the color of the most urgent. @return array{badge: ?string, tone: string} */
    private static function badge(array $pages): array
    {
        $with = array_values(array_filter($pages, fn ($page) => $page['badge'] !== null));
        if (!$with) {
            return ['badge' => null, 'tone' => 'gray'];
        }
        $tones = array_column($with, 'tone');
        $tone = current(array_intersect(['danger', 'warning'], $tones)) ?: $tones[0];
        $numbers = array_column($with, 'badge');

        return ['badge' => count($with) > 1 && array_filter($numbers, 'ctype_digit') === $numbers ? (string) array_sum($numbers) : (string) $numbers[0], 'tone' => $tone];
    }

    /** The areas of the bar on a phone: the first four of these this person has. @return list<string> */
    public static function bar(): array
    {
        return array_slice(array_values(array_unique(array_intersect(['today', 'customers', 'money', 'media', ...array_keys(self::GOALS)], array_keys(self::goals())))), 0, 4);
    }

    /** Panel pages no goal names: nothing an extension adds may disappear. @return list<class-string> */
    public static function unplaced(): array
    {
        $known = array_keys(self::ELSEWHERE);
        foreach (self::GOALS as [, , $items]) {
            foreach ($items as $pages) {
                array_push($known, ...array_keys($pages));
            }
        }
        $panel = Filament::getPanel('admin');

        return array_values(array_diff([...$panel->getResources(), ...$panel->getPages()], $known));
    }

    /** An address opened from the Integration Center: the console stays at Integrations. */
    public static function fromCenter(string $url): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . 'from=integrations';
    }

    public static function isFromCenter(): bool
    {
        return request()->query('from') === 'integrations' && Admin\Pages\Integrations::canAccess();
    }

    /** What is open now: [area, menu item, page, whether it is that page itself and not something in it], or four times nothing. */
    public static function current(): array
    {
        if (self::isFromCenter() && ($center = self::goals()['settings']['items']['Integrations'] ?? null)) {
            return ['settings', 'Integrations', $center['pages'][0], false];
        }
        $request = \Filament\Support\original_request();
        $route = (string) $request->route()?->getName();
        // Creating and editing belong to the list they come from.
        if (($thing = $request->route('thing')) && is_string($thing) && isset(Guide::THINGS[$thing])) {
            $route = Guide::THINGS[$thing][0]::getResource()::getRouteBaseName(Filament::getPanel('admin')) . '.';
        }
        $best = [null, null, null, false];
        $length = 0;
        foreach (self::goals() as $id => $goal) {
            foreach ($goal['items'] as $item => ['pages' => $pages]) {
                foreach ($pages as $page) {
                    if (($route === $page['route'] || str_starts_with($route, $page['route'] . '.')) && strlen($page['route']) > $length) {
                        [$best, $length] = [[$id, $item, $page, in_array($route, [$page['route'], $page['route'] . '.index'], true)], strlen($page['route'])];
                    }
                }
            }
        }

        return $best;
    }

    /** A page is called what the menu calls it. One that names what it shows ("Report for December") keeps that. */
    public static function heading(object $page, mixed $heading): mixed
    {
        if (!is_string($heading)) {
            return $heading;
        }
        if (method_exists($page, 'getRecord') && is_string($subject = $page->getRecord()?->getAttribute('subject'))) {
            return $subject; // A ticket.
        }
        $resource = method_exists($page, 'getResource') ? $page::getResource() : null;
        $own = $resource ? $resource::getTitleCasePluralModelLabel() : $page::getNavigationLabel();
        foreach (self::GOALS as [, , $items]) {
            foreach ($items as $pages) {
                $name = $pages[$resource ?? $page::class][0] ?? null;
                if ($name !== null && strcasecmp($own, $heading) === 0) {
                    return __($name);
                }
            }
        }

        return __($heading);
    }

    /** What this person may make, for the New menu. @return list<array{label: string, icon: string, url: string}> */
    public static function creatable(): array
    {
        $makes = [];
        foreach (['users', 'products', 'services', 'invoices', 'coupons', 'tickets', 'orders', 'categories', 'servers', 'gateways'] as $thing) {
            [$page, , $label, $steps] = Guide::THINGS[$thing];
            if (Guide::component($thing, true) === null) {
                continue;
            }
            $resource = $page::getResource();
            if ($resource::canAccess() && $resource::canCreate()) {
                $makes[] = ['label' => __($label), 'icon' => $steps[array_key_first($steps)][0], 'url' => $resource::getUrl('create')];
            }
        }

        return $makes;
    }

    /** Whether a page is there and open to this person. An extension's pages only exist while it is on, a server's while there is one. */
    public static function reaches(string $page): bool
    {
        $panel = Filament::getPanel('admin');

        return class_exists($page) && in_array($page, [...$panel->getPages(), ...$panel->getResources()], true) && $page::canAccess();
    }

    private static function place(string $class, ?string $name, string $words): ?array
    {
        if (!class_exists($class)) {
            return null;
        }
        try {
            $resource = is_subclass_of($class, Resource::class);
            if (!$class::shouldRegisterNavigation() || !$class::canAccess()) {
                return null;
            }
            $badge = $class::getNavigationBadge();
            $icon = $class::getNavigationIcon();

            return ['label' => __($name ?? (string) $class::getNavigationLabel()), 'url' => $class::getUrl(), 'words' => $words . ' ' . $class::getNavigationLabel(),
                'icon' => is_string($icon) ? $icon : 'ri-file-list-line', 'badge' => $badge !== null && $badge !== '' && $badge !== '0' ? $badge : null,
                'tone' => is_string($color = $class::getNavigationBadgeColor()) ? $color : 'gray',
                'route' => $resource ? $class::getRouteBaseName(Filament::getPanel('admin')) : $class::getRouteName(Filament::getPanel('admin'))];
        } catch (Throwable $e) {
            // Its extension is off, or its badge failed: never break the whole admin for one link.
            if (!$e instanceof \Symfony\Component\Routing\Exception\RouteNotFoundException) {
                report($e);
            }

            return null;
        }
    }
}
