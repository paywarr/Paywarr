<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Paymenter\Extensions\Servers\Paywarr\OwnClient;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\TracearrClient;
use Throwable;

/**
 * "My devices" (/paywarr/devices): what plays on the customer's users now
 * (with Stop), the devices used in the last 30 days (from Tracearr), and a
 * new password for Jellyfin and Emby users. Part of Wizarr (Paywarr).
 */
trait Devices
{
    /** The customer's active Paywarr subscriptions. */
    private function deviceServices($user): array
    {
        return [...Service::where('user_id', $user->id)->where('status', 'active')->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['product.server', 'product.settings', 'properties', 'user'])->get()];
    }

    /**
     * The customer's accounts, for everything that shows or uses what someone
     * played: "type|username" => the servers Paywarr put that user on, as
     * serverMarks() writes them. The same name on another server is someone
     * else; without a server nothing matches. Tautulli watches one Plex server and leaves its name out of the
     * history, and Plex user names are unique: true.
     */
    private function deviceAccounts(iterable $services): array
    {
        $accounts = [];
        $tautulli = $this->playSourceKind() === 'tautulli';
        foreach ($services as $service) {
            $properties = ExtensionHelper::getServiceProperties($service);
            foreach ($properties as $key => $value) {
                if ($key !== self::PROP_USERS && !str_starts_with((string) $key, self::PROP_USERS . ':')) {
                    continue;
                }
                $suffix = substr((string) $key, strlen(self::PROP_USERS));
                $marks = $tautulli ? [] : $this->serverMarks($service, $suffix, $properties);
                $remoteIds = $tautulli ? [] : $this->parseUserIds((string) ($properties[self::PROP_USER_IDS . $suffix] ?? ''));
                foreach ($this->parseUsers((string) $value) as $recorded) {
                    $type = strtolower($recorded['type']);
                    if ($type === 'silo' && !$this->tracearrHasSilo()) {
                        continue;
                    }
                    $account = $type . '|' . strtolower($recorded['username']);
                    $remote = $remoteIds[$recorded['id']] ?? ($type === 'silo' ? (string) $recorded['id'] : '');
                    if ($tautulli && str_starts_with($account, 'plex|')) {
                        $accounts[$account] = true;
                    }
                    foreach ($marks as $mark) {
                        $accounts[$account][$mark] = $remote === '' ? true : TracearrClient::accountId($remote);
                        if ($remote !== '' && str_starts_with($mark, '#')) {
                            $accounts['@' . $type . '|' . TracearrClient::accountId($remote)][$mark] = true;
                        }
                    }
                }
            }
        }

        return $accounts;
    }

    /**
     * What the play source calls the media server of one grant (":4", or ""
     * for one from before 1.11), lower case. A server linked by its ID
     * (playServers()): the name it has there now, whatever Paywarr calls it.
     * Else the names of the Paywarr servers that connect to it, and the one
     * recorded on the subscription. A name two media servers share proves
     * nothing, nor does a bare "Jellyfin" (recorded for a direct connection)
     * when the shop has more of them.
     *
     * @return string[]
     */
    public function serverNames(Service $service, string $suffix, array $properties): array
    {
        [$identity, $label] = $this->grantServer($service, $suffix, $properties);

        return $this->connectionNames($identity, $label, (int) ltrim($suffix, ':') > self::ADDITIONAL_SERVER_OFFSET);
    }

    /** serverNames() for a connection and the name recorded for it. */
    private function connectionNames(string $identity, string $label, bool $additional = false): array
    {
        $links = $this->playServers();
        if (isset($links[$identity])) {
            return $links[$identity]['name'] !== '' ? [$links[$identity]['name']] : [];
        }
        $shop = $this->shopServers();
        $names = $shop[$identity]['names'] ?? [];
        $alone = count(array_filter($shop, fn ($server) => $server['type'] === $label)) < 2;
        if ($label !== '' && ($additional || $alone || !in_array($label, ['plex', 'jellyfin', 'emby', 'silo'], true))) {
            $names[] = $label;
        }
        $others = array_merge(array_column(array_diff_key($links, [$identity => 1]), 'name'), ...array_column(array_diff_key($shop, [$identity => 1]), 'names'));

        return array_values(array_unique($identity === '' ? $names : array_diff($names, $others)));
    }

    /**
     * The same, as rowMarks() writes a play's server: "#ID" for a linked
     * server, with "~name" for a play that comes without an ID, else the names.
     *
     * @return string[]
     */
    private function serverMarks(Service $service, string $suffix, array $properties): array
    {
        return $this->marksOf($this->grantServer($service, $suffix, $properties)[0], $this->serverNames($service, $suffix, $properties));
    }

    private function marksOf(string $identity, array $names): array
    {
        $link = $this->playServers()[$identity] ?? null;

        return $link === null ? $names : ['#' . $link['id'], ...array_map(fn ($name) => '~' . $name, $names)];
    }

    /** Tracearr's linked server for this grant, when both readers use the same Tracearr. */
    public function tracearrServerId(Service $service, string $suffix, array $properties, TracearrClient|PlaySources $source): string
    {
        $current = $this->playSource();
        if ((!$current instanceof TracearrClient && !$current instanceof PlaySources) || $current->directoryScope() !== $source->directoryScope()) {
            return '';
        }
        [$identity] = $this->grantServer($service, $suffix, $properties);

        return $this->playServers()[$identity]['id'] ?? '';
    }

    /** Counts links for the active Tracearr without exposing the underlying server names. */
    public function tracearrLinkStatus(TracearrClient $client): ?array
    {
        $current = $this->playSource();
        if (!$current instanceof TracearrClient || $current->scope() !== $client->scope()) {
            return null;
        }
        $watched = $this->watchedServers();
        if ($watched === null) {
            return null;
        }
        $shop = array_filter($this->shopServers(), fn ($server) => in_array($server['type'], array_column($watched, 'type'), true));
        $linked = array_intersect_key($this->playServers(), $shop);

        return ['linked' => count($linked), 'unlinked' => count($shop) - count($linked)];
    }

    /** How a play or a stream may name its server: by ID when it has one; a linked server's name counts only without. */
    private static function rowMarks(array $row): array
    {
        $id = (string) ($row['server_id'] ?? '');
        $name = strtolower(trim((string) ($row['server_name'] ?? '')));

        return [...($id !== '' ? ['#' . $id] : []), ...($name !== '' ? [$name, ...($id === '' ? ['~' . $name] : [])] : [])];
    }

    /** The connection of one grant ("" when it is not known any more), and the name recorded for it. */
    private function grantServer(Service $service, string $suffix, array $properties): array
    {
        $grant = (int) ltrim($suffix, ':');
        $stored = (string) ($properties[self::PROP_SERVER_CONNECTION . $suffix] ?? '');
        $ext = $this->forServiceServer($service);
        $identity = $ext->connectionIdentity();
        if ($grant > self::ADDITIONAL_SERVER_OFFSET) {
            $connection = $ext->additionalConnections()[$grant - self::ADDITIONAL_SERVER_OFFSET] ?? null;
            $identity = $connection !== null ? $connection['ext']->connectionIdentity() : '';
            // The Paywarr server points at another media server by now: only the recorded name is left.
            if ($stored !== hash('sha256', $identity)) {
                $identity = '';
            }
        }
        if ($stored !== '' && !hash_equals($stored, hash('sha256', $identity))) {
            return ['', ''];
        }

        return [$identity, strtolower(trim((string) ($properties[self::PROP_SERVER_LABEL . $suffix] ?? '')))];
    }

    /** Restore missing native account IDs from the same local registry Watch uses. */
    public function statsNativeUserIds(Service $service, string $suffix, array $properties): string
    {
        $encoded = (string) ($properties[self::PROP_USER_IDS . $suffix] ?? '');
        $ids = $this->parseUserIds($encoded);
        $users = array_filter($this->parseUsers((string) ($properties[self::PROP_USERS . $suffix] ?? '')),
            fn ($user) => in_array(strtolower($user['type']), ['jellyfin', 'emby'], true) && !isset($ids[$user['id']]));
        if (!$users) {
            return $encoded;
        }

        [$identity] = $this->grantServer($service, $suffix, $properties);
        $stored = (string) ($properties[self::PROP_SERVER_CONNECTION . $suffix] ?? '');
        if ($identity === '' || !hash_equals(hash('sha256', $identity), $stored)) {
            return $encoded;
        }
        $record = $this->shopServers()[$identity]['record'] ?? null;
        $client = $record !== null ? $this->instanceForServer($record)->ownClient() : null;
        foreach ($client !== null ? $users : [] as $user) {
            if (!str_starts_with($identity, strtolower($user['type']) . '|')) {
                continue;
            }
            if (($remote = $client->rememberedUserId($user['id'])) !== null) {
                $encoded .= ($encoded === '' ? '' : ',') . $user['id'] . ':' . rawurlencode($remote);
            }
        }

        return $encoded;
    }

    /** Direct media accounts on active grants, identified by connection and provider user ID. */
    private function nativePlaybackAccounts(iterable $services, array $types): iterable
    {
        foreach ($services as $service) {
            if ($service->status !== 'active') {
                continue;
            }
            $properties = ExtensionHelper::getServiceProperties($service);
            foreach ($properties as $key => $value) {
                if ($key !== self::PROP_USERS && !str_starts_with((string) $key, self::PROP_USERS . ':')) {
                    continue;
                }
                $users = array_filter($this->parseUsers((string) $value), fn ($user) => in_array(strtolower($user['type']), $types, true));
                if (!$users) {
                    continue;
                }
                $suffix = substr((string) $key, strlen(self::PROP_USERS));
                [$identity] = $this->grantServer($service, $suffix, $properties);
                $stored = (string) ($properties[self::PROP_SERVER_CONNECTION . $suffix] ?? '');
                if ($identity === '' || ($stored !== '' && !hash_equals($stored, hash('sha256', $identity)))) {
                    continue;
                }
                $type = strstr($identity, '|', true);
                if (!in_array($type, $types, true) || ($type === 'emby' && $stored === '')) {
                    continue;
                }
                $record = $this->shopServers()[$identity]['record'] ?? null;
                $client = $record !== null ? $this->instanceForServer($record)->ownClient() : null;
                if ($client === null) {
                    continue;
                }
                $label = trim((string) ($properties[self::PROP_SERVER_LABEL . $suffix] ?? '')) ?: OwnClient::TYPES[$type];
                foreach ($users as $user) {
                    if (strtolower($user['type']) === $type) {
                        yield [$identity, $record, $label, (int) $user['id'], $client];
                    }
                }
            }
        }
    }

    private ?array $playServers = null;

    /**
     * The shop's media servers in Tracearr, by the ID Tracearr gave them:
     * connection => [id, name there now]. Chosen on the server in Paywarr, or
     * found once by the name and kept, so a later new name on either side
     * changes nothing.
     */
    private function playServers(): array
    {
        if ($this->playServers !== null) {
            return $this->playServers;
        }
        if ($this->playSourceKind() !== 'tracearr') {
            return $this->playServers = [];
        }
        $kept = (array) self::storeGet('play_servers', []);
        $watched = $this->watchedServers();
        $this->playServers = self::linkServers($this->shopServers(), $watched, $kept);
        // One that is missing or contradicts itself stays kept, so no other server is given its ID by name.
        $keep = $this->playServers + array_filter(array_intersect_key($kept, $this->shopServers()), fn ($link) => !in_array($link['id'], array_column($this->playServers, 'id'), true));
        if ($watched !== null && $keep != $kept) {
            self::storePut('play_servers', $keep);
        }

        return $this->playServers;
    }

    /** Tracearr's servers as [id, type, name], kept 5 minutes; null when it does not answer, asked again after one. */
    private function watchedServers(): ?array
    {
        $rows = $this->playSourceServers();

        return $rows === null ? null : array_values(array_filter(array_map(fn ($row) => empty($row['historical']) && (string) ($row['server_id'] ?? '') !== ''
            ? ['id' => (string) $row['server_id'], 'type' => strtolower((string) ($row['server_type'] ?? '')), 'name' => strtolower(trim((string) ($row['server_name'] ?? '')))] : null, $rows)));
    }

    private function playSourceServers(): ?array
    {
        $rows = Cache::get('paywarr:catalog-tracearr-servers');
        if ($rows === null) {
            try {
                $rows = $this->playSource()?->servers() ?? [];
            } catch (Throwable $e) {
                $rows = false;
            }
            Cache::put('paywarr:catalog-tracearr-servers', $rows, $rows === false ? 60 : 300);
        }

        return $rows === false ? null : $rows;
    }

    /**
     * Which server in Tracearr is which in Paywarr. What the admin chose
     * comes first, then what was found before, then a name only one server
     * has on both sides. Whatever contradicts itself links nothing: two on
     * one ID, or a kept one that by now has the name of another server.
     *
     * @param  array  $shop  shopServers()
     * @param  ?array  $watched  watchedServers(); null = Tracearr did not answer, and what was found before holds
     * @param  array  $kept  connection => [id, name]
     */
    public static function linkServers(array $shop, ?array $watched, array $kept): array
    {
        $links = [];
        foreach ($shop as $identity => $server) {
            $chosen = array_values(array_unique($server['chosen'] ?? []));
            $mine = fn (string $id) => $watched === null ? ['id' => $id, 'name' => ($kept[$identity]['id'] ?? null) === $id ? (string) $kept[$identity]['name'] : '']
                : (array_values(array_filter($watched, fn ($one) => $one['id'] === $id && $one['type'] === $server['type']))[0] ?? null);
            if ($chosen !== []) {
                $links[$identity] = count($chosen) === 1 ? $mine($chosen[0]) : null;

                continue;
            }
            $others = array_merge([], ...array_column(array_diff_key($shop, [$identity => 1]), 'names'));
            if (isset($kept[$identity]['id'])) {
                $link = $mine((string) $kept[$identity]['id']);
                if ($link !== null) {
                    $links[$identity] = in_array($link['name'], array_diff($others, $server['names']), true) ? null : $link;

                    continue;
                }
            }
            $names = array_diff($server['names'], $others);
            $taken = array_column(array_intersect_key(array_diff_key($kept, [$identity => 1]), $shop), 'id');
            $same = array_values(array_filter($watched ?? [], fn ($one) => $one['type'] === $server['type'] && in_array($one['name'], $names, true) && !in_array($one['id'], $taken, true)));
            $links[$identity] = count($same) === 1 ? $same[0] : null;
        }
        $links = array_filter($links);
        $chosen = array_filter($links, fn ($identity) => !empty($shop[$identity]['chosen']), ARRAY_FILTER_USE_KEY);
        $times = fn (string $id, array $of) => count(array_keys(array_column($of, 'id'), $id, true));
        $links = array_filter($links, fn ($link, $identity) => $times($link['id'], isset($chosen[$identity]) ? $chosen : $links) === 1, ARRAY_FILTER_USE_BOTH);

        // A name two servers have in Tracearr says nothing about a play without an ID.
        $named = array_count_values(array_map(fn ($one) => $one['type'] . '|' . $one['name'], $watched ?? []));

        return array_map(fn ($link) => ['id' => $link['id'], 'name' => ($named[($link['type'] ?? '') . '|' . $link['name']] ?? 1) === 1 ? $link['name'] : ''], $links);
    }

    /** For the choice on a server: Tracearr's servers of its type. */
    private function playServerOptions(string $type): array
    {
        // A shop adding its first server has no settings yet, and asking for one fails.
        if (self::globalSettings() === null) {
            return [];
        }

        return array_values(array_map(fn ($one) => ['value' => $one['id'], 'label' => $one['name']], array_filter($this->playSourceKind() === 'tracearr'
            ? array_map(fn ($row) => ['id' => (string) ($row['server_id'] ?? ''), 'type' => strtolower((string) ($row['server_type'] ?? '')), 'name' => (string) ($row['server_name'] ?? '')],
                array_filter($this->playSourceServers() ?? [], fn ($row) => empty($row['historical']))) : [], fn ($one) => $one['id'] !== '' && $one['type'] === $type)));
    }

    private ?array $shopServers = null;

    /** The shop's media servers, each once however many Paywarr servers connect to it: connection => [type, names, chosen: its ID in Tracearr, record: a Paywarr server]. */
    private function shopServers(): array
    {
        if ($this->shopServers === null) {
            $this->shopServers = [];
            foreach ($this->additionalServerRecords() as $server) {
                $settings = self::serverSettings($server);
                if (($type = self::serverType($settings)) !== '') {
                    $identity = (new static($settings))->connectionIdentity();
                    $this->shopServers[$identity]['type'] = $type;
                    $this->shopServers[$identity]['record'] ??= (int) $server->id;
                    $this->shopServers[$identity]['names'][] = strtolower(trim((string) $server->name));
                    $chosen = trim((string) ($settings['play_server'] ?? ''));
                    $this->shopServers[$identity]['chosen'] = array_merge($this->shopServers[$identity]['chosen'] ?? [], $chosen !== '' ? [$chosen] : []);
                }
            }
        }

        return $this->shopServers;
    }

    /**
     * For the admin: media servers that are not linked to one in Tracearr. Their customers see
     * nothing of what they watched, as the server is what proves whose it is.
     *
     * @return string[]
     */
    private function unlinkedServers(): array
    {
        $watched = $this->playSourceKind() === 'tracearr' ? $this->watchedServers() ?? [] : []; // Tracearr being down is reported elsewhere.
        $links = $this->playServers();
        $problems = [];
        foreach ($this->shopServers() as $identity => $server) {
            $theirs = array_filter($watched, fn ($one) => $one['type'] === $server['type']);
            if ($theirs && !isset($links[$identity])) {
                $problems[] = 'It is not certain which ' . ucfirst($server['type']) . ' server in Tracearr is "' . $server['names'][0] . '" (Tracearr has: ' . implode(', ', array_column($theirs, 'name'))
                    . '). Choose it on the server in Paywarr, under Connection, or its customers don\'t see what they watched.';
            }
        }

        return $problems;
    }

    /** The names of the Silo server at this address; null when the shop has no other Silo, so every Silo account is on it. */
    public function siloNames(string $url): ?array
    {
        $silos = array_filter($this->shopServers(), fn ($server) => $server['type'] === 'silo');
        $identity = 'silo|' . strtolower(rtrim(trim($url), '/'));
        if (count($silos) < 2) {
            return null;
        }
        $name = $this->playServers()[$identity]['name'] ?? null;

        return $name === null ? ($silos[$identity]['names'] ?? []) : ($name === '' ? [] : [$name]);
    }

    /**
     * The Silo servers with a key, for what is asked of Silo itself. 'names': what an account's server is called when it is
     * this one. 'watched': Tracearr has its plays (or may have them), so adding them up here too would count them twice.
     * 'linked': it is certain which one in Tracearr it is.
     *
     * @return array<int, array{name: string, url: string, key: string, names: string[], watched: bool, linked: bool}> by the server's number
     */
    public function silos(): array
    {
        $silos = $seen = [];
        $servers = [];
        foreach ($this->additionalServerRecords() as $server) {
            $servers[] = [$server, self::serverSettings($server)];
        }
        // Before anything else is read: a shop without a Paywarr server has no settings to read it from.
        $servers = array_filter($servers, fn (array $one) => self::serverType($one[1]) === 'silo');
        if ($servers === []) {
            return [];
        }
        $links = $this->playServers();
        $theirs = array_filter($this->playSourceKind() === 'tracearr' ? $this->watchedServers() ?? [] : [], fn ($one) => $one['type'] === 'silo');
        $loose = array_diff(array_column($theirs, 'id'), array_column($links, 'id')) !== [];
        foreach ($servers as [$server, $settings]) {
            [$url, $key] = [trim((string) ($settings['host'] ?? '')), trim((string) ($settings['api_key'] ?? ''))];
            if ($url === '' || $key === '') {
                continue;
            }
            $identity = (new static($settings))->connectionIdentity();
            if (isset($seen[$identity])) {
                continue;
            }
            $seen[$identity] = true;
            $silos[(int) $server->id] = ['name' => (string) $server->name, 'url' => $url, 'key' => $key, 'names' => $this->siloNames($url) ?? ($this->shopServers()[$identity]['names'] ?? []),
                'watched' => isset($links[$identity]) || $loose, 'linked' => isset($links[$identity])];
        }
        ksort($silos);

        return $silos;
    }

    private static function ownsDeviceRow(array $accounts, array $row, string $username): bool
    {
        $type = strtolower((string) ($row['server_type'] ?? ''));
        if ($type === '' || !empty($row['account_unmapped'])) {
            return false;
        }
        $remote = TracearrClient::accountId((string) ($row['external_user_id'] ?? ''));
        $server = (string) ($row['server_id'] ?? '');
        if ($remote !== '' && $server !== '' && isset($accounts['@' . $type . '|' . $remote]['#' . $server])) {
            return true;
        }

        $servers = $accounts[$type . '|' . strtolower($username)] ?? [];
        if ($username === '' || $servers === true) {
            return $username !== '';
        }
        foreach (array_intersect_key($servers, array_flip(self::rowMarks($row))) as $expected) {
            if ($remote === '' || $expected === true || $expected === $remote) {
                return true;
            }
        }

        return false;
    }

    /** deviceAccounts() of many customers: "type|username" => [server => user ID], or the user ID where the name is enough. */
    private function playOwners(iterable $services): array
    {
        $owners = [];
        foreach ($services as $service) {
            foreach ($this->deviceAccounts([$service]) as $account => $servers) {
                if ($servers === true) {
                    $owners[$account] = (int) $service->user_id;

                    continue;
                }
                foreach (array_keys($servers) as $server) {
                    $owners[$account][$server] = (int) $service->user_id;
                }
            }
        }

        return $owners;
    }

    /** Whose play this is, or null when that is not certain. */
    private static function playOwner(array $owners, array $play): ?int
    {
        $owner = $owners[strtolower((string) ($play['server_type'] ?? '')) . '|' . strtolower((string) ($play['user']['username'] ?? $play['username'] ?? ''))] ?? null;

        return is_array($owner) ? (array_values(array_intersect_key($owner, array_flip(self::rowMarks($play))))[0] ?? null) : $owner;
    }

    /** Streams now on these accounts. */
    public static function streamsFor(array $streams, array $accounts): array
    {
        return array_values(array_filter($streams, fn ($s) => self::ownsDeviceRow($accounts, $s, (string) ($s['username'] ?? ''))));
    }

    /** Devices in the plays of these accounts: [device, player, platform, server, last, plays], newest first. */
    public static function devicesFrom(array $history, array $accounts): array
    {
        $devices = [];
        foreach ($history as $row) {
            if (!self::ownsDeviceRow($accounts, $row, (string) ($row['user']['username'] ?? ''))) {
                continue;
            }
            $device = trim((string) ($row['device'] ?? '')) ?: trim((string) ($row['platform'] ?? '')) ?: '?';
            $player = trim((string) ($row['player'] ?? ''));
            $key = strtolower($device . '|' . $player);
            $at = strtotime((string) ($row['started_at'] ?? '')) ?: 0;
            $devices[$key] ??= ['device' => $device, 'player' => $player, 'platform' => (string) ($row['platform'] ?? ''), 'server' => ucfirst((string) ($row['server_type'] ?? '')), 'last' => 0, 'plays' => 0, 'profiles' => []];
            $devices[$key]['plays']++;
            $profile = $row['profile'] ?? '';
            $profile = trim((string) (is_array($profile) ? ($profile['name'] ?? '') : $profile));
            if ($profile !== '') {
                $devices[$key]['profiles'][$profile] = true;
            }
            $devices[$key]['last'] = max($devices[$key]['last'], $at);
        }
        usort($devices, fn ($a, $b) => $b['last'] <=> $a['last']);

        return $devices;
    }

    /** GET and POST /paywarr/devices */
    public function devicesPage()
    {
        $user = Auth::user();
        $services = $this->deviceServices($user);
        $accounts = $this->deviceAccounts($services);
        $source = $this->playSource();
        $notice = $error = '';
        $streams = [];
        $streamsUnavailable = false;
        if ($source && $accounts) {
            try {
                $streams = self::streamsFor(($source instanceof TracearrClient || $source instanceof PlaySources) ? $source->customerStreams() : $source->streams(), $accounts);
            } catch (Throwable $e) {
                $streamsUnavailable = true;
                Log::info('Paywarr: customer streams could not be checked.');
            }
        }

        if (request()->isMethod('post')) {
            $key = 'wizarr-devices:' . $user->id;
            if (class_exists(RateLimiter::class) && RateLimiter::tooManyAttempts($key, 6)) {
                $error = self::t('That was a few times now. Please try again in an hour.');
            } else {
                if (class_exists(RateLimiter::class)) {
                    RateLimiter::hit($key, 3600);
                }
                if (($stop = (string) request()->input('stop')) !== '' && $source) {
                    if (in_array($stop, array_column($streams, 'id'), true)) {
                        try {
                            $source->terminate($stop, self::t('Stopped from your account.'));
                            $streams = array_values(array_filter($streams, fn ($s) => $s['id'] !== $stop));
                            $notice = self::t('Stopped.');
                            self::logAdmin($user, null, 'Stopped a stream from My devices', 'customer');
                        } catch (Throwable $e) {
                            $error = self::t('It could not be stopped right now. Please try again in a moment.');
                        }
                    }
                } elseif (($id = (int) request()->input('password')) > 0) {
                    $service = array_values(array_filter($services, fn ($s) => (int) $s->id === $id))[0] ?? null;
                    try {
                        $links = $service ? $this->forServiceServer($service)->adminPasswordReset($service, false) : [];
                        if ($links) {
                            self::logAdmin($user, (int) $service->id, 'Asked for a new password from My devices', 'customer');

                            return redirect()->away((string) array_values($links)[0]);
                        }
                    } catch (Throwable $e) {
                        $error = self::t('A new password can\'t be made here for this user. On Plex, the password is your own Plex account\'s.');
                    }
                }
            }
        }

        $devices = [];
        if ($source && $accounts) {
            try {
                $devices = self::devicesFrom($this->recentPlays(), $accounts);
            } catch (Throwable $e) {
                Log::info('Paywarr: devices for user ' . $user->id . ' not read: ' . $e->getMessage());
            }
        }

        $native = $this->customerNativePlayback($services, $streams, $source);
        array_push($streams, ...$native['rows']);

        return CustomerPage::show('devices', self::t('My devices'), ['streams' => $streams, 'devices' => $devices, 'services' => $services,
            'available' => ($source !== null && $accounts !== []) || $native['checked'], 'unavailable' => $streamsUnavailable || $native['missing'] !== [], 'notice' => $notice, 'error' => $error]);
    }
}
