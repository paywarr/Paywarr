<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * The services a shop works with beside its media servers (Seerr, Sonarr, Radarr, Tracearr, Tautulli, Discord, another
 * extension's own), and every connection to each: a Sonarr for 1080p and a Sonarr for 4K.
 *
 * The first connection of a type keeps the settings it always had (sonarr_url), so an existing shop needs no migration
 * and an older Paywarr still reads them. More are numbered (sonarr2_url), as Seerr 2 and 3 always were. Names, extra
 * connections and whether one is turned off are kept beside the settings. Turned off, a connection's settings are not
 * in Paywarr::globalSettings(), so everything that reads them sees a service that is not set up.
 */
final class Connections
{
    /** Another extension adds its types by listening to this and returning a list in the shape of own(). */
    public const EVENT = 'paywarr.connection-types';

    public const NEW_ADDRESS = 'The address is new. Enter the key for it too.';

    private const STORE = 'connections';

    private const HEALTH = 'connection-health';

    /** Beside the settings, so an older Paywarr that saves a connection does not meet it. */
    private const ABOUT = 'connection-about';

    private static ?array $kept = null;

    /**
     * several: more than one makes sense; keys: the settings, by the name of the first connection's; needs: what must be
     * filled in; start: what the first step asks for, the needs unless said; more: what only a few shops need; test: tries the values and says what it found, or throws. Its answer: text, and options for the
     * fields that can be chosen instead of typed; version, and can (ability => whether this one has it), only what the test saw. watch: a source of watch data, of which one kind is read.
     */
    private static function own(): array
    {
        return [
            'seerr' => ['name' => 'Seerr', 'icon' => 'ri-movie-2-line', 'group' => 'requests', 'several' => true, 'about' => 'Title requests, with a limit per subscription.',
                'keys' => ['seerr_url', 'seerr_api_key', 'seerr_public_url'], 'needs' => ['seerr_url', 'seerr_api_key'],
                'test' => function (array $v): array {
                    $seerr = new SeerrClient($v['seerr_url'], $v['seerr_api_key'], 8);
                    $version = $seerr->version();
                    $type = $seerr->mediaServerType(); // Needs the owner's key.
                    if ($type === null) {
                        throw new SeerrException('Seerr answers, but no media server is connected to it. Finish the setup in Seerr first.');
                    }

                    return ['text' => 'Seerr :version answers, for :server.', 'with' => ['version' => $version, 'server' => ucfirst($type)], 'serves' => $type, 'version' => $version];
                }],
            'sonarr' => ['name' => 'Sonarr', 'icon' => 'ri-tv-2-line', 'group' => 'requests', 'several' => true, 'about' => 'Series on their way, and episode requests.',
                'keys' => ['sonarr_url', 'sonarr_api_key'], 'needs' => ['sonarr_url', 'sonarr_api_key'],
                'test' => fn (array $v): array => self::arr('Sonarr', $v['sonarr_url'], $v['sonarr_api_key'])],
            'radarr' => ['name' => 'Radarr', 'icon' => 'ri-film-line', 'group' => 'requests', 'several' => true, 'about' => 'Films on their way, and film requests.',
                'keys' => ['radarr_url', 'radarr_api_key', 'radarr_request_root', 'radarr_request_profile'], 'needs' => ['radarr_url', 'radarr_api_key'],
                'test' => function (array $v): array {
                    $answer = self::arr('Radarr', $v['radarr_url'], $v['radarr_api_key']);
                    $client = new ArrClient($v['radarr_url'], $v['radarr_api_key'], 8);

                    return $answer + ['options' => ['radarr_request_root' => $client->rootFolders(), 'radarr_request_profile' => array_column($client->configuration('profile'), 'name', 'id')]];
                }],
            'lidarr' => ['name' => 'Lidarr', 'icon' => 'ri-music-2-line', 'group' => 'requests', 'several' => true, 'about' => 'Music downloads and storage, under Media operations.',
                'keys' => ['lidarr_url', 'lidarr_api_key'], 'needs' => ['lidarr_url', 'lidarr_api_key'],
                'test' => fn (array $v): array => self::arr('Lidarr', $v['lidarr_url'], $v['lidarr_api_key'], 'v1')],
            'prowlarr' => ['name' => 'Prowlarr', 'icon' => 'ri-compass-3-line', 'group' => 'requests', 'several' => true, 'about' => 'Which indexers work, under Media operations.',
                'keys' => ['prowlarr_url', 'prowlarr_api_key'], 'needs' => ['prowlarr_url', 'prowlarr_api_key'],
                'test' => fn (array $v): array => self::arr('Prowlarr', $v['prowlarr_url'], $v['prowlarr_api_key'], 'v1')],
            'bazarr' => ['name' => 'Bazarr', 'icon' => 'ri-closed-captioning-line', 'group' => 'requests', 'several' => true, 'about' => 'Missing subtitles and their providers, under Media operations.',
                'keys' => ['bazarr_url', 'bazarr_api_key'], 'needs' => ['bazarr_url', 'bazarr_api_key'],
                'test' => fn (array $v): array => self::tool('bazarr', $v)],
            'uptimekuma' => ['name' => 'Uptime Kuma', 'icon' => 'ri-heart-pulse-line', 'group' => 'watching', 'several' => true, 'about' => 'Which of your monitors are down, under Media operations.',
                'keys' => ['uptimekuma_url', 'uptimekuma_api_key'], 'needs' => ['uptimekuma_url', 'uptimekuma_api_key'],
                'test' => fn (array $v): array => self::tool('uptimekuma', $v)],
            'tracearr' => ['name' => 'Tracearr', 'icon' => 'ri-radar-line', 'group' => 'watching', 'several' => true, 'watch' => true, 'about' => 'Playback, stream limits and sharing rules for every media server.',
                'keys' => ['tracearr_url', 'tracearr_api_key'], 'needs' => ['tracearr_url', 'tracearr_api_key'],
                'test' => fn (array $v): array => self::watched(new TracearrClient($v['tracearr_url'], $v['tracearr_api_key'], 8))],
            'tautulli' => ['name' => 'Tautulli', 'icon' => 'ri-history-line', 'group' => 'watching', 'several' => true, 'watch' => true, 'about' => 'Playback history and stream limits for Plex. One Tautulli per Plex server.',
                'keys' => ['tautulli_url', 'tautulli_api_key'], 'needs' => ['tautulli_url', 'tautulli_api_key'],
                'test' => fn (array $v): array => self::watched(new TautulliClient($v['tautulli_url'], $v['tautulli_api_key'], 8))],
            'discord' => ['name' => 'Discord community', 'icon' => 'ri-discord-line', 'group' => 'community', 'several' => false, 'about' => 'Sign-in, roles and announcements for members.',
                'keys' => ['discord_bot_token', 'discord_guild_id', 'discord_client_id', 'discord_client_secret', 'discord_invite_url', 'announce_channel_id', 'discord_public_key'],
                // The bot and the server are only for membership, roles and messages: signing in works without them.
                'needs' => ['discord_client_id', 'discord_client_secret'], 'start' => ['discord_client_id', 'discord_client_secret', 'discord_bot_token'], 'more' => ['discord_public_key'],
                'test' => function (array $v): array {
                    if (trim((string) ($v['discord_bot_token'] ?? '')) === '') {
                        return ['unsure' => true, 'text' => 'Customers can sign in with Discord. It is tried the first time somebody does. Membership, roles and messages also need the bot.'];
                    }
                    $discord = new DiscordClient($v['discord_bot_token'], timeout: 8);
                    $guilds = $discord->guilds();
                    $options = ['discord_guild_id' => $guilds];
                    $guild = (string) ($v['discord_guild_id'] ?? '');
                    if ($guilds === []) {
                        throw new DiscordException('The bot answers, but is in no Discord server yet. Invite it to yours.');
                    }
                    if ($guild === '') {
                        return ['text' => 'The bot answers. Choose your Discord server.', 'options' => $options];
                    }
                    if (!isset($guilds[$guild])) {
                        throw new DiscordException('The bot answers, but is not in this Discord server. Invite it there, or choose another.');
                    }
                    try {
                        $options['announce_channel_id'] = $discord->textChannels($guild);
                    } catch (Throwable) {
                        // The bot may not see the channels: the ID can still be typed.
                    }

                    return ['text' => 'The bot answers and is in :server.', 'with' => ['server' => $guilds[$guild]], 'options' => $options];
                }],
            'plex' => ['name' => 'Plex share audit', 'icon' => 'ri-share-forward-line', 'group' => 'watching', 'several' => false, 'about' => 'Only for a Plex server that is not under Servers: reads who the server is shared with. A Plex media server is read with its own connection.',
                'keys' => ['plex_url', 'plex_token'], 'needs' => ['plex_url', 'plex_token'],
                'test' => function (array $v): array {
                    $info = (new Paywarr([]))->plex($v['plex_url'], $v['plex_token'])->test();

                    return ['text' => 'Plex answers: :server.', 'with' => ['server' => (string) $info['name']]];
                }],
            'alerts' => ['name' => 'Staff alerts', 'icon' => 'ri-alarm-warning-line', 'group' => 'community', 'several' => false, 'about' => 'Tells you in a Discord channel when something needs you.',
                'keys' => ['alert_webhook'], 'needs' => ['alert_webhook'],
                // Discord tells about a webhook without anything being posted. Another service can only be tried with a real message.
                'test' => function (array $v): array {
                    if (!preg_match('~^https://(?:[a-z]+\.)?discord(?:app)?\.com/api/(?:v\d+/)?webhooks/\d+/[\w-]+/?$~i', $v['alert_webhook'])) {
                        return ['unsure' => true, 'text' => 'There is nothing to test here. It is used the next time something happens.'];
                    }
                    try {
                        $status = \Illuminate\Support\Facades\Http::timeout(10)->withoutRedirecting()->get($v['alert_webhook'])->status();
                    } catch (\Illuminate\Http\Client\ConnectionException) {
                        throw new \RuntimeException('Discord cannot be reached from the shop.');
                    }

                    return match (true) {
                        $status === 200 => ['text' => 'Discord knows the webhook.'],
                        in_array($status, [401, 403, 404], true) => throw new \RuntimeException('Discord does not know this webhook any more. Make a new one in the channel.'),
                        default => ['unsure' => true, 'text' => 'Discord did not say whether the webhook works.'],
                    };
                }],
            'heartbeat' => ['name' => 'Uptime monitor', 'icon' => 'ri-pulse-line', 'group' => 'watching', 'several' => false, 'about' => 'Opens an address after every hourly run, so a monitor sees when the shop stops working.',
                'keys' => ['heartbeat_url'], 'needs' => ['heartbeat_url'], 'test' => null],
        ];
    }

    /** @return array<string, array> type => what it is; Paywarr's own are never replaced */
    public static function types(): array
    {
        $types = self::own();
        foreach (array_filter((array) (Event::dispatch(self::EVENT) ?? []), 'is_array') as $more) {
            foreach ($more as $type => $about) {
                if (is_string($type) && preg_match('/^[a-z][a-z-]{1,30}$/', $type) && is_array($about) && ($about['name'] ?? '') !== '' && ($about['fields'] ?? []) !== []) {
                    $about['keys'] = array_column($about['fields'], 'name');
                    $types[$type] ??= $about;
                }
            }
        }

        return array_map(fn (array $about) => $about + ['icon' => 'ri-plug-2-line', 'group' => 'other', 'several' => false, 'watch' => false, 'about' => '', 'needs' => [], 'test' => null, 'more' => [], 'start' => $about['needs'] ?? []], $types);
    }

    /** The settings of a type in Paymenter's format, named as the first connection's. @return array<string, array> */
    public static function fields(string $type): array
    {
        $about = self::types()[$type] ?? null;
        $fields = array_column($about['fields'] ?? (new Paywarr([]))->allConfigFields(), null, 'name');

        return $about === null ? [] : array_replace(array_flip($about['keys']), array_intersect_key($fields, array_flip($about['keys'])));
    }

    /** The setting of connection $n behind the first one's: sonarr_url => sonarr2_url. */
    public static function key(string $type, int $n, string $key): string
    {
        return $n > 1 && str_starts_with($key, $type . '_') ? $type . $n . substr($key, strlen($type)) : $key;
    }

    /** Whether a value is kept encrypted and never sent to a browser. */
    public static function secret(string $type, string $key): bool
    {
        return in_array($key, Paywarr::secretKeys(), true) || !empty(self::fields($type)[$key]['encrypted']);
    }

    /**
     * Every connection there is, also those turned off or not finished. Values are named as the first connection's and
     * hold secrets: take them out before anything goes to a browser.
     *
     * @return array<string, array{id: string, type: string, n: int, name: string, on: bool, ready: bool, values: array<string, string>}>
     */
    public static function all(?string $only = null): array
    {
        $settings = Paywarr::storedSettings() ?? [];
        $kept = self::kept();
        $all = [];
        foreach (self::types() as $type => $about) {
            if ($only !== null && $only !== $type) {
                continue;
            }
            foreach (self::numbers($type, $about) as $n) {
                $more = $kept["$type:$n"] ?? null;
                $values = [];
                foreach ($about['keys'] as $key) {
                    $value = $more['values'][$key] ?? $settings[self::key($type, $n, $key)] ?? '';
                    $value = is_string($value) && str_starts_with($value, 'enc:') ? Paywarr::decryptSetting(substr($value, 4)) : $value;
                    if (is_scalar($value) && trim((string) $value) !== '') {
                        $values[$key] = trim((string) $value);
                    }
                }
                if ($values === [] && $more === null) {
                    continue;
                }
                $all["$type:$n"] = ['id' => "$type:$n", 'type' => $type, 'n' => $n, 'name' => ($more['name'] ?? '') ?: $about['name'] . ($n > 1 ? " $n" : ''),
                    'on' => empty($more['off']), 'ready' => array_diff($about['needs'], array_keys($values)) === [], 'values' => $values];
            }
        }

        return $all;
    }

    /**
     * Typed values, with what is saved for those left empty. A saved key goes only where it always went: somebody who may
     * change the address, but was never shown the key, could otherwise have it sent to a server of their own.
     */
    public static function filled(string $type, array $saved, array $typed): array
    {
        $typed = array_filter($typed, fn ($value) => is_string($value) ? trim($value) !== '' : $value !== null && $value !== []);
        foreach (self::types()[$type]['needs'] as $key) {
            if (preg_match('/(url|host|address)$/', $key) && self::elsewhere($saved[$key] ?? null, $typed[$key] ?? null)) {
                $saved = array_filter($saved, fn (string $name) => !self::secret($type, $name), ARRAY_FILTER_USE_KEY);
            }
        }

        return $typed + $saved;
    }

    /** Whether the typed address is on another machine or port than the saved one. Another path is not. */
    public static function elsewhere(mixed $saved, mixed $typed): bool
    {
        $at = function (mixed $address): string {
            $address = strtolower(trim(is_scalar($address) ? (string) $address : ''));
            $parts = parse_url($address);

            return isset($parts['host']) ? ($parts['scheme'] ?? '') . '://' . $parts['host'] . ':' . ($parts['port'] ?? '') : $address;
        };

        return $at($typed) !== '' && $at($typed) !== $at($saved);
    }

    public static function find(string $id): ?array
    {
        return self::all(strtok($id, ':') ?: '')[$id] ?? null;
    }

    /** The connections of a type that work: turned on and filled in, the default first. */
    public static function working(string $type): array
    {
        $all = array_filter(self::all($type), fn (array $c) => $c['on'] && $c['ready']);
        $first = $type . ':' . (self::kept()['default'][$type] ?? 0);

        return isset($all[$first]) ? [$first => $all[$first]] + $all : $all;
    }

    /** The one used where nothing else is chosen. For watch data: every working one of the kind that is read. */
    public static function isDefault(array $connection): bool
    {
        if (!empty(self::types()[$connection['type']]['watch'])) {
            return $connection['on'] && $connection['ready'] && self::watchKind() === $connection['type'];
        }

        return array_key_first(self::working($connection['type'])) === $connection['id'];
    }

    /** The kind of watch data that is read. */
    public static function watchKind(): string
    {
        return (Paywarr::storedSettings()['play_source'] ?? '') === 'tautulli' ? 'tautulli' : 'tracearr';
    }

    /** The numbers a type can have now: Seerr's three always were there. @return list<int> */
    public static function numbers(string $type, ?array $about = null): array
    {
        $about ??= self::types()[$type] ?? ['several' => false];
        $numbers = $type === 'seerr' ? [1, 2, 3] : [1];
        if ($about['several']) {
            foreach (array_keys(self::kept()) as $id) {
                if (str_starts_with($id, "$type:")) {
                    $numbers[] = (int) substr($id, strlen($type) + 1);
                }
            }
        }
        $numbers = array_unique($numbers);
        sort($numbers);
        $first = (int) (self::kept()['default'][$type] ?? 0);

        return in_array($first, $numbers, true) ? array_values(array_unique([$first, ...$numbers])) : $numbers;
    }

    /** What globalSettings() adds (numbered connections) and leaves out (those turned off). */
    public static function overlay(array $settings): array
    {
        $kept = self::kept();
        unset($kept['default']);
        if ($kept === []) {
            return $settings;
        }
        $types = self::types();
        foreach ($kept as $id => $more) {
            [$type, $n] = explode(':', $id);
            foreach ($types[$type]['keys'] ?? [] as $key) {
                $name = self::key($type, (int) $n, $key);
                $value = $more['values'][$key] ?? null;
                if (!empty($more['off'])) {
                    unset($settings[$name]);
                } elseif ($value !== null && !isset($types[$type]['fields'])) {
                    $settings[$name] = is_string($value) && str_starts_with($value, 'enc:') ? Paywarr::decryptSetting(substr($value, 4)) : $value;
                }
            }
        }

        return $settings;
    }

    /**
     * Makes a connection ($id null) or changes one. An empty secret keeps the saved one; a field left out is not touched.
     *
     * @param  array{name?: string, on?: bool, values?: array<string, mixed>}  $change
     */
    public static function save(string $type, ?string $id, array $change): string
    {
        $about = self::types()[$type] ?? throw new DisplayException('This kind of connection is not known here.');

        return self::changing(function (array $kept) use ($type, $about, $id, $change): array {
            $before = $id === null ? null : (self::find($id) ?? throw new DisplayException('This connection is gone.'));
            $id ??= self::free($type, $about);
            $n = (int) substr($id, strlen($type) + 1);
            $more = $kept[$id] ?? [];
            $settings = [];
            if ($before !== null && array_diff_key($before['values'], self::filled($type, $before['values'], $change['values'] ?? [])) !== []) {
                throw new DisplayException(self::NEW_ADDRESS);
            }
            foreach (array_intersect_key($change['values'] ?? [], array_flip($about['keys'])) as $key => $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                $secret = self::secret($type, $key);
                if ($secret && $value === '') {
                    continue;
                }
                if ($value !== '' && (self::fields($type)[$key]['type'] ?? '') !== 'password' && str_ends_with($key, '_url') && !preg_match('~^https?://[^\s/]~i', $value)) {
                    throw new DisplayException('An address must start with http:// or https://.');
                }
                $name = self::key($type, $n, $key);
                if (in_array($name, Paywarr::globalKeys(), true)) {
                    $settings[$name] = $value;
                } elseif ($value === '') {
                    unset($more['values'][$key]);
                } else {
                    $more['values'][$key] = $secret ? 'enc:' . Paywarr::encryptSetting($value) : $value;
                }
            }
            if (array_key_exists('name', $change)) {
                $more['name'] = mb_substr(trim((string) $change['name']), 0, 60);
            }
            if (array_key_exists('on', $change)) {
                $more['off'] = !$change['on'];
            }
            $kept[$id] = array_filter($more);
            $moved = $before !== null && array_filter($about['needs'], fn (string $key) => preg_match('/(url|host|address)$/', $key) && self::elsewhere($before['values'][$key] ?? null, $change['values'][$key] ?? null)) !== [];
            $name = ($more['name'] ?? '') ?: $about['name'] . ($n > 1 ? " $n" : '');
            foreach (self::all() as $other) {
                if ($other['id'] !== $id && mb_strtolower($other['name']) === mb_strtolower($name)) {
                    throw new DisplayException('Another connection has this name. Choose one that tells them apart.');
                }
            }
            // The first source of watch data is the one that is read, without a second setting to find.
            if ($before === null && !empty($about['watch']) && self::working(self::watchKind()) === []) {
                $settings['play_source'] = $type;
            }
            if ($settings !== []) {
                Paywarr::updateGlobalSettings($settings);
            }

            // Another machine: what the old one could says nothing about it.
            self::note($id, $moved ? ['version' => null, 'can' => [], 'at' => null] : []);

            return [$kept, $id];
        });
    }

    /** A copy, turned off until its address is right. Its key goes along, and never through the browser. */
    public static function copy(string $id, string $name): string
    {
        $source = self::find($id) ?? throw new DisplayException('This connection is gone.');
        if (!self::types()[$source['type']]['several']) {
            throw new DisplayException('There can be only one of these.');
        }

        return self::save($source['type'], null, ['name' => $name, 'on' => false, 'values' => $source['values']]);
    }

    public static function makeDefault(string $id): void
    {
        $connection = self::find($id) ?? throw new DisplayException('This connection is gone.');
        if (!empty(self::types()[$connection['type']]['watch'])) {
            Paywarr::updateGlobalSettings(['play_source' => $connection['type']]);
            Paywarr::forgetConnectionCaches();

            return;
        }
        self::changing(function (array $kept) use ($connection): array {
            $kept['default'][$connection['type']] = $connection['n'];

            return [$kept, $connection['id']];
        });
    }

    /** Deletes a connection nothing depends on. */
    public static function remove(string $id): void
    {
        $connection = self::find($id) ?? throw new DisplayException('This connection is gone.');
        if (self::uses($id) !== []) {
            throw new DisplayException('Something still uses this connection. Move it first, or turn the connection off.');
        }
        self::changing(function (array $kept) use ($connection): array {
            unset($kept[$connection['id']]);
            if (($kept['default'][$connection['type']] ?? null) === $connection['n']) {
                unset($kept['default'][$connection['type']]);
            }
            foreach (self::types()[$connection['type']]['keys'] as $key) {
                Paywarr::forgetGlobalSetting(self::key($connection['type'], $connection['n'], $key));
            }

            return [$kept, $connection['id']];
        });
        $health = Paywarr::storeGet(self::HEALTH, []);
        unset($health[$id]);
        Paywarr::storePut(self::HEALTH, $health);
        self::note($id, null);
    }

    /**
     * What would stop working without a connection.
     *
     * @return list<array{kind: 'server'|'product'|'customers', id: int, name: string, count: int}>
     */
    public static function uses(string $id): array
    {
        [$type, $n] = explode(':', $id) + [1 => '1'];
        $uses = [];
        if ($type === 'seerr') {
            foreach (\App\Models\Server::where('extension', 'Paywarr')->with('settings')->get() as $server) {
                if ((string) (ExtensionHelper::settingsToArray($server->settings)['requests_seerr_instance'] ?? '') === $n) {
                    $uses[] = ['kind' => 'server', 'id' => (int) $server->id, 'name' => (string) $server->name, 'count' => 1];
                }
            }
            // An account without a number was made on the first Seerr, before there were more.
            $accounts = \App\Models\Property::where('model_type', (new \App\Models\Service)->getMorphClass())->where('key', 'like', Paywarr::PROP_SEERR_USER . '%')->get(['model_id', 'key']);
            $numbers = \App\Models\Property::where('model_type', (new \App\Models\Service)->getMorphClass())->where('key', 'like', Paywarr::PROP_SEERR_INSTANCE . '%')->get(['model_id', 'key', 'value'])
                ->mapWithKeys(fn ($p) => [$p->model_id . str_replace(Paywarr::PROP_SEERR_INSTANCE, '', $p->key) => (string) $p->value]);
            $count = $accounts->filter(fn ($p) => ($numbers[$p->model_id . str_replace(Paywarr::PROP_SEERR_USER, '', $p->key)] ?? '1') === $n)->count();
            if ($count > 0) {
                $uses[] = ['kind' => 'customers', 'id' => 0, 'name' => '', 'count' => $count];
            }
        }
        if (in_array($type, ['sonarr', 'radarr'], true)) {
            $chosen = \App\Models\Setting::where('settingable_type', (new \App\Models\Product)->getMorphClass())->where('key', 'requests_' . $type)->where('value', $n)->pluck('settingable_id');
            foreach (\App\Models\Product::whereKey($chosen)->get(['id', 'name']) as $product) {
                $uses[] = ['kind' => 'product', 'id' => (int) $product->id, 'name' => (string) $product->name, 'count' => 1];
            }
        }

        return $uses;
    }

    /**
     * What a connection of this type can be given to: a Seerr to the media servers it belongs to, a Sonarr or Radarr to the
     * products whose requests go to it.
     *
     * @return array{server?: array<int, string>, product?: array<int, string>} ID => name
     */
    public static function places(string $type): array
    {
        if ($type === 'seerr') {
            $servers = \App\Models\Server::where('extension', 'Paywarr')->with('settings')->orderBy('name')->get()
                ->filter(fn ($server) => isset(OwnClient::TYPES[Paywarr::serverType(ExtensionHelper::settingsToArray($server->settings))]));

            return ['server' => $servers->pluck('name', 'id')->all()];
        }
        if (in_array($type, ['sonarr', 'radarr'], true)) {
            $products = \App\Models\Product::whereHas('settings', fn ($q) => $q->where('key', 'direct_arr_requests')->whereIn('value', ['1', 'true']))->orderBy('name')->get(['id', 'name']);

            return ['product' => $products->pluck('name', 'id')->all()];
        }

        return [];
    }

    /** Gives a connection to exactly these servers or products. One it had and is not named goes back to the default. */
    public static function assign(string $id, string $kind, array $records): void
    {
        [$type, $n] = explode(':', $id) + [1 => '1'];
        $key = $type === 'seerr' ? 'requests_seerr_instance' : 'requests_' . $type;
        $model = $kind === 'server' ? \App\Models\Server::class : \App\Models\Product::class;
        $has = array_column(array_filter(self::uses($id), fn (array $use) => $use['kind'] === $kind), 'id');
        $wanted = array_map('intval', array_intersect($records, array_keys(self::places($type)[$kind] ?? [])));
        foreach ($model::whereKey([...array_diff($wanted, $has), ...array_diff($has, $wanted)])->get() as $record) {
            $record->settings()->updateOrCreate(['key' => $key], ['type' => 'string', 'value' => in_array((int) $record->getKey(), $wanted, true) ? $n : null]);
        }
    }

    /**
     * Tries a connection with these values. Nothing is saved.
     *
     * @return array{ok: bool, text: string, with: array<string, string>, options: array<string, array<string, string>>, serves: ?string, unsure?: bool} unsure: nothing was learned, so it counts as unknown
     */
    public static function test(string $type, array $values): array
    {
        $about = self::types()[$type] ?? null;
        $answer = ['ok' => false, 'text' => '', 'with' => [], 'options' => [], 'serves' => null];
        if (($about['test'] ?? null) === null) {
            return ['text' => 'There is nothing to test here. It is used the next time something happens.', 'ok' => true, 'unsure' => true] + $answer;
        }
        // Discord finds the server and the channel itself once the bot answers.
        if (array_filter(array_intersect($about['start'], $about['needs']), fn (string $key) => trim((string) ($values[$key] ?? '')) === '') !== []) {
            return ['text' => 'Fill in the address and the key first.'] + $answer;
        }
        try {
            return ['ok' => true] + (array) ($about['test'])(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : $v, $values)) + $answer;
        } catch (WizarrException|SeerrException|DiscordException|\RuntimeException $e) {
            // The Arr programs share a client that does not know which of them it talks to.
            $plain = !in_array($type, ['sonarr', 'radarr', 'lidarr', ...array_keys(MediaTools::TYPES)], true) ? null : match (true) {
                str_starts_with($e->getMessage(), 'Could not reach ') => ':name cannot be reached. Check the address, and that it is running.',
                in_array($e->getCode(), [401, 403], true) => ':name refuses the key. Check that all of it was copied.',
                $e->getCode() > 0 => ':name answered with an error (:status). Check the address.',
                default => null,
            };

            return ['text' => $plain ?? $e->getMessage(), 'with' => ['name' => $about['name'], 'status' => (string) $e->getCode()]] + $answer;
        } catch (Throwable $e) {
            report($e);

            return ['text' => 'The test could not finish. The details are in the error log.', 'unsure' => true] + $answer;
        }
    }

    /** Tries a saved connection and remembers the answer. */
    public static function check(string $id): array
    {
        $connection = self::find($id) ?? throw new DisplayException('This connection is gone.');
        $answer = self::test($connection['type'], $connection['values']);
        if (self::types()[$connection['type']]['test'] !== null) {
            self::remember($id, $answer);
        }

        return $answer;
    }

    public static function remember(string $id, array $answer): void
    {
        Paywarr::storePut(self::HEALTH, [$id => ['ok' => $answer['ok'], 'unsure' => !empty($answer['unsure']), 'text' => $answer['text'], 'with' => $answer['with'], 'playback' => $answer['playback'] ?? null, 'look' => !empty($answer['look']), 'of' => $answer['of'] ?? null, 'at' => time()]] + Paywarr::storeGet(self::HEALTH, []));
        Admin\Standing::forget();
        // No answer says nothing about what it can: the last that is known stays.
        if ($answer['ok'] && isset(self::types()[strtok($id, ':')])) {
            self::note($id, ['version' => ($answer['version'] ?? '') ?: null, 'can' => array_filter((array) ($answer['can'] ?? []), 'is_bool'), 'at' => time()]);
        }
    }

    /**
     * What is known of a connection itself. uid: never used again, unlike its number, so what is kept about it cannot
     * end up at another connection. version and can: from the last test that was answered, at that time.
     *
     * @return array{uid: ?string, version: ?string, can: array<string, bool>, at: ?int}
     */
    public static function about(string $id): array
    {
        return (Paywarr::storeGet(self::ABOUT, [])[$id] ?? []) + ['uid' => null, 'version' => null, 'can' => [], 'at' => null];
    }

    /** Whether this connection has an ability; null: not known, which is not "no". */
    public static function can(string $id, string $ability): ?bool
    {
        return self::about($id)['can'][$ability] ?? null;
    }

    private static function note(string $id, ?array $facts): void
    {
        Cache::lock('paywarr:connections:about', 10)->block(5, function () use ($id, $facts): void {
            $about = Paywarr::storeGet(self::ABOUT, []);
            $before = $about[$id] ?? [];
            $about[$id] = $facts === null ? null : $facts + $before + ['uid' => bin2hex(random_bytes(8))];
            if ($about[$id] !== $before) {
                Paywarr::storePut(self::ABOUT, array_filter($about));
            }
        });
    }

    /** The last answer of each connection. @return array<string, array{ok: bool, text: string, with: array, at: int}> */
    public static function health(): array
    {
        return Paywarr::storeGet(self::HEALTH, []);
    }

    /** The last answer, or null where it is too old to say how it is now. */
    public static function fresh(string $id): ?array
    {
        $answer = self::health()[$id] ?? null;

        return $answer !== null && time() - $answer['at'] <= Admin\Standing::OLD ? $answer : null;
    }

    /** Every hour, beside the other checks: each connection that is on is asked once. */
    public static function checkAll(): void
    {
        foreach (self::all() as $id => $connection) {
            if ($connection['on'] && $connection['ready']) {
                self::check($id);
            }
            if (self::about($id)['uid'] === null) {
                self::note($id, []); // From before connections had one, or without a test.
            }
        }
    }

    public static function forget(): void
    {
        self::$kept = null;
    }

    private static function kept(): array
    {
        return self::$kept ??= (array) Paywarr::storeGet(self::STORE, []);
    }

    /** One change at a time: two staff members saving together keep both. */
    private static function changing(callable $change): string
    {
        return Cache::lock('paywarr:connections', 20)->block(10, function () use ($change): string {
            Paywarr::forgetGlobalSettings();
            [$kept, $id] = $change(self::kept());
            Paywarr::storePut(self::STORE, array_filter($kept, fn ($more, $key) => $more !== [] || $key !== 'default', ARRAY_FILTER_USE_BOTH));
            Paywarr::forgetGlobalSettings();
            Paywarr::forgetConnectionCaches();

            return $id;
        });
    }

    private static function free(string $type, array $about): string
    {
        $taken = self::all($type);
        for ($n = 1; isset($taken["$type:$n"]); $n++);
        if ($n > 1 && !$about['several']) {
            throw new DisplayException('There can be only one of these.');
        }

        return "$type:$n";
    }

    private static function tool(string $type, array $values): array
    {
        $answer = MediaTools::read($type, $values[$type . '_url'], $values[$type . '_api_key'], 8);

        return ['text' => $answer['version'] === '' ? ':name answers.' : ':name :version answers.', 'with' => ['name' => MediaTools::TYPES[$type], 'version' => $answer['version']], 'version' => $answer['version']];
    }

    private static function arr(string $name, string $url, string $key, string $api = 'v3'): array
    {
        $status = (new ArrClient($url, $key, 8, $api))->status();
        // Sonarr and Radarr answer the same questions: the wrong one would only fail much later.
        if (($status['appName'] ?? $name) !== $name) {
            throw new \RuntimeException(match ($status['appName']) {
                'Sonarr' => 'This is Sonarr, not Radarr. Check the address.',
                'Radarr' => 'This is Radarr, not Sonarr. Check the address.',
                default => 'Another program answers at this address, not :name. Check the address.',
            });
        }

        return ['text' => ':name :version answers.', 'with' => ['name' => $name, 'version' => (string) ($status['version'] ?? '')], 'version' => (string) ($status['version'] ?? '')];
    }

    private static function watched(PlaySource $source): array
    {
        if ($source instanceof TautulliClient) {
            $source->check(); // its servers() names a server whatever the answer
        }
        $servers = array_column($source->servers(), 'server_name');
        if ($servers === []) {
            throw new \RuntimeException($source->name() . ' answers, but watches no media server yet. Add one there first.');
        }

        if ($source instanceof TracearrClient) {
            $playback = self::tracearrPlaybackCheck($source) + ((new Paywarr([]))->tracearrLinkStatus($source) ?? []);
        }
        $exposed = $source instanceof TautulliClient && !$source->keyInHeader();

        return ['text' => $exposed ? ':name answers and watches :servers. It takes its key only in the address, where a proxy in between can log it: update it to 2.18 or newer.' : ':name answers and watches :servers.',
            'with' => ['name' => $source->name(), 'servers' => implode(', ', $servers)], 'playback' => $playback ?? null, 'can' => array_filter([
            'streams' => $source instanceof TracearrClient ? ($playback['state'] ?? null) === 'ready' : self::allowed(fn () => $source->streams()),
            'history' => self::allowed(fn () => $source->history(time() - 86400, 1)),
            'libraries' => self::allowed(fn () => $source->libraries()),
            // Tautulli has no sharing rules at all, and its client says so with an empty list.
            'rules' => $source instanceof TracearrClient ? self::allowed(fn () => $source->violations(time() - 86400, 1)) : false,
        ], 'is_bool')];
    }

    /** An aggregate sample only. Customer names and credentials are never kept. */
    private static function tracearrPlaybackCheck(TracearrClient $source): array
    {
        $at = time();
        try {
            $streams = $source->customerStreams(checkDirectory: true);
        } catch (WizarrException $e) {
            $state = match ($e->status) {
                401, 403 => 'denied',
                404, 405, 501 => 'unsupported',
                default => 'unavailable',
            };

            return ['state' => $state, 'at' => $at];
        }

        return ['state' => 'ready', 'at' => $at, 'active' => count($streams),
            'unmapped' => count(array_filter($streams, fn ($row) => !empty($row['account_unmapped'])))];
    }

    /** true: it answered; false: it refused, or does not know the question; null: nothing was learned. */
    private static function allowed(\Closure $ask): ?bool
    {
        try {
            $ask();

            return true;
        } catch (WizarrException $e) {
            return in_array($e->status, [401, 403, 404, 405, 501], true) ? false : null;
        } catch (Throwable) {
            return null;
        }
    }
}
