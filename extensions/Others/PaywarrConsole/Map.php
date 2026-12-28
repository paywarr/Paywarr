<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Throwable;

/**
 * Where everything is: goals, their sections and every admin page in them. A page not named here (another
 * extension's, or a new one) is still shown, under Integrations. Access is always the page's own.
 */
final class Map
{
    private const R = 'App\\Admin\\Resources\\';
    private const C = 'App\\Admin\\Pages\\';
    private const W = 'Paymenter\\Extensions\\Servers\\Paywarr\\Admin\\Pages\\Paywarr';
    private const T = 'Paymenter\\Extensions\\Others\\PaywarrStats\\Admin\\Pages\\Stats';
    private const E = 'Paymenter\\Extensions\\Others\\PaywarrSeasons\\Admin\\Pages\\Seasons';
    private const N = __NAMESPACE__ . '\\Admin\\Pages\\';

    /** goal => [label, icon, [section => [class => [label or null, words to find it by]]]] */
    public const GOALS = [
        'today' => ['Dashboard', 'ri-dashboard-3-line', ['' => [self::N . 'Today' => [null, 'today home overview start']]]],
        'customers' => ['Customers', 'ri-user-3-line', [
            '' => [self::N . 'Customers' => [null, 'people users clients'], self::R . 'ServiceResource' => ['Subscriptions', 'services renewals'],
                self::R . 'ServiceCancellationResource' => ['Cancellations', 'churn leaving']],
            'Retention' => [self::W . 'AtRisk' => ['At risk', 'churn'],
                self::W . 'Free' => ['Free access', 'complimentary gift'], self::W . 'Paid' => ['Moved to paid', 'trial conversion'], self::W . 'Prices' => ['Price changes', 'increase']],
            'Records' => [self::R . 'UserResource' => ['All accounts', 'users staff credits impersonate'], self::R . 'CustomPropertyResource' => ['Customer fields', 'custom properties']],
        ]],
        'catalog' => ['Catalog', 'ri-stack-line', [
            '' => [self::N . 'Catalog' => [null, 'products categories options sets shop order']],
            'Lists' => [self::R . 'ProductResource' => ['Products', 'plans pricing'], self::R . 'CategoryResource' => ['Categories', 'groups'],
                self::R . 'ConfigOptionResource' => ['Options', 'custom config options extras variables']],
            'Offers' => [self::R . 'CouponResource' => ['Coupons', 'discount'], self::W . 'Codes' => ['Discount codes', 'coupon gift'], self::W . 'Campaigns' => ['Campaigns', 'promotion'], self::W . 'Referrals' => ['Referrals', 'invite a friend']],
        ]],
        'money' => ['Money', 'ri-wallet-3-line', [
            '' => [self::N . 'Money' => ['Overview', 'finance revenue cash outstanding'], self::R . 'InvoiceResource' => ['Invoices', 'bills'], self::R . 'InvoiceTransactions\\InvoiceTransactionResource' => ['Payments', 'transactions refunds'],
                self::R . 'AdjustmentNoteResource' => ['Credit notes', 'adjustment'], self::R . 'OrderResource' => ['Orders', 'purchases']],
            'Setup' => [self::R . 'GatewayResource' => ['Payment methods', 'gateways stripe paypal bitcoin monero'], self::R . 'CurrencyResource' => ['Currencies', ''], self::R . 'TaxRateResource' => ['Taxes', 'vat']],
        ]],
        'access' => ['Access', 'ri-key-2-line', [
            '' => [self::N . 'Access' => ['Access methods', 'ways in overview applications seats'], self::W . 'ShopAccess' => ['Applications and seats', 'shop access premium portal texts'], self::W . 'Invitations' => ['Invitations', 'links codes'],
                self::W . 'Waitlist' => ['Waiting list', 'queue']],
            'Media accounts' => [self::W . 'Customers' => ['Account setup', 'provisioning media wizarr invitation status plex'], self::W . 'Users' => ['Server users', 'media accounts'], self::W . 'Sharing' => ['Streams and sharing', 'limits'], self::W . 'Plex' => ['Plex shares', 'audit']],
        ]],
        'communication' => ['Communication', 'ri-megaphone-line', [
            '' => [self::W . 'Messages' => ['Write to customers', 'message broadcast'], self::W . 'Mails' => ['Automatic mail', 'reminders'], self::W . 'MailSent' => ['Sent', 'history'],
                self::W . 'MailRecipients' => ['Recipients', 'newsletter'], self::W . 'WhatsNew' => ["What's new", 'news']],
            'Templates' => [self::R . 'NotificationTemplateResource' => ['Notification texts', 'templates notification email'], self::W . 'MailDesign' => ['Mail design', '']],
        ]],
        'experiences' => ['Experiences', 'ri-sparkling-2-line', [
            '' => [self::W . 'Parties' => ['Movie nights', 'events'], self::W . 'Challenges' => ['Challenges', '']],
            'Media Center' => [self::W . 'MediaOperations' => ['Media operations', 'requests downloads sonarr radarr prowlarr uptime kuma subtitles indexers']],
            'Through the year' => [self::E . 'Effects' => ['Seasons', 'effects snow seasonal halloween easter schedule'], self::E . 'EventCards' => ['Event cards', ''], self::E . 'Votes' => ['Votes', 'poll']],
            'Christmas' => [self::E . 'Calendar' => ['Christmas calendar', 'advent'], self::E . 'Rewards' => ['Christmas rewards', ''], self::E . 'Winners' => ['Christmas winners', '']],
        ]],
        'design' => ['Design', 'ri-palette-line', [
            '' => ['Paymenter\\Extensions\\Others\\PaywarrThemeStudio\\Admin\\Pages\\ThemeStudio' => ['Theme Studio', 'design appearance theme colors eclipse meridian nova ember jade crimson']],
        ]],
        'insights' => ['Insights', 'ri-line-chart-line', [
            '' => [self::W . 'Insights' => ['Insights', 'income revenue retention statistics figures trends'], self::W . 'Reports' => ['Monthly reports', 'revenue'], self::W . 'Satisfaction' => ['Satisfaction', 'nps feedback'], self::W . 'Wishes' => ['Most wanted', 'requests']],
            'Viewing' => [self::T . 'Customers' => ['Viewing per customer', 'playback stats'], self::T . 'Servers' => ['Viewing per server', 'playback stats'], self::T . 'Trends' => ['Rankings and trends', 'popular']],
        ]],
        'support' => ['Support', 'ri-customer-service-2-line', [
            '' => [self::R . 'TicketResource' => ['Tickets', 'helpdesk replies'], self::W . 'Help' => ['Help page', 'guides faq'], self::W . 'Notices' => ['Status page', 'incident maintenance']],
        ]],
        'integrations' => ['Integrations', 'ri-plug-2-line', [
            '' => [self::N . 'Integrations' => ['Integration Center', 'connect btcpay monero discord silo plugins sonarr radarr lidarr prowlarr bazarr uptime kuma seerr tracearr tautulli']],
            'Media servers' => [self::R . 'ServerResource' => ['All servers', 'service media jellyfin plex emby silo panel'], self::W . 'Libraries' => ['Libraries', 'products'], self::W . 'Capacity' => ['Capacity', 'seats limits'],
                self::W . 'Status' => ['Server status', 'online connections answers']],
        ]],
        'system' => ['System', 'ri-equalizer-line', [
            '' => [self::N . 'Setup' => ['Shop settings', 'configuration general'], self::W . 'Settings' => ['Membership settings', 'paywarr reminders loyalty discord'], self::R . 'RoleResource' => ['Team roles', 'permissions staff'],
                self::R . 'ApiResource' => ['API keys', 'token'], self::R . 'OauthClientResource' => ['Sign-in clients', 'oauth']],
            'Health' => [self::W . 'Checks' => ['Checks', 'problems setup'], self::W . 'MediaOperations' => ['Media operations', 'downloads sonarr radarr lidarr prowlarr bazarr uptime kuma subtitles indexers'],
                self::C . 'CronStats' => ['Scheduled jobs', 'cron'], self::R . 'FailedJobResource' => ['Failed jobs', 'queue']],
            'Logs' => [self::R . 'Audits\\AuditResource' => ['Audit log', 'history changes'], self::R . 'EmailLogResource' => ['Mail log', 'emails'], self::R . 'ErrorLogResource' => ['Error log', 'debug'], self::R . 'HttpLogResource' => ['HTTP log', 'debug']],
            'Maintenance' => [self::R . 'ExtensionResource' => ['Extension records', 'modules install advanced'], self::W . 'Updates' => ['Updates', 'paywarr paymenter channel compatibility version'], self::W . 'Backup' => ['Backup', 'restore export'], self::N . 'About' => ['About', 'version licence credits']],
        ]],
    ];

    /** Not in the navigation, and where its function is instead. */
    public const ELSEWHERE = [
        self::C . 'Dashboard' => 'Dashboard; the old one is in the classic admin',
        self::C . 'Settings' => 'Shop settings (the same form)',
        self::C . 'Updates' => 'Updates; native platform management is available in the classic admin',
        self::C . 'Extension' => 'Not in the console: Paymenter\'s marketplace. The classic admin still has it',
        self::W . 'Overview' => 'The navigation itself',
        self::N . 'Customer' => 'Customers',
        self::N . 'Connection' => 'Integration Center',
        self::N . 'Compose' => 'Opens from each list and record',
        'App\\Admin\\Clusters\\Extensions' => 'Groups pages only',
        'App\\Admin\\Clusters\\InvoiceCluster' => 'Groups pages only',
        'App\\Admin\\Clusters\\Services' => 'Groups pages only',
    ];

    /** @return array<string, array{label: string, icon: string, sections: array<string, list<array>>}> goals this person may open */
    public static function goals(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has('paywarr.console.map')) {
            return $attributes->get('paywarr.console.map');
        }
        $goals = [];
        foreach (self::GOALS as $id => [$label, $icon, $sections]) {
            foreach ($sections as $section => $pages) {
                foreach ($pages as $class => [$name, $words]) {
                    if ($place = self::place($class, $name, $words)) {
                        $goals[$id] ??= ['label' => __($label), 'icon' => $icon, 'sections' => []];
                        $goals[$id]['sections'][$section === '' ? '' : __($section)][] = $place;
                    }
                }
            }
        }
        foreach (self::unplaced() as $class) {
            if ($place = self::place($class, null, 'extension module')) {
                $goals['integrations'] ??= ['label' => __('Integrations'), 'icon' => 'ri-plug-2-line', 'sections' => []];
                $goals['integrations']['sections'][__('Added by modules')][] = $place;
            }
        }
        $attributes->set('paywarr.console.map', $goals);

        return $goals;
    }

    /** Panel pages no goal names: nothing an extension adds may disappear. @return list<class-string> */
    public static function unplaced(): array
    {
        $known = array_keys(self::ELSEWHERE);
        foreach (self::GOALS as [, , $sections]) {
            foreach ($sections as $pages) {
                array_push($known, ...array_keys($pages));
            }
        }
        $panel = Filament::getPanel('admin');

        return array_values(array_diff([...$panel->getResources(), ...$panel->getPages()], $known));
    }

    /** An address opened from the Integration Center: the console stays under Integrations. */
    public static function fromCenter(string $url): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . 'from=integrations';
    }

    public static function isFromCenter(): bool
    {
        return request()->query('from') === 'integrations' && Admin\Pages\Integrations::canAccess();
    }

    /** The goal and page open now: [goal id, place] or [null, null]. */
    public static function current(): array
    {
        if (self::isFromCenter() && ($center = self::goals()['integrations']['sections'][''][0] ?? null)) {
            return ['integrations', $center];
        }
        $request = \Filament\Support\original_request();
        $route = (string) $request->route()?->getName();
        // Creating and editing belong to the list they come from.
        if (($thing = $request->route('thing')) && is_string($thing) && isset(Guide::THINGS[$thing])) {
            $route = Guide::THINGS[$thing][0]::getResource()::getRouteBaseName(Filament::getPanel('admin')) . '.';
        }
        $best = [null, null];
        $length = 0;
        foreach (self::goals() as $id => $goal) {
            foreach ($goal['sections'] as $places) {
                foreach ($places as $place) {
                    if (($route === $place['route'] || str_starts_with($route, $place['route'] . '.')) && strlen($place['route']) > $length) {
                        [$best, $length] = [[$id, $place], strlen($place['route'])];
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
        foreach (self::GOALS as [, , $sections]) {
            foreach ($sections as $pages) {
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
