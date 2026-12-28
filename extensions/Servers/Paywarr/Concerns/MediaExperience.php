<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Paymenter\Extensions\Servers\Paywarr\OwnClient;
use Paymenter\Extensions\Servers\Paywarr\PlaySource;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Paymenter\Extensions\Servers\Paywarr\TracearrClient;
use Throwable;

/**
 * What a customer has on the media servers, as data: one place for every
 * design (docs/media-experience.md). A design draws it, or leaves it to the
 * classic dashboard, which draws the same data.
 *
 * mediaExperience() is for the page itself and asks no media server beyond
 * the "Open ..." links that are kept already. mediaMore() is what needs
 * them, for after the page has shown (/paywarr/dashboard/more). A part a
 * connection can't give is empty, never guessed. Only the customer's own:
 * plays are matched by account and server (deviceAccounts()).
 */
trait MediaExperience
{
    private const NATIVE_PLAYBACK_TYPES = ['jellyfin', 'emby'];

    /** Whether the active design draws the media parts itself: then the classic ones are left out. */
    private function designDrawsMedia(string $view = 'media.more'): bool
    {
        try {
            return view()->exists($view);
        } catch (Throwable) {
            return false;
        }
    }

    /** Whether the shop shows this part: the fields under Media servers in the design (themes/paywarr/data/media-fields.php). A part that is off is not asked for either. */
    private function showsMedia(string $part): bool
    {
        return !function_exists('theme') || (bool) theme('media_' . $part, true);
    }

    /** app('wizarr.media'): subscriptions with their servers, notices, what needs doing and where to go. */
    public function mediaExperience($user, ?int $now = null): array
    {
        $now ??= time();
        $quietly = function (callable $read, $else = []) use ($user) {
            try {
                return $read();
            } catch (Throwable $e) {
                Log::info('Paywarr: a part of the media overview of user ' . $user->id . ' was not read: ' . $e->getMessage());

                return $else;
            }
        };
        $services = $this->dashboardServices($user, true);
        $watch = $quietly(fn () => $this->watchLinksOf($user));
        $create = $quietly(fn () => $this->navInviteLinks($user));
        $uptime = $quietly(fn () => self::uptime(30, $now));
        $rows = [];
        foreach ($services as $service) {
            $rows[] = $quietly(fn () => $this->mediaService($service, $watch, $create, $uptime, $now), null);
        }
        $rows = array_values(array_filter($rows));
        $running = array_filter($rows, fn ($row) => $row['status'] !== 'pending');

        return [
            // The shop sells access to media servers at all: else a design keeps to the general parts.
            'sells' => $rows !== [] || $quietly(fn () => $this->storefront()) !== [],
            'services' => $rows,
            'actions' => $quietly(fn () => $this->dashboardToDo($user, $services, $now)),
            'checklist' => $quietly(fn () => $this->checklistFor($user, $now), null),
            'checklistClose' => $this->routeOr('extensions.wizarr.checklist.close', '/paywarr/checklist/close'),
            'notices' => $quietly(fn () => $this->noticesFor($user, $now)),
            'planned' => $quietly(fn () => $this->upcomingFor($user, $now)),
            'community' => !$this->showsMedia('community') ? [] : $quietly(fn () => $this->dashboardCommunity($user)),
            'links' => $quietly(fn () => $this->mediaLinks($user)),
            // From the last answer that was kept: true, false, or null when nobody has asked lately.
            'started' => is_array($kept = Cache::get('paywarr:plays:v4:' . $user->id)) ? ($kept['continue'] ?? []) !== [] : null,
            'later' => $running !== [] ? $this->routeOr('extensions.wizarr.dashboard.more', '/paywarr/dashboard/more') : null,
        ];
    }

    /** GET /paywarr/watch: everything to watch in one place. The page asks no media server; /paywarr/watch/more does, once it shows. */
    public function watchPage()
    {
        $media = $this->mediaExperience(Auth::user());

        return CustomerPage::show('watch', self::t('Watch'), ['media' => $media, 'more' => $media['later'] !== null ? route('extensions.wizarr.watch.more') : null,
            'shop' => $this->shopUrl(), 'search' => $media['links']['requests'][1] ?? null]);
    }

    /** GET /paywarr/watch/more: the parts of Watch that ask the media servers, for the customer signed in only. */
    public function watchMore()
    {
        try {
            $html = (string) CustomerPage::html('watch-more', ['media' => $this->mediaMore(Auth::user())]);
        } catch (Throwable $e) {
            Log::info('Paywarr: Watch was not read for user ' . Auth::id() . ': ' . $e->getMessage());
            abort(503);
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** One subscription: its state, how many may watch, and each media server with the way in. */
    private function mediaService(Service $service, array $watch, array $create, array $uptime, int $now): array
    {
        $settings = ExtensionHelper::settingsToArray($service->product->settings ?? []);
        $properties = ExtensionHelper::getServiceProperties($service);
        $ends = $this->timestampOf($service->expires_at ?? null);
        $mine = fn (array $links) => array_values(array_filter($links, fn ($link) => in_array((int) $service->id, $link['services'] ?? [], true)));

        return [
            'service' => $service,
            'id' => (int) $service->id,
            'name' => (string) ($service->product->name ?? ''),
            'url' => self::serviceUrl($service),
            'status' => (string) $service->status,
            'state' => self::subscriptionState((string) $service->status, $ends, $now),
            'ends' => $ends,
            // A gift card or a top-up is no way to watch.
            'extra' => $this->isGift($settings) || $this->isTopUp($settings),
            'streams' => max(0, (int) ($settings['max_streams'] ?? 0)),
            'seats' => 1 + $this->extraUsers($settings, $properties),
            'servers' => $service->status === 'pending' || !$this->showsMedia('servers') ? [] : $this->mediaServers($service, $properties, $settings, $service->status === 'active' ? $mine($watch) : [], $service->status === 'active' ? $mine($create) : [], $uptime, $now),
        ];
    }

    /** The media servers of a subscription, each once: name, type, the customer's users there, up, uptime, and "open" or "create" (label, url). */
    private function mediaServers(Service $service, array $properties, array $settings, array $watch, array $create, array $uptime, int $now): array
    {
        $ext = $this->forServiceServer($service);
        $servers = [];
        $nativeStatus = self::storeGet('status_native_jellyfin', []);
        foreach ($ext->grantKeys($properties) as $grant) {
            [$name, $users, $invite, $direct, $type, $url, $statusKey] = $ext->withGrant((string) $grant, function () use ($ext, $properties, $settings, $service, $grant) {
                $view = $ext->grantView($properties);
                $users = $ext->parseUsers((string) ($view[self::PROP_USERS] ?? ''));
                $direct = $ext->isOwn() || $ext->isSilo();
                $type = strtolower((string) ($users[0]['type'] ?? ''));
                if ($direct && $type === '') {
                    try {
                        $connection = $ext->grantConnection();
                        $type = $connection->isSilo() ? 'silo' : (string) ($connection->config('media_type') ?: 'jellyfin');
                    } catch (\Paymenter\Extensions\Servers\Paywarr\WizarrException) {
                        // The recorded grant can still be displayed after a connection was removed.
                    }
                }
                if ($type === 'plex' && !empty($ext->customerPlexInvitation($view)['customer_cancelled'])) {
                    $users = [];
                }
                $url = $direct && $users && $service->status === 'active' ? $ext->watchUrl($settings, $properties) : '';

                $statusKey = null;
                if ($direct && $type === 'jellyfin') {
                    try {
                        $connection = $ext->grantConnection();
                        $ext->assertGrantConnection($properties);
                        $serverId = $ext->isAdditionalGrant((string) $grant)
                            ? (int) $grant - self::ADDITIONAL_SERVER_OFFSET : (int) ($service->product->server_id ?? 0);
                        if ($connection->isOwn() && ($connection->config('media_type') ?: 'jellyfin') === 'jellyfin') {
                            $statusKey = $connection->nativeJellyfinStatusKey($serverId);
                        }
                    } catch (\Paymenter\Extensions\Servers\Paywarr\WizarrException) {
                        // A removed or replaced connection cannot report health for the recorded grant.
                    }
                }

                return [(string) ($view[self::PROP_SERVER_LABEL] ?? ''), $users, (string) ($view[self::PROP_INVITE_URL] ?? ''), $direct, $type, $url, $statusKey];
            });
            $name = $name !== '' && !preg_match('/^server \d+$/', $name) ? $name : ucfirst($type);
            // Extra seats are on the same server: one row, with every user.
            $key = $direct ? (string) (int) $grant : strtolower($type . '|' . $name);
            $servers[$key] ??= ['name' => $name, 'type' => $type, 'users' => [], 'invite' => '', 'direct' => $direct, 'url' => '', 'status_key' => $statusKey];
            if ($url !== '') {
                $servers[$key]['url'] = $url;
            }
            array_push($servers[$key]['users'], ...array_column($users, 'username'));
            if (!$users) {
                $servers[$key]['invite'] = $invite;
            }
        }
        $rows = [];
        foreach ($servers as $server) {
            $named = fn (array $links) => array_values(array_filter($links, fn ($l) => ($server['name'] !== '' && stripos($l['label'], $server['name']) !== false)
                || ($server['type'] !== '' && stripos($l['label'], $server['type']) !== false)))[0] ?? (count($links) === 1 && count($servers) === 1 ? $links[0] : null);
            $invited = array_values(array_filter($create, fn ($l) => $l['url'] === $server['invite']))[0] ?? null;
            $name = $server['name'] !== '' ? $server['name'] : (string) ($service->product->name ?? '');
            $open = $server['direct'] ? ($server['url'] === '' ? null : ['url' => $server['url'], 'label' => self::t('Open :server', ['server' => $name])]) : $named($watch);
            $row = ['name' => $name, 'type' => $server['type'],
                'users' => array_values(array_unique($server['users'])),
                'open' => $server['users'] ? $open : null, 'create' => $invited ?? ($server['users'] || $server['direct'] ? null : $named($create))];
            $native = $nativeStatus[$server['status_key'] ?? ''] ?? [];
            $directJellyfin = $server['status_key'] !== null;
            $state = self::mediaServerState($row['type'], $row['name'], (int) ($service->product->server_id ?? 0), $uptime, $now, $directJellyfin);
            if ($state['up'] === null && ($native['checked'] ?? 0) > $now - self::GONE_AFTER_SECONDS) {
                $state = ['up' => $native['up'], 'since' => $native['since'], 'uptime' => null];
            }
            $rows[] = $row + $state;
        }

        return $rows;
    }

    /** What the monitor knows of a server: up (null: not watched, or not looked at lately), since, and uptime over 30 days. */
    private static function mediaServerState(string $type, string $name, int $server, array $uptime, int $now, bool $namedOnly = false): array
    {
        $state = self::storeGet('status_servers', []);
        $same = array_filter($state, fn ($s) => $type !== '' && ($s['type'] ?? '') === $type && ($s['checked'] ?? 0) > $now - 900);
        $found = array_filter($same, fn ($s) => strcasecmp((string) ($s['name'] ?? ''), $name) === 0);
        if (!$found && !$namedOnly) {
            $found = array_filter($same, fn ($s) => in_array($server, $s['servers'] ?? [], true))
                ?: (count($same) === 1 ? $same : []);
        }
        $key = count($found) === 1 ? (string) array_key_first($found) : null;

        return ['up' => $key === null ? null : (bool) $state[$key]['up'], 'since' => $key === null ? null : (int) ($state[$key]['since'] ?? 0), 'uptime' => $key === null ? null : ($uptime[$key]['percent'] ?? null)];
    }

    /** Where to go, only what this customer has: key => [label, url]. */
    private function mediaLinks($user): array
    {
        $links = [];
        $watches = Service::where('user_id', $user->id)->whereIn('status', ['active', 'suspended', 'pending'])->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))->exists();
        if ($watches && $this->requestKinds($user) !== []) {
            $links['requests'] = [self::t('Requests'), $this->routeOr('extensions.wizarr.requests', '/paywarr/requests')];
        }
        if ($watches || $this->storefront() !== []) {
            try {
                $links['stats'] = [self::t('My stats'), route('extensions.paywarr-stats')];
            } catch (Throwable) {
                // Paywarr Stats isn't installed.
            }
            $links['help'] = [self::t('Help'), $this->routeOr('extensions.wizarr.help', '/paywarr/help')];
            $links['devices'] = [self::t('My devices'), $this->routeOr('extensions.wizarr.devices', '/paywarr/devices')];
        }
        if (Cache::remember('wizarr:can-report:' . $user->id, 300, fn () => $this->reportSources($user) !== [])) {
            $links['report'] = [self::t('Report a problem'), $this->routeOr('extensions.wizarr.report', '/paywarr/report')];
        }
        if ($this->discordConfigured()) {
            $links['discord'] = ['Discord', $this->routeOr('extensions.wizarr.discord', '/paywarr/discord')];
        }

        return $links;
    }

    /**
     * What the media servers and the play source know, for after the page:
     * streams, servers, playing, shelves (continue, next, seen, because, new, popular), episodes, requests,
     * library, libraries, coming and stats. Each part is empty when nothing gives it.
     */
    public function mediaMore($user): array
    {
        $services = $this->dashboardServices($user);
        if (!count($services)) {
            return [];
        }
        $quietly = function (callable $read, $else = []) use ($user) {
            try {
                return $read();
            } catch (Throwable $e) {
                Log::info('Paywarr: a part of the dashboard of user ' . $user->id . ' was not read: ' . $e->getMessage());

                return $else;
            }
        };
        $on = fn (string $part, callable $read, $else = []) => $this->showsMedia($part) ? $quietly($read, $else) : $else;
        $targets = [];
        foreach ($services as $service) {
            if ($service->status === 'active' && $service->product) {
                array_push($targets, ...$quietly(fn () => $this->catalogTargets($service->product, ExtensionHelper::getServiceProperties($service))));
            }
        }
        $catalog = $quietly(fn () => $this->catalogLibrariesForTargets($targets));
        $links = $quietly(fn () => $this->navWatchLinks($user));

        $shelves = $quietly(fn () => $this->posterShelves($user, $links, $catalog, array_column($targets, 'type', 'connection')));
        $asked = [];
        $playing = $on('playing', function () use ($user, &$asked) {
            return $this->mediaPlaying($user, $asked);
        });
        $states = $quietly(fn () => $this->mediaStates($asked));
        if (!empty($shelves['unread']) && in_array($states['plays']['state'] ?? 'none', ['none', 'ready'], true)) {
            $states['plays'] = ['state' => 'away', 'at' => null];
        }

        return [
            'open' => $links,
            'streams' => count($streams = array_filter(array_map(fn ($service) => (int) (ExtensionHelper::settingsToArray($service->product->settings ?? [])['max_streams'] ?? 0), [...$services]))) === 1 ? reset($streams) : 0,
            // Names as in "services", for a design that puts a title on its server's row.
            'servers' => $on('servers', fn () => array_values(array_unique(array_merge([], ...array_map(fn ($service) => array_map(fn ($server) => ['name' => $server['name'], 'type' => $server['type']],
                $this->mediaServers($service, ExtensionHelper::getServiceProperties($service), ExtensionHelper::settingsToArray($service->product->settings ?? []), [], [], [], time())), [...$services])), SORT_REGULAR))),
            'playing' => $playing,
            'shelves' => $shelves,
            'episodes' => $on('episodes', fn () => $this->myNewEpisodes($user, $services)),
            'requests' => $on('requests', fn () => $this->dashboardRequests($user), null),
            'library' => $on('library', fn () => self::libraryTotals($catalog)),
            'libraries' => $on('library', fn () => self::libraryRows($catalog)),
            'coming' => $on('coming', fn () => $this->dashboardComing()),
            'comingUrl' => $on('coming', fn () => $this->comingSoonConfigured() ? $this->comingUrl() : null, null),
            // Paywarr Stats answers with the customer's own numbers; without it, null.
            'states' => $states,
            'stats' => $on('stats', fn () => function_exists('event') ? (array_values(array_filter((array) event('paywarr.media.stats', [$user])))[0] ?? null) : null, null),
        ];
    }

    /** The libraries the customer has access to, by name: a source that gives no names gives none here. */
    public static function libraryRows(array $catalog): array
    {
        return array_values(array_filter(array_map(fn (array $l): array => ['name' => trim((string) ($l['name'] ?? $l['library_name'] ?? '')), 'type' => (string) ($l['server_type'] ?? ''),
            'count' => (int) ($l['movie_count'] ?? 0) + (int) ($l['show_count'] ?? 0)], $catalog), fn (array $l): bool => $l['name'] !== ''));
    }

    /** What plays on the customer's own users now. "id" is what POST /paywarr/devices takes to stop it. $asked: the shared answers it came from, for mediaStates(). */
    private function mediaPlaying($user, array &$asked = []): array
    {
        $source = $this->playSource();
        $services = $this->deviceServices($user);
        $rows = [];
        $covered = [];
        // One question to each source for everyone who opens their dashboard in the same quarter minute.
        if ($source && ($accounts = $this->deviceAccounts($services))) {
            $asked[] = $key = self::playbackCacheKey(Shared::PLAYING, $source);
            try {
                $rows = self::streamsFor(Shared::get($key, 15, fn () => ($source instanceof TracearrClient || ($source instanceof PlaySources && $source->name() === 'Tracearr')) ? $source->customerStreams() : $source->streams(), 60), $accounts);
                $covered = $this->nativeCoverage($rows, self::NATIVE_PLAYBACK_TYPES);
            } catch (Throwable) {
                // Shared has noted why; Silo may still answer.
            }
        }
        foreach ($this->siloUsers($services) as $silo) {
            $asked[] = $key = Shared::PLAYING . ':' . md5($silo['connection']);
            try {
                foreach (Shared::get($key, 15, fn () => array_map(self::siloStream(...), $silo['client']->sessions()), 60) as $stream) {
                    if ($stream['user_id'] === (string) $silo['id']) {
                        $rows[] = ['server_name' => $silo['server']] + $stream;
                    }
                }
            } catch (Throwable) {
                // Told by mediaStates().
            }
        }

        array_push($rows, ...$this->nativePlaying($services, $covered, $asked));

        return array_map(self::playingRow(...), $rows);
    }

    private function nativeCoverage(array $rows, array $types): array
    {
        $ids = array_column(array_filter($rows, fn ($row) => in_array($row['type'] ?? $row['server_type'] ?? '', $types, true)), 'server_id');

        return $ids ? array_filter($this->playServers(), fn ($link) => in_array($link['id'], $ids, true)) : [];
    }

    /** Compatibility entry point for older Paywarr Stats installations. */
    public function customerJellyfinPlayback(iterable $services, array $ownedRows, ?PlaySource $source, bool $fresh = false): array
    {
        $native = $this->customerNativePlayback($services, $ownedRows, $source, $fresh, ['jellyfin']);

        return ['rows' => $native['rows'], 'checked' => $native['checked'], 'unavailable' => $native['missing'] !== []];
    }

    /** Read-only fallback for customer pages which already verified ownership of their external rows. */
    public function customerNativePlayback(iterable $services, array $ownedRows, ?PlaySource $source, bool $fresh = false, array $types = self::NATIVE_PLAYBACK_TYPES): array
    {
        $external = array_filter(array_map(fn ($row) => $row['type'] ?? $row['server_type'] ?? '', $ownedRows),
            fn ($type) => in_array($type, $types, true));
        $current = $external ? $this->playSource() : null;
        if ($external && (!($source instanceof TracearrClient || $source instanceof PlaySources)
            || !($current instanceof TracearrClient || $current instanceof PlaySources) || $source->scope() !== $current->scope())) {
            // Different directories may describe the same server. Do not mix their live rows.
            $types = array_diff($types, $external);
        }

        $asked = [];
        $missing = [];
        $native = $this->nativePlaying($services, $this->nativeCoverage($ownedRows, $types), $asked, $fresh, $missing, $types);

        return ['rows' => $native, 'checked' => $asked !== [], 'missing' => array_values(array_unique($missing))];
    }

    /** Native playback on connections the current external source does not cover. */
    private function nativePlaying(iterable $services, array $covered, array &$asked, bool $fresh = false, array &$missing = [], array $types = self::NATIVE_PLAYBACK_TYPES): array
    {
        $rows = [];
        $seen = [];
        foreach ($this->nativePlaybackAccounts($services, $types) as [$identity, , $label, $user, $client]) {
            $type = strstr($identity, '|', true);
            $key = Shared::PLAYING . ':' . $type . ':' . hash('sha256', $identity) . ':' . $user;
            if (isset($covered[$identity]) || isset($seen[$key])) {
                continue;
            }

            $asked[] = $key;
            try {
                $answer = $fresh ? $client->playing($user) : Shared::get($key, 15, fn () => $client->playing($user), 60);
                foreach ($answer as $session) {
                    $rows[] = ['server_name' => $label] + $session;
                }
                if (!$fresh && Shared::state($key, 15)['state'] === 'away') {
                    $missing[] = OwnClient::TYPES[$type];
                }
            } catch (\Paymenter\Extensions\Servers\Paywarr\WizarrException) {
                $missing[] = OwnClient::TYPES[$type];
            }
            $seen[$key] = true;
        }

        return $rows;
    }

    /** A session of Silo's with the names a play source uses. No "id": Paywarr cannot stop it. */
    public static function siloStream(array $s): array
    {
        return ['user_id' => (string) ($s['user_id'] ?? ''), 'server_type' => 'silo', 'username' => (string) ($s['username'] ?? ''), 'media_title' => (string) ($s['media_title'] ?? ''), 'show_title' => (string) ($s['series_title'] ?? ''),
            'season_number' => $s['season_number'] ?? null, 'episode_number' => $s['episode_number'] ?? null, 'duration_ms' => (int) (1000 * (float) ($s['file_duration'] ?? 0)), 'progress_ms' => (int) (1000 * (float) ($s['position_seconds'] ?? 0)),
            'device' => trim((string) ($s['client_label'] ?? '')) ?: trim((string) ($s['device_platform'] ?? '')), 'player' => trim((string) ($s['client_name'] ?? '')),
            'started_at' => (string) ($s['started_at'] ?? ''), 'state' => !empty($s['is_paused']) ? 'paused' : 'playing'];
    }

    public static function playingRow(array $s): array
    {
        $length = (int) ($s['duration_ms'] ?? 0);
        $at = max(0, (int) ($s['progress_ms'] ?? 0));
        $show = trim((string) ($s['show_title'] ?? ''));

        return ['id' => (string) ($s['id'] ?? ''), 'title' => $show !== '' ? $show : (string) ($s['media_title'] ?? ''), 'episode' => $show !== '' ? self::episodeName($s) : '',
            'type' => (string) ($s['server_type'] ?? ''), 'server' => (string) ($s['server_name'] ?? ''), 'user' => (string) ($s['username'] ?? ''),
            'device' => trim((string) ($s['device'] ?? '')) ?: trim((string) ($s['player'] ?? '')), 'player' => trim((string) ($s['player'] ?? '')),
            'since' => strtotime((string) ($s['started_at'] ?? '')) ?: null, 'paused' => ($s['state'] ?? '') === 'paused',
            'percent' => $length > 0 && isset($s['progress_ms']) ? (int) round(100 * min(1, $at / $length)) : null, 'left' => $length > 0 && isset($s['progress_ms']) ? max(0, $length - $at) : null];
    }

    /** "S02E04 · The Title", as far as the source gives it. */
    private static function episodeName(array $play): string
    {
        $number = isset($play['season_number'], $play['episode_number']) ? sprintf('S%02dE%02d', $play['season_number'], $play['episode_number']) : '';

        return implode(' · ', array_filter([$number, trim((string) ($play['media_title'] ?? ''))]));
    }

    /**
     * How far the parts can be trusted: playing, plays (shelves) and coming, each with "state" and "at" (see Shared::state()).
     * "none": no service is connected for it. A part that is "away" is not known; that is not the same as empty.
     */
    private function mediaStates(array $playing = []): array
    {
        $none = ['state' => 'none', 'at' => null];
        $source = $this->playSource();
        $coming = array_map(fn (array $arr) => Shared::state(self::comingKey($arr, 30), 1800), $this->arrConnections());
        $worst = fn (string $state, array $of) => array_values(array_filter($of, fn (array $one) => $one['state'] === $state))[0] ?? null;
        $playing = array_map(fn (string $key) => Shared::state($key, 15), $playing ?: ($source ? [self::playbackCacheKey(Shared::PLAYING, $source)] : []));

        return [
            'playing' => $playing === [] ? $none : ($worst('away', $playing) ?? $worst('old', $playing) ?? reset($playing)),
            'plays' => $source ? Shared::state(self::playbackCacheKey(Shared::PLAYS, $source), 300) : $none,
            // One Sonarr away while another answers: the list is there, and not complete.
            'coming' => $coming === [] ? $none : ($worst('away', $coming) ?? $worst('old', $coming) ?? reset($coming)),
        ];
    }

    /** Every hour: what a customer asked for within a day is asked for again, so the first one of the day does not see yesterday's. */
    private function renewShared(): void
    {
        foreach ([self::playbackCacheKey(Shared::PLAYS, $this->playSource()) => fn () => $this->recentPlays(), Shared::SHELVES => fn () => $this->shelves(), 'paywarr:coming:asked' => fn () => $this->comingSoon()] as $key => $read) {
            try {
                Cache::get($key) === null ?: $read();
            } catch (Throwable) {
                // Shared has noted why.
            }
        }
    }

    private static function playbackCacheKey(string $key, ?PlaySource $source): string
    {
        if ($source instanceof TracearrClient || ($source instanceof PlaySources && $source->name() === 'Tracearr')) {
            return $key . ':accounts:' . $source->scope();
        }

        return $key;
    }

    /** Everyone's plays of the last 30 days, asked once for all customers; every reader filters with ownsDeviceRow(). */
    private function recentPlays(): array
    {
        $source = $this->playSource();

        return $source === null ? [] : Shared::get(
            self::playbackCacheKey(Shared::PLAYS, $source),
            300,
            fn () => ($source instanceof TracearrClient || $source instanceof PlaySources) ? $source->customerHistory(time() - 30 * 86400, 3000) : $source->history(time() - 30 * 86400, 3000),
        );
    }
}
