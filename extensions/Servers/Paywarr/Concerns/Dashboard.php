<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\RequestSteps;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Throwable;

/**
 * The customer's dashboard (/dashboard): their one home, also where the logo
 * and the home-screen app lead. What needs doing first (an unpaid invoice, a
 * trial that ends, a paused subscription), then Watch, the service status,
 * the movie night, the challenge, the friend pass and "Invite a friend".
 * What needs the media servers (posters, new episodes, requests, coming
 * soon, Paywarr Stats' card) is fetched after the page has shown
 * (/paywarr/dashboard/more), so the page never waits for them. Only the
 * customer's own things. The data comes from MediaExperience, which a design
 * may draw itself (docs/media-experience.md). Part of Wizarr (Paywarr).
 */
trait Dashboard
{
    /** Theme-neutral layout; native Paymenter themes may override the --pw-dash-* variables. */
    private const DASHBOARD_CSS = <<<'HTML'
<style>
.pw-dash-grid {
    display: grid;
    grid-template-columns: var(--pw-dash-grid-template, repeat(auto-fit, minmax(min(100%, 19rem), 1fr)));
    gap: var(--pw-dash-grid-gap, 1rem);
    margin: 1rem 0;
}
.pw-dash-grid--start { margin-bottom: 2rem; }
.pw-dash-watch-card { background: var(--pw-dash-watch-background, hsl(var(--color-background-secondary))); }
.pw-dash-shortcuts {
    grid-column: 1/-1;
    display: grid;
    grid-template-columns: var(--pw-dash-shortcut-template, repeat(auto-fit, minmax(min(100%, 9rem), 1fr)));
    gap: var(--pw-dash-shortcut-gap, .7rem);
}
.pw-dash-shortcuts a {
    border: var(--pw-dash-shortcut-border, 0);
    border-radius: var(--pw-dash-shortcut-radius, 1rem);
    padding: var(--pw-dash-shortcut-padding, .9rem 1rem);
    display: flex;
    gap: .6rem;
    align-items: center;
    font-weight: 600;
    min-width: 0;
    overflow-wrap: anywhere;
    transition: var(--pw-dash-shortcut-transition, none);
}
.pw-dash-shortcuts a:hover, .pw-dash-shortcuts a:focus-visible {
    border-color: var(--pw-dash-shortcut-hover-border, transparent);
    transform: var(--pw-dash-shortcut-hover-transform, none);
}
.pw-dash-action {
    display: flex;
    gap: .8rem;
    align-items: center;
    flex-wrap: wrap;
    border-radius: var(--pw-dash-action-radius, 1rem);
    padding: var(--pw-dash-action-padding, .8rem 1rem);
    border: 1px solid hsl(var(--color-neutral));
}
.pw-dash-danger { border-color: hsl(var(--color-error) / .55); }
.pw-dash-warning { border-color: hsl(var(--color-warning) / .5); }
.pw-dash-party { border-color: hsl(var(--color-secondary) / .5); }
.pw-period {display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.45rem;padding:.85rem 0;border-top:1px solid hsl(var(--color-neutral));overflow-wrap:anywhere}
.pw-period span {font-size:.875rem;padding:.3rem .65rem;background:hsl(var(--color-primary)/.13);border-radius:.7rem}
.pw-period:focus-visible {outline:2px solid currentColor}
.pw-period:hover strong {text-decoration:underline}
.pw-dash-watch:hover {filter:brightness(1.08)}
@media (prefers-reduced-motion: reduce) {
    .pw-dash-shortcuts a { transition: none; }
    .pw-dash-shortcuts a:hover, .pw-dash-shortcuts a:focus-visible { transform: none; }
}
</style>
HTML;

    /** Shown in this request already: the Paywarr theme shows it at the top, other themes at the bottom. */
    private static bool $dashboardShown = false;

    /** Hooks "pages.dashboard.paywarr" (the Paywarr theme, at the top) and "pages.dashboard" (other themes). */
    public function renderDashboard(): array
    {
        if (self::$dashboardShown || !Auth::check()) {
            return [];
        }
        self::$dashboardShown = true;
        if ($this->designDrawsMedia()) {
            return []; // from app('wizarr.media'), in its own way
        }
        try {
            return ['view' => new HtmlString($this->dashboardHtml(Auth::user()))];
        } catch (Throwable $e) {
            Log::warning('Paywarr: the dashboard of user ' . Auth::id() . ' was not shown: ' . $e->getMessage());

            return $this->renderChecklist();
        }
    }

    /** GET /paywarr/me (and older links): the dashboard is the customer's home now. */
    public function hubPage()
    {
        return redirect()->to($this->hubUrl());
    }

    /** GET /paywarr/dashboard/more: the parts that ask the media servers, for the customer signed in only. */
    public function dashboardMore()
    {
        $user = Auth::user();
        try {
            $html = $this->designDrawsMedia() ? view('media.more', ['media' => $this->mediaMore($user)])->render() : $this->dashboardMoreHtml($user);
        } catch (Throwable $e) {
            Log::info('Paywarr: the rest of the dashboard of user ' . $user->id . ' was not shown: ' . $e->getMessage());
            $html = '';
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** The customer's Paywarr subscriptions (active and paused), oldest first. */
    private function dashboardServices($user, bool $includePending = false): iterable
    {
        return Service::where('user_id', $user->id)->whereIn('status', $includePending ? ['active', 'suspended', 'pending'] : ['active', 'suspended'])
            ->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['product.server.settings', 'product.settings', 'properties', 'configs.configOption', 'configs.configValue'])->orderBy('id')->get();
    }

    public function dashboardHtml($user, ?int $now = null): string
    {
        $now ??= time();
        $e = fn ($v) => e((string) $v);
        $services = $this->dashboardServices($user, true);
        $subscribed = count($services) > 0;

        $html = self::DASHBOARD_CSS . $this->dashboardStaffBar($user) . $this->dashboardActionsHtml($this->dashboardToDo($user, $services, $now));
        $html .= $this->renderChecklist()['view'] ?? '';

        if (!$subscribed && $this->storefront() === []) {
            // A shop without media servers: the design's own parts, and what is switched on here.
            $cards = $this->dashboardCommunityCards($user) . $this->dashboardShortcuts($user);

            return '<div class="pw-dash">' . $html . ($cards !== '' ? '<div class="pw-dash-grid pw-dash-grid--start">' . $cards . '</div>' : '') . '</div>';
        }
        if (!$subscribed) {
            // Before the first subscription: where to start.
            $start = '<p>' . $e(self::t('Pick a subscription and start watching within minutes. Your user, apps and guides are set up from here.')) . '</p>';
            $html .= '<div class="pw-dash-grid pw-dash-grid--start">'
                . $this->hubCard('🎬', self::t('Get started'), $start, [self::t('See the subscriptions'), url('/') . '#subscriptions', 'primary'], 2, '', 'pw-dash-start')
                . $this->dashboardCommunityCards($user)
                . $this->dashboardShortcuts($user) . '</div>';

            return '<div class="pw-dash">' . $html . '</div>';
        }

        $html .= '<div class="pw-dash-grid">'
            . $this->dashboardWatchCard($user, $services, $now)
            . $this->dashboardShortcuts($user)
            . $this->dashboardStatusCard($user)
            . $this->dashboardCommunityCards($user)
            . '</div>';

        // Posters, new episodes, requests, coming soon and stats: after the page has shown.
        $more = $this->routeOr('extensions.wizarr.dashboard.more', '/paywarr/dashboard/more');
        $html .= '<div id="pw-dash-more" class="pw-dash-more" data-src="' . $e($more) . '" aria-busy="true" style="margin-bottom:2rem">'
            . '<div class="pw-dash-loading" style="display:flex;gap:.8rem;overflow:hidden" aria-hidden="true">'
            . str_repeat('<div style="flex:0 0 8.5rem;aspect-ratio:2/3;border-radius:.8rem;background:rgba(127,127,127,.14)"></div>', 6) . '</div></div>'
            . '<script>(function(){var b=document.getElementById("pw-dash-more");if(!b||b.dataset.loaded)return;b.dataset.loaded="1";'
            . 'fetch(b.dataset.src,{credentials:"same-origin",headers:{Accept:"text/html"}}).then(function(r){return r.ok?r.text():"";})'
            . '.then(function(h){b.innerHTML=h;b.removeAttribute("aria-busy");}).catch(function(){b.innerHTML="";b.removeAttribute("aria-busy");});})();</script>';

        return '<div class="pw-dash">' . $html . '</div>';
    }

    /** What the dashboard needs the media servers for. */
    public function dashboardMoreHtml($user): string
    {
        $media = $this->mediaMore($user);
        if ($media === []) {
            return '';
        }
        $e = fn ($v) => e((string) $v);
        $cards = '';
        if ($media['episodes']) {
            $rows = '';
            foreach (array_slice($media['episodes'], 0, 6, true) as $show => $titles) {
                $rows .= '<li style="display:flex;justify-content:space-between;gap:1rem;padding:.45rem 0;border-top:1px solid rgba(127,127,127,.2)"><span style="font-weight:600">' . $e($show) . '</span>'
                    . '<span style="opacity:.75;text-align:right">' . $e(count($titles) > 2 ? self::t(':n new episodes', ['n' => count($titles)]) : implode(', ', $titles)) . '</span></li>';
            }
            $cards .= $this->hubCard('🆕', self::t('New episodes of your shows'), '<ul>' . $rows . '</ul>', $media['open'] ? [$media['open'][0]['label'], $media['open'][0]['url']] : null);
        }
        $cards .= $this->dashboardRequestsCard($media['requests']);
        $libraryLine = self::libraryLine($media['library']);
        if ($libraryLine !== '') {
            $cards .= $this->hubCard('📚', self::t('On the server'), '<p>' . $e($libraryLine) . '</p>', $media['comingUrl'] !== null ? [self::t('Coming soon'), $media['comingUrl']] : null);
        }
        // Paywarr Stats (or another extension) adds its card here.
        $cards .= function_exists('hook') ? (string) hook('paywarr.dashboard.cards') : '';

        $html = $this->hubPosterRows($media['shelves']);
        if ($cards !== '') {
            $html .= '<div class="pw-dash-grid pw-dash-grid--more">' . $cards . '</div>';
        }

        return $html . $this->dashboardComingRow($media['coming']);
    }

    /**
     * What needs doing, most urgent first: [icon, text, button [label, url] or null, tone].
     * $invoices: the unpaid ones (id, number, total, due_at, url).
     */
    public static function dashboardActions($user, iterable $services, array $invoices, int $now): array
    {
        $actions = [];
        foreach ($invoices as $invoice) {
            $due = $invoice['due_at'] ?? null;
            $late = $due !== null && $due < $now - 86400;
            $actions[] = [$late ? '⚠️' : '🧾', ($late ? self::t('Invoice :number is overdue: :total.', ['number' => $invoice['number'], 'total' => $invoice['total']])
                : self::t('Invoice :number is waiting: :total, due :date.', ['number' => $invoice['number'], 'total' => $invoice['total'], 'date' => $due !== null ? date(self::t('M j'), $due) : '—'])),
                [self::t('Pay now'), $invoice['url']], $late ? 'danger' : 'warning'];
        }
        $first = null;
        foreach ($services as $service) {
            if ($service->status === 'pending') {
                continue;
            }
            $name = (string) ($service->product->name ?? '');
            $created = strtotime((string) ($service->created_at ?? '')) ?: null;
            if ($created !== null && ($first === null || $created < $first)) {
                $first = $created;
            }
            if ($service->status === 'suspended') {
                $actions[] = ['⏸️', self::t(':name is paused or suspended.', ['name' => $name]), [self::t('See why'), self::serviceUrl($service)], 'warning'];

                continue;
            }
            $properties = [];
            foreach ($service->properties ?? [] as $property) {
                $properties[(string) $property->key] = (string) $property->value;
            }
            $ends = strtotime((string) ($properties[self::PROP_TRIAL_ENDS] ?? '')) ?: null;
            if ($ends !== null && $ends > $now && $ends - $now <= 3 * 86400 && empty($properties[self::PROP_TRIAL_ENDED]) && empty($properties[self::PROP_TRIAL_CONVERTED])) {
                $days = max(1, (int) ceil(($ends - $now) / 86400));
                $actions[] = ['⏳', $days === 1 ? self::t('Your trial of :name ends within a day.', ['name' => $name]) : self::t('Your trial of :name ends in :days days.', ['name' => $name, 'days' => $days]),
                    [self::t('Keep watching'), self::serviceUrl($service)], 'warning'];
            }
        }
        // A year (or more) with us today.
        if ($first !== null && date('m-d', $first) === date('m-d', $now) && ($years = (int) date('Y', $now) - (int) date('Y', $first)) >= 1) {
            $actions[] = ['🎉', $years === 1 ? self::t('One year with us today. Thank you for watching with us!') : self::t(':years years with us today. Thank you for watching with us!', ['years' => $years]), null, 'party'];
        }

        return $actions;
    }

    /** The rows of dashboardActions(), and news since the last visit. */
    private function dashboardToDo($user, iterable $services, int $now): array
    {
        $actions = self::dashboardActions($user, $services, $this->dashboardInvoices($user), $now);
        if (($unseen = $this->unseenNewsFor($user)) > 0) {
            $actions[] = ['📰', $unseen === 1 ? self::t('1 piece of news since your last visit.') : self::t(':count pieces of news since your last visit.', ['count' => $unseen]),
                [self::t('See what\'s new'), $this->whatsNewUrl()], 'info'];
        }

        return $actions;
    }

    private static function serviceUrl($service): string
    {
        try {
            return route('services.show', $service);
        } catch (Throwable) {
            return url('/services/' . (int) $service->id);
        }
    }

    /** The customer's unpaid invoices, oldest due first (up to 3). */
    private function dashboardInvoices($user): array
    {
        $rows = [];
        try {
            foreach (Invoice::where('user_id', $user->id)->where('status', 'pending')->orderBy('due_at')->limit(3)->get() as $invoice) {
                $rows[] = ['number' => (string) ($invoice->number ?: $invoice->id), 'total' => (string) $invoice->formattedTotal,
                    'due_at' => $invoice->due_at ? $invoice->due_at->getTimestamp() : null, 'url' => route('invoices.show', $invoice)];
            }
        } catch (Throwable $e) {
            Log::info('Paywarr: the dashboard\'s invoices were not read: ' . $e->getMessage());
        }

        return $rows;
    }

    /** Staff (any admin role) get a way into admin at the top; customers never see it. */
    private function dashboardStaffBar($user): string
    {
        if (($user->role_id ?? null) === null) {
            return '';
        }
        $url = $this->routeOr('filament.admin.pages.dashboard', '/admin');

        return '<div class="bg-background-secondary pw-dash-staff" style="display:flex;gap:.8rem;align-items:center;flex-wrap:wrap;border-radius:1rem;padding:.6rem 1rem;margin:1rem 0;border:1px dashed hsl(var(--color-neutral))">'
            . '<span aria-hidden="true">🛠️</span><span style="flex:1 1 12rem;opacity:.85">' . e(self::t('Only staff see this.')) . '</span>'
            . '<a href="' . e($url) . '" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">' . e(self::t('Open admin')) . '</a></div>';
    }

    private function dashboardActionsHtml(array $actions): string
    {
        if (!$actions) {
            return '';
        }
        $e = fn ($v) => e((string) $v);
        $html = '<div class="pw-dash-actions" role="status" style="display:grid;gap:.6rem;margin:1rem 0">';
        foreach ($actions as [$icon, $text, $button, $tone]) {
            $html .= '<div class="bg-background-secondary pw-dash-action pw-dash-' . $e($tone) . '">'
                . '<span aria-hidden="true" style="font-size:1.3rem">' . $icon . '</span><span style="flex:1 1 14rem;font-weight:600">' . $e($text) . '</span>'
                . ($button ? '<a href="' . $e($button[1]) . '" class="bg-primary text-white font-semibold rounded-lg px-4 py-2">' . $e($button[0]) . '</a>' : '') . '</div>';
        }

        return $html . '</div>';
    }

    public static function subscriptionState(string $status, ?int $expires, int $now): string
    {
        return match ($status) {
            'pending' => self::t('Pending'),
            'suspended' => self::t('Paused or suspended'),
            'active' => !$expires ? self::t('Active') : ($expires <= $now ? self::t('Expired')
                : self::t('Current period ends :date', ['date' => date(self::t('M j, Y'), $expires)])),
            default => self::t('Unavailable'),
        };
    }

    /** Watch: big buttons per media server, users still to create, and when each subscription renews. */
    private function dashboardWatchCard($user, iterable $services, int $now): string
    {
        $e = fn ($v) => e((string) $v);
        $body = '';
        try {
            $invites = $this->navInviteLinks($user);
        } catch (Throwable) {
            $invites = [];
        }
        try {
            $links = $this->navWatchLinks($user);
        } catch (Throwable) {
            $links = [];
        }
        if ($links) {
            $dot = $this->navStatusDot($user);
            $body .= '<div style="display:flex;gap:.6rem;flex-wrap:wrap">' . implode('', array_map(fn ($l) => '<a href="' . $e($l['url']) . '" target="_blank" rel="noopener" class="bg-primary text-white font-semibold rounded-lg px-4 py-3 pw-dash-watch" style="flex:1 1 11rem;text-align:center;font-size:1.05rem">▶ ' . $e($l['label']) . '</a>', $links)) . '</div>'
                . '<p style="opacity:.75;font-size:.9rem;margin-top:.4rem">' . $dot . ' ' . $e($dot === '🟢' ? self::t('Everything is running.') : self::t('See the service status below.')) . '</p>';
        }
        if ($invites) {
            $body .= '<div data-pw-invites><p style="font-weight:600;margin-top:.6rem">' . $e(self::t('Create your user to start watching:')) . '</p><div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.4rem">'
                . implode('', array_map(fn ($i) => '<a href="' . $e($i['url']) . '" class="' . ($links ? 'border border-neutral' : 'bg-primary text-white') . ' font-semibold rounded-lg px-4 py-2">✨ ' . $e($i['label']) . (!empty($i['product']) ? ' · ' . $e($i['product']) : '') . '</a>', $invites)) . '</div></div>';
        }
        if (!$links && !$invites) {
            $body .= '<p>' . $e(self::t('Your access is being prepared, or your user isn\'t created yet. Open your subscription to see how far it is.')) . '</p>';
        }
        $rows = '';
        foreach ($services as $service) {
            $expires = $this->timestampOf($service->expires_at ?? null);
            $rows .= '<a class="pw-period" href="' . $e(self::serviceUrl($service)) . '">'
                . '<strong>' . $e($service->product->name ?? '') . ' #' . (int) $service->id . '</strong>'
                . '<span>' . $e(self::subscriptionState($service->status, $expires, $now)) . '</span></a>';
        }

        return $this->hubCard('🎬', self::t('Watch'), $body . '<div style="margin-top:.8rem">' . $rows . '</div>', null, 2, '', 'pw-dash-watch-card');
    }

    private function dashboardStatusCard($user): string
    {
        $e = fn ($v) => e((string) $v);
        try {
            $notices = $this->noticesFor($user);
        } catch (Throwable) {
            $notices = [];
        }
        if (!$notices) {
            return ''; // the Watch card says everything is running
        }
        $status = implode('', array_map(fn ($n) => '<p><strong>' . $e($n['title']) . '</strong><br><span style="opacity:.85">' . $e(mb_substr($n['text'], 0, 160)) . '</span></p>', array_slice($notices, 0, 2)));

        return $this->hubCard('⚠️', self::t('Service status'), $status, [self::t('Status'), $this->statusPageUrl()], 1, 'hsl(var(--color-error) / .5)');
    }

    /**
     * Movie night, challenge, friend pass, invite a friend, yearly: only what is switched on and open to the
     * customer. Rows: key, icon, title, text, button [label, url, "primary"?], and "note", "percent" or "code".
     */
    private function dashboardCommunity($user): array
    {
        $rows = [];
        try {
            $party = array_values(self::watchPartiesFor($this->partyProductIds($user)))[0] ?? null;
            if ($party) {
                $going = isset($party['going'][$user->id]);
                $rows[] = ['key' => 'party', 'icon' => '🍿', 'title' => self::t('Movie night: :title', ['title' => $party['title']]),
                    'text' => date(self::t('M j, H:i'), $party['at']) . ' · ' . (count($party['going']) === 1 ? self::t('1 is coming') : self::t(':count are coming', ['count' => count($party['going'])])),
                    'note' => $going ? self::t('You\'re coming') : '', 'button' => [$going ? self::t('Open movie night') : self::t('I\'m coming'), $this->partyUrl(), $going ? '' : 'primary']];
            }
        } catch (Throwable) {
            // Without the card.
        }
        try {
            $challenge = array_values(array_filter(self::visibleChallenges(), fn ($c) => self::challengeStatus($c) === 'running'))[0] ?? null;
            if ($challenge) {
                $mine = (float) ($challenge['progress'][$user->id] ?? 0);
                $rows[] = ['key' => 'challenge', 'icon' => '🏆', 'title' => $challenge['title'], 'text' => $this->challengeGoalText($challenge),
                    'note' => self::t('You: :value of :goal', ['value' => $mine, 'goal' => $challenge['goal']]), 'percent' => min(100, (int) round($mine / max(1, $challenge['goal']) * 100)),
                    'button' => [self::t('See the challenge'), $this->challengeUrl()]];
            }
        } catch (Throwable) {
            // Without the card.
        }
        try {
            if ($this->passOn() && $this->passService($user)) {
                $next = self::nextPassAt((int) $user->id);
                $rows[] = ['key' => 'pass', 'icon' => '🎟️', 'title' => self::t('Friend pass'),
                    'text' => $next === null ? self::t('Give a friend a free week on our media server, once a month.') : self::t('You can give the next pass on :date.', ['date' => date(self::t('M j, Y'), $next)]),
                    'button' => [$next === null ? self::t('Give a week') : self::t('Your passes'), $this->passUrl()]];
            }
        } catch (Throwable) {
            // Without the card.
        }
        try {
            if ($this->canRefer($user)) {
                $ext = $this->anyServer('referral_percent');
                $months = max(1, (int) ($ext->config('referral_reward_months') ?: 1));
                $rows[] = ['key' => 'refer', 'icon' => '🎁', 'title' => self::t('Invite a friend'),
                    'text' => self::t('Give a friend :percent% off their first month. When they have paid, you get :months for free.', ['percent' => (int) $ext->config('referral_percent'),
                        'months' => $months === 1 ? self::t('1 month') : self::t(':count months', ['count' => $months])]),
                    'code' => $ext->referralCode($user), 'button' => [self::t('Send it by email'), $this->routeOr('extensions.wizarr.invite', '/paywarr/invite')]];
            }
        } catch (Throwable) {
            // Without the card.
        }
        try {
            $best = 0;
            foreach ($this->yearlyChoices($user) as $choice) {
                $best = max($best, (int) ($choice['offer']['percent'] ?? 0));
            }
            if ($best > 0) {
                $rows[] = ['key' => 'yearly', 'icon' => '💰', 'title' => self::t('Save :percent% with yearly', ['percent' => $best]), 'text' => self::t('Pay for a year at a time from your next renewal, and pay less.'),
                    'button' => [self::t('See the price'), $this->routeOr('extensions.wizarr.yearly', '/paywarr/yearly')]];
            }
        } catch (Throwable) {
            // Without the card.
        }

        return $rows;
    }

    private function dashboardCommunityCards($user): string
    {
        $e = fn ($v) => e((string) $v);
        $accents = ['party' => 'hsl(var(--color-secondary) / .45)', 'challenge' => 'hsl(var(--color-primary) / .45)'];
        $cards = '';
        foreach ($this->dashboardCommunity($user) as $row) {
            $body = '<p>' . $e($row['text']) . '</p>';
            if (isset($row['percent'])) {
                $body .= '<div style="display:flex;justify-content:space-between;font-weight:600;margin-top:.4rem"><span>' . $e($row['note']) . '</span><span>' . $row['percent'] . '%</span></div>'
                    . '<div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $row['percent'] . '" style="height:.55rem;border-radius:1rem;background:rgba(127,127,127,.25);margin-top:.3rem;overflow:hidden"><div style="height:100%;width:' . $row['percent'] . '%;background:linear-gradient(90deg,hsl(var(--color-primary)),hsl(var(--color-secondary)))"></div></div>';
            } elseif (($row['note'] ?? '') !== '') {
                $body .= '<p style="font-weight:600">' . $e($row['note']) . '</p>';
            }
            if (isset($row['code'])) {
                $body .= '<p style="font-size:1.3rem;font-weight:800;letter-spacing:.06em;margin-top:.3rem">' . $e($row['code']) . '</p>';
            }
            $cards .= $this->hubCard($row['icon'], $row['title'], $body, $row['button'], 1, $accents[$row['key']] ?? '');
        }

        return $cards;
    }

    private function dashboardShortcuts($user): string
    {
        $e = fn ($v) => e((string) $v);
        $icons = ['requests' => '🔎', 'stats' => '📊', 'help' => '❓', 'devices' => '📱', 'report' => '🛠️', 'discord' => '💬'];
        $links = $this->mediaLinks($user);

        return !$links ? '' : '<nav aria-label="' . $e(self::t('Quick links')) . '" class="pw-dash-shortcuts">'
            . implode('', array_map(fn ($key) => '<a href="' . $e($links[$key][1]) . '" class="bg-background-secondary"><span aria-hidden="true" style="font-size:1.3rem">' . $icons[$key] . '</span>' . $e($links[$key][0]) . '</a>', array_keys($links)))
            . '</nav>';
    }

    /** The customer's latest requests and what is left, from Seerr or Silo (each library once); null without. */
    private function dashboardRequests($user): ?array
    {
        if ($this->requestKinds($user) === []) {
            return null;
        }
        $mine = [];
        $left = [];
        $unread = false;
        foreach (array_slice($this->requestsSources($user), 0, 3) as $source) {
            $data = Cache::remember('paywarr:dash:requests:' . $user->id . ':' . $source['key'], 300, fn () => array_intersect_key($this->requestsData($source, '', null, 'mine'), ['mine' => 1, 'quota' => 1]));
            $unread = $unread || (array_key_exists('mine', $data) && $data['mine'] === null);
            array_push($mine, ...array_slice((array) ($data['mine'] ?? []), 0, 4));
            foreach (self::requestsLeftTexts($data['quota'] ?? null) as $text) {
                $left[$text] = true;
            }
        }

        return ['mine' => array_map(fn ($r) => ['title' => (string) ($r['title'] ?? ''), 'year' => (int) ($r['year'] ?? 0) ?: null, 'status' => (string) ($r['status'] ?? ''), 'poster' => $r['poster'] ?? null, 'type' => (string) ($r['type'] ?? ''), 'steps' => RequestSteps::of($r)] + self::requestStage((string) ($r['status'] ?? '')), array_slice($mine, 0, 4)),
            // A service that did not answer: what is in "mine" is not all of it.
            'unread' => $unread, 'left' => array_keys($left), 'url' => $this->routeOr('extensions.wizarr.requests', '/paywarr/requests')];
    }

    /** A request's status in words, its icon, and how far it is: 1 asked, 2 on its way, 3 ready; 0 refused or failed. */
    public static function requestStage(string $status): array
    {
        [$icon, $text, $stage] = match ($status) {
            'available' => ['✅', self::t('Ready to watch'), 3],
            'partial' => ['🟡', self::t('Partly ready'), 2],
            'processing', 'approved' => ['⏳', self::t('On its way'), 2],
            'declined' => ['✖', self::t('Declined'), 0],
            'failed' => ['✖', self::t('Could not be added'), 0],
            default => ['🕓', self::t('Waiting for approval'), 1],
        };

        return ['icon' => $icon, 'text' => $text, 'stage' => $stage];
    }

    private function dashboardRequestsCard(?array $requests): string
    {
        if ($requests === null) {
            return '';
        }
        $e = fn ($v) => e((string) $v);
        $rows = '';
        foreach ($requests['mine'] as $request) {
            $rows .= '<li style="display:flex;justify-content:space-between;gap:1rem;padding:.45rem 0;border-top:1px solid rgba(127,127,127,.2)"><span style="font-weight:600">' . $e($request['title']) . ($request['year'] ? ' <span style="opacity:.6">(' . $request['year'] . ')</span>' : '') . '</span>'
                . '<span style="opacity:.8;text-align:right;white-space:nowrap">' . $e($request['icon'] . ' ' . $request['text']) . '</span></li>';
        }
        $body = $rows !== '' ? '<ul>' . $rows . '</ul>' : '<p>' . $e(self::t('Missing a movie or a show? Ask for it, and follow it here.')) . '</p>';
        if ($requests['left']) {
            $body .= '<p style="opacity:.75;font-size:.9rem;margin-top:.5rem">' . $e(implode(' · ', $requests['left'])) . '</p>';
        }

        return $this->hubCard('🔎', self::t('Your requests'), $body, [self::t('Open Requests'), $requests['url']]);
    }

    /** "Movie requests left: 2", per part of a quota; "Unlimited requests". */
    public static function requestsLeftTexts(?array $quota): array
    {
        if (!$quota) {
            return [];
        }
        if (!empty($quota['unlimited'])) {
            return [self::t('Unlimited requests')];
        }
        $texts = [];
        foreach ($quota['parts'] ?? [] as $part) {
            if (!isset($part['remaining'])) {
                continue;
            }
            $n = (int) $part['remaining'];
            $texts[] = match ($part['label'] ?? '') {
                'movies' => self::t('Movie requests left: :n', ['n' => $n]),
                'tv' => self::t('Show requests left: :n', ['n' => $n]),
                default => self::t('Requests left: :n', ['n' => $n]),
            };
        }

        return $texts;
    }

    /** The next two weeks from Sonarr and Radarr, with a poster each. */
    private function dashboardComing(): array
    {
        return !$this->comingSoonConfigured() ? []
            : array_slice(array_values(array_filter($this->comingSoon(30), fn ($i) => $i['poster'] !== '' && $i['at'] < time() + 14 * 86400)), 0, 16);
    }

    private function dashboardComingRow(array $items): string
    {
        if (!$items) {
            return '';
        }
        $cards = '';
        foreach ($items as $item) {
            $cards .= '<div style="flex:0 0 8.5rem;scroll-snap-align:start"><img src="' . e($item['poster']) . '" alt="' . e($item['title'] ?? '') . '" loading="lazy" referrerpolicy="no-referrer" onerror="this.parentNode.remove()" style="width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:.8rem;background:rgba(127,127,127,.18)">'
                . '<div style="font-size:.85rem;opacity:.8;margin-top:.3rem">' . e(date(self::t('M j'), $item['at'])) . '</div></div>';
        }

        return '<section style="margin:1.5rem 0"><div style="display:flex;justify-content:space-between;align-items:flex-end;gap:1rem;margin-bottom:.7rem"><h2 style="font-size:1.2rem;font-weight:700">📅 ' . e(self::t('Coming soon')) . '</h2>'
            . '<a href="' . e($this->comingUrl()) . '" style="font-weight:600;opacity:.85">' . e(self::t('See the calendar')) . ' ↗</a></div>'
            . '<div style="display:flex;gap:.8rem;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:.6rem">' . $cards . '</div></section>';
    }

    /** New episodes (the last 7 days) of the shows the customer's users watched (the last 90 days): show => episode titles. */
    private function myNewEpisodes($user, iterable $services): array
    {
        return Cache::remember('paywarr:dash:episodes:v2:' . $user->id, 1800, function () use ($user, $services) {
            $source = $this->playSource();
            $accounts = $source ? $this->deviceAccounts($services) : [];
            if (!$accounts) {
                return [];
            }
            $owners = array_fill_keys(array_keys($accounts), (int) $user->id); // $plays has only the customer's own, below
            $episodes = Shared::get(Shared::EPISODES, 1800, fn () => $source->recentlyAddedEpisodes(time() - 7 * 86400, 1000));
            $plays = Shared::get(Shared::PLAYS_90, 6 * 3600, fn () => $source->history(time() - 90 * 86400, 20000));

            $plays = array_filter($plays, fn ($p) => self::ownsDeviceRow($accounts, $p, (string) ($p['user']['username'] ?? '')));

            return self::newEpisodesFor($episodes, $plays, $owners)[(int) $user->id] ?? [];
        });
    }
}
