<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Admin\Resources\ProductResource;
use App\Admin\Resources\ServerResource;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages as P;
use Throwable;

/**
 * Paywarr's admin menu, in one place: the groups in the sidebar ("Paywarr:
 * <group>") and the links on the admin dashboard are the same groups, with
 * the same pages in the same order. A page joins its group with the
 * InPaywarrMenu trait; a test checks every Paywarr page is listed here.
 */
final class PaywarrMenu
{
    /**
     * Group => [what it is for, its pages (Paymenter's own resources only on
     * the dashboard)]. Pages of Paywarr Stats and Paywarr Seasons are named
     * by class, as they may not be installed; they ask groupOf() and sortOf().
     */
    public const GROUPS = [
        'Customers' => [
            'Manage customer access, send invitations and review media accounts.',
            [P\PaywarrCustomers::class, P\PaywarrAtRisk::class, P\PaywarrFree::class, P\PaywarrPaid::class, P\PaywarrPrices::class,
                P\PaywarrInvitations::class, P\PaywarrUsers::class, P\PaywarrSharing::class, P\PaywarrWaitlist::class, P\PaywarrShopAccess::class],
        ],
        'Insights' => [
            'Income, customers, requests and viewing day by day; a report for each month.',
            [P\PaywarrInsights::class, P\PaywarrExplore::class, P\PaywarrReports::class],
        ],
        'Viewing' => [
            'What customers watch: per customer, per server, rankings and trends (Paywarr Stats).',
            [self::STATS . 'StatsCustomers', self::STATS . 'StatsServers', self::STATS . 'StatsTrends'],
        ],
        'Mail and offers' => [
            'Automatic emails, messages, the help page and what\'s new; promotions, referrals, movie nights and feedback; seasonal effects, the Christmas calendar, event cards and votes.',
            [P\PaywarrMails::class, P\PaywarrMailRecipients::class, P\PaywarrMessages::class, P\PaywarrMailSent::class,
                P\PaywarrMailDesign::class, P\PaywarrHelp::class, P\PaywarrWhatsNew::class, P\PaywarrCampaigns::class, P\PaywarrCodes::class,
                P\PaywarrReferrals::class, P\PaywarrParties::class, P\PaywarrChallenges::class, P\PaywarrSatisfaction::class, self::SEASONS . 'SeasonsEffects', self::SEASONS . 'SeasonsCalendar', self::SEASONS . 'SeasonsRewards',
                self::SEASONS . 'SeasonsWinners', self::SEASONS . 'SeasonsEventCards', self::SEASONS . 'SeasonsVotes'],
        ],
        'Setup and status' => [
            'Connect media servers, choose product libraries and requests; check connections, capacity and downloads; updates and backups.',
            [ServerResource::class, ProductResource::class, P\PaywarrSettings::class, P\PaywarrLibraries::class,
                P\PaywarrChecks::class, P\PaywarrPlex::class, P\PaywarrWishes::class, P\PaywarrStatus::class,
                P\PaywarrNotices::class, P\PaywarrCapacity::class, P\PaywarrMediaOperations::class,
                P\PaywarrUpdates::class, P\PaywarrBackup::class],
        ],
    ];

    /**
     * Pages that share one item in the sidebar, as tabs at the top of each of
     * them: item => [icon, pages in their group's order]. The first page the
     * admin may open carries the item; the others are only tabs.
     */
    public const HUBS = [
        'Customers' => ['ri-group-line', [P\PaywarrCustomers::class, P\PaywarrAtRisk::class, P\PaywarrFree::class, P\PaywarrPaid::class, P\PaywarrPrices::class]],
        'Access' => ['ri-door-open-line', [P\PaywarrInvitations::class, P\PaywarrUsers::class, P\PaywarrSharing::class, P\PaywarrWaitlist::class, P\PaywarrShopAccess::class]],
        'Insights' => ['ri-line-chart-line', [P\PaywarrInsights::class, P\PaywarrExplore::class, P\PaywarrReports::class]],
        'Viewing' => ['ri-bar-chart-2-line', [self::STATS . 'StatsCustomers', self::STATS . 'StatsServers', self::STATS . 'StatsTrends']],
        'Mail' => ['ri-mail-line', [P\PaywarrMails::class, P\PaywarrMailRecipients::class, P\PaywarrMessages::class, P\PaywarrMailSent::class, P\PaywarrMailDesign::class, P\PaywarrHelp::class, P\PaywarrWhatsNew::class]],
        'Offers' => ['ri-coupon-3-line', [P\PaywarrCampaigns::class, P\PaywarrCodes::class, P\PaywarrReferrals::class]],
        'Events' => ['ri-calendar-event-line', [P\PaywarrParties::class, P\PaywarrChallenges::class, P\PaywarrSatisfaction::class]],
        'Seasons' => ['ri-snowy-line', [self::SEASONS . 'SeasonsEffects', self::SEASONS . 'SeasonsCalendar', self::SEASONS . 'SeasonsRewards', self::SEASONS . 'SeasonsWinners', self::SEASONS . 'SeasonsEventCards', self::SEASONS . 'SeasonsVotes']],
        'Setup' => ['ri-settings-3-line', [P\PaywarrSettings::class, P\PaywarrLibraries::class, P\PaywarrChecks::class, P\PaywarrPlex::class, P\PaywarrWishes::class]],
        'Status' => ['ri-pulse-line', [P\PaywarrStatus::class, P\PaywarrNotices::class, P\PaywarrCapacity::class, P\PaywarrMediaOperations::class]],
        'Maintenance' => ['ri-tools-line', [P\PaywarrUpdates::class, P\PaywarrBackup::class]],
    ];

    /** Where Paywarr Seasons' admin pages are. */
    private const SEASONS = 'Paymenter\\Extensions\\Others\\PaywarrSeasons\\Admin\\Pages\\';

    /** Where Paywarr Stats' admin pages are. */
    private const STATS = 'Paymenter\\Extensions\\Others\\PaywarrStats\\Admin\\Pages\\';

    public const PREFIX = 'Paywarr: ';

    public static function menuLabel(string $label, ?string $locale = null): string
    {
        $locale ??= function_exists('app') ? (string) app()->getLocale() : 'en';
        if ($locale !== 'da') {
            return $label;
        }

        return [
            'Customers' => 'Kunder', 'Insights' => 'Indsigt', 'Viewing' => 'Afspilning', 'Access' => 'Adgang',
            'Mail and offers' => 'Beskeder og tilbud', 'Mail' => 'Beskeder', 'Offers' => 'Tilbud',
            'Events' => 'Begivenheder', 'Seasons' => 'Sæsoner', 'Setup and status' => 'Opsætning og status',
            'Setup' => 'Opsætning', 'Maintenance' => 'Vedligeholdelse',
        ][$label] ?? $label;
    }

    /** The sidebar group of a page, e.g. "Paywarr: Customers". */
    public static function groupOf(string $page): ?string
    {
        foreach (self::GROUPS as $group => [, $pages]) {
            if (in_array($page, $pages, true)) {
                return self::PREFIX . self::menuLabel($group);
            }
        }

        return null;
    }

    /** Its place: the groups in this order, then the pages in their order. */
    public static function sortOf(string $page): ?int
    {
        $index = 0;
        foreach (self::GROUPS as [, $pages]) {
            $position = array_search($page, $pages, true);
            if ($position !== false) {
                return 1000 + $index * 100 + (int) $position;
            }
            $index++;
        }

        return null;
    }

    /** The sidebar item a page shares with others (a key of HUBS), or null. */
    public static function hubOf(string $page): ?string
    {
        foreach (self::HUBS as $hub => [, $pages]) {
            if (in_array($page, $pages, true)) {
                return $hub;
            }
        }

        return null;
    }

    /**
     * The sidebar item of a page: the hub's one item on the first page of it
     * the admin may open, nothing on the others; a page alone keeps its own.
     *
     * @param  callable(): array<NavigationItem>  $own  the page's own items
     * @return array<NavigationItem>
     */
    public static function navigationItems(string $page, callable $own): array
    {
        $hub = self::hubOf($page);
        $shown = $hub !== null ? self::shownIn($hub) : [];
        if (count($shown) < 2) {
            return $own();
        }
        if ($shown[0] !== $page) {
            return [];
        }
        $item = $own()[0] ?? null;
        if (!$item instanceof NavigationItem) {
            return [];
        }
        [$total, $color, $tips] = [0, null, []];
        foreach ($shown as $member) {
            $badge = self::quietly(fn () => $member::getNavigationBadge());
            if (is_numeric($badge) && (int) $badge > 0) {
                $total += (int) $badge;
                $color ??= self::quietly(fn () => $member::getNavigationBadgeColor());
                $tips[] = $member::getNavigationLabel() . ': ' . $badge;
            }
        }

        return [$item->label(self::menuLabel($hub))->icon(self::HUBS[$hub][0])->activeIcon(null)
            ->isActiveWhen(fn (): bool => self::isOpen($shown))
            ->badge($total > 0 ? (string) $total : null, color: is_string($color) ? $color : null)
            ->badgeTooltip($tips ? implode(' · ', $tips) : null)];
    }

    /**
     * The tabs at the top of a page: every page of its hub the admin may open.
     *
     * @return array<NavigationItem>
     */
    public static function subNavigation(string $page): array
    {
        $hub = self::hubOf($page);
        $shown = $hub !== null ? self::shownIn($hub) : [];
        if (count($shown) < 2) {
            return [];
        }
        $tabs = [];
        foreach ($shown as $i => $member) {
            $badge = self::quietly(fn () => $member::getNavigationBadge());
            $color = self::quietly(fn () => $member::getNavigationBadgeColor());
            $tabs[] = NavigationItem::make($member::getNavigationLabel())->key('paywarr-tab-' . $i)
                ->icon($member::getNavigationIcon())->sort($i)->url(self::urlOf($member))
                ->isActiveWhen(fn (): bool => self::isOpen([$member]))
                ->badge(is_string($badge) ? $badge : null, color: is_string($color) ? $color : null);
        }

        return $tabs;
    }

    /** The pages of a hub the admin sees now, in order (once per request). */
    private static function shownIn(string $hub): array
    {
        $key = 'paywarr-hub:' . $hub;
        try {
            $attributes = request()->attributes;
            if ($attributes->has($key)) {
                return $attributes->get($key);
            }
        } catch (Throwable) {
            $attributes = null;
        }
        $shown = [];
        foreach (self::HUBS[$hub][1] as $page) {
            if (class_exists($page) && self::quietly(fn () => $page::shouldRegisterNavigation()) === true && self::urlOf($page) !== null) {
                $shown[] = $page;
            }
        }
        $attributes?->set($key, $shown);

        return $shown;
    }

    /** Whether one of these pages is the one open now. */
    private static function isOpen(array $pages): bool
    {
        try {
            return \Filament\Support\original_request()->routeIs(...array_map(fn ($page) => $page::getRouteName(), $pages));
        } catch (Throwable) {
            return false;
        }
    }

    private static function quietly(callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function canOpen(string $page): bool
    {
        return self::urlOf($page) !== null;
    }

    /**
     * The page's address when the signed-in admin may open it; null when not,
     * or when its extension (Paywarr Stats, Seasons) isn't installed or is off.
     */
    private static function urlOf(string $page): ?string
    {
        if (!class_exists($page)) {
            return null;
        }
        try {
            if (!(is_subclass_of($page, Page::class) ? $page::canAccess() : $page::canViewAny())) {
                return null;
            }

            return $page::getUrl(); // throws when the page has no route: its extension is off
        } catch (Throwable) {
            return null;
        }
    }

    /** Whether any page here may be opened by the signed-in admin. */
    public static function anyOpen(): bool
    {
        foreach (self::GROUPS as [, $pages]) {
            foreach ($pages as $page) {
                if (self::canOpen($page)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function groupDescription(string $title, string $locale): string
    {
        $description = self::GROUPS[$title][0] ?? '';
        if ($locale !== 'da') {
            return $description;
        }

        return match ($title) {
            'Customers' => 'Administrer adgang, send invitationer og gennemgå mediekonti.',
            'Insights' => 'Indtægt, kunder, ønsker og afspilning dag for dag; en rapport for hver måned.',
            'Viewing' => 'Se afspilninger pr. kunde og server, ranglister og tendenser i Paywarr Stats.',
            'Mail and offers' => 'Administrer automatiske mails, beskeder, tilbud, julekalender, begivenheder, afstemninger og feedback.',
            'Setup and status' => 'Tilslut servere, vælg biblioteker og indstil anmodninger. Kontrollér forbindelser, kapacitet, downloads, opdateringer og sikkerhedskopier.',
            default => $description,
        };
    }

    /** The groups as sections of links, for the admin dashboard. Always open. */
    public static function dashboardLinks(): HtmlString|string
    {
        $groups = [];
        $locale = (string) app()->getLocale();
        foreach (self::GROUPS as $title => [, $pages]) {
            $links = [];
            foreach ($pages as $page) {
                if (($url = self::urlOf($page)) !== null) {
                    $links[] = ['label' => $page::getNavigationLabel(), 'url' => $url];
                }
            }
            if ($links) {
                $groups[] = ['title' => self::menuLabel($title), 'description' => self::groupDescription($title, $locale), 'links' => $links];
            }
        }
        if ($groups === []) {
            return '';
        }

        return new HtmlString(Blade::render(<<<'BLADE'
            <nav aria-label="Paywarr" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem">
                @foreach ($groups as $group)
                    <a href="#pw-group-{{ $loop->index }}" style="display:inline-flex;align-items:center;min-height:44px;padding:.5rem .85rem;border:1px solid currentColor;border-radius:2rem;font-weight:600">{{ $group['title'] }} ↓</a>
                @endforeach
            </nav>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,28rem),1fr));gap:1rem;margin-top:1rem">
                @foreach ($groups as $group)
                    <div id="pw-group-{{ $loop->index }}" tabindex="-1" style="scroll-margin-top:6rem;min-width:0">
                    <x-filament::section :heading="'Paywarr: ' . $group['title']" :description="$group['description']" compact>
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                            @foreach ($group['links'] as $link)
                                <x-filament::button tag="a" :href="$link['url']" outlined size="sm">{{ $link['label'] }}</x-filament::button>
                            @endforeach
                        </div>
                    </x-filament::section>
                    </div>
                @endforeach
            </div>
            BLADE, ['groups' => $groups]));
    }
}
