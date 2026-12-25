<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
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
        return Service::where('user_id', $user->id)->where('status', 'active')->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['product.server', 'product.settings', 'properties', 'user'])->get()->all();
    }

    /**
     * The customer's accounts, for everything that shows or uses what someone
     * played: "type|username" => the servers Paywarr put that user on. The same
     * name on another server is someone else; without a server's name nothing
     * matches. Tautulli watches one Plex server and leaves its name out of the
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
                $names = $tautulli ? [] : $this->serverNames($service, $suffix, $properties);
                foreach ($this->streamAccounts([$key => $value]) as $account) {
                    if ($tautulli && str_starts_with($account, 'plex|')) {
                        $accounts[$account] = true;
                    }
                    foreach ($names as $name) {
                        $accounts[$account][$name] = true;
                    }
                }
            }
        }

        return $accounts;
    }

    /**
     * What the media server of one grant (":4", or "" for one from before 1.11)
     * is called: the names of the Paywarr servers that connect to it, and the
     * one recorded on the subscription. Lower case. A name two media servers
     * share proves nothing, nor does a bare "Jellyfin" (recorded for a direct
     * connection) when the shop has more of them.
     *
     * @return string[]
     */
    public function serverNames(Service $service, string $suffix, array $properties): array
    {
        $grant = ltrim($suffix, ':');
        $ext = $this->forServiceServer($service);
        $label = strtolower(trim((string) ($properties[self::PROP_SERVER_LABEL . $suffix] ?? '')));
        $additional = (int) $grant > self::ADDITIONAL_SERVER_OFFSET;
        $identity = $ext->connectionIdentity();
        if ($additional) {
            $connection = $ext->additionalConnections()[(int) $grant - self::ADDITIONAL_SERVER_OFFSET] ?? null;
            $identity = $connection !== null ? $connection['ext']->connectionIdentity() : '';
            // The Paywarr server points at another media server by now: only the recorded name is left.
            if (($properties[self::PROP_SERVER_CONNECTION . $suffix] ?? '') !== hash('sha256', $identity)) {
                $identity = '';
            }
        }
        $shop = $this->shopServers();
        $names = $shop[$identity]['names'] ?? [];
        $alone = count(array_filter($shop, fn ($server) => $server['type'] === $label)) < 2;
        if ($label !== '' && ($additional || $alone || !in_array($label, ['plex', 'jellyfin', 'emby', 'silo'], true))) {
            $names[] = $label;
        }
        $others = array_merge(...array_column(array_diff_key($shop, [$identity => 1]), 'names'));

        return array_values(array_unique($identity === '' ? $names : array_diff($names, $others)));
    }

    private ?array $shopServers = null;

    /** The shop's media servers, each once however many Paywarr servers connect to it: connection => [type, names]. */
    private function shopServers(): array
    {
        if ($this->shopServers === null) {
            $this->shopServers = [];
            foreach ($this->additionalServerRecords() as $server) {
                $settings = self::serverSettings($server);
                if (($type = self::serverType($settings)) !== '') {
                    $identity = (new static($settings))->connectionIdentity();
                    $this->shopServers[$identity]['type'] = $type;
                    $this->shopServers[$identity]['names'][] = strtolower(trim((string) $server->name));
                }
            }
        }

        return $this->shopServers;
    }

    /**
     * For the admin: servers Tracearr watches under a name Paywarr doesn't have. Their
     * customers see nothing of what they watched, as the name is what proves whose it is.
     *
     * @return string[]
     */
    private function unmatchedServerNames(): array
    {
        $watched = [];
        try {
            if ($this->playSourceKind() === 'tracearr') {
                foreach ($this->playSource()?->servers() ?? [] as $server) {
                    $watched[strtolower((string) ($server['server_type'] ?? ''))][] = strtolower(trim((string) ($server['server_name'] ?? '')));
                }
            }
        } catch (Throwable $e) {
            return []; // Tracearr being down is reported elsewhere.
        }
        $problems = [];
        foreach ($this->shopServers() as $server) {
            $theirs = $watched[$server['type']] ?? [];
            if ($theirs && !array_intersect($server['names'], $theirs)) {
                $problems[] = 'Tracearr has no ' . ucfirst($server['type']) . ' server called "' . $server['names'][0] . '" (it has: ' . implode(', ', $theirs)
                    . '). Give it the same name in Tracearr and Paywarr, or its customers don\'t see what they watched.';
            }
        }

        return $problems;
    }

    /** The names of the Silo server at this address; null when the shop has no other Silo, so every Silo account is on it. */
    public function siloNames(string $url): ?array
    {
        $silos = array_filter($this->shopServers(), fn ($server) => $server['type'] === 'silo');

        return count($silos) < 2 ? null : ($silos['silo|' . strtolower(rtrim(trim($url), '/'))]['names'] ?? []);
    }

    private static function ownsDeviceRow(array $accounts, array $row, string $username): bool
    {
        $type = strtolower((string) ($row['server_type'] ?? ''));
        $servers = $accounts[$type . '|' . strtolower($username)] ?? [];
        $name = strtolower(trim((string) ($row['server_name'] ?? '')));

        return $type !== '' && $username !== '' && ($servers === true || ($name !== '' && isset($servers[$name])));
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

        return is_array($owner) ? ($owner[strtolower(trim((string) ($play['server_name'] ?? '')))] ?? null) : $owner;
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
            if (trim((string) ($row['profile'] ?? '')) !== '') {
                $devices[$key]['profiles'][trim((string) $row['profile'])] = true;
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
        if ($source && $accounts) {
            try {
                $streams = self::streamsFor($source->streams(), $accounts);
            } catch (Throwable $e) {
                Log::info('Paywarr: streams for user ' . $user->id . ' not read: ' . $e->getMessage());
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

        $e = fn ($v) => e((string) $v);
        $card = fn (string $title, string $body) => '<div class="bg-background-secondary" style="border-radius:1rem;padding:1.1rem 1.3rem;margin-bottom:1rem"><div style="font-weight:700;font-size:1.1rem;margin-bottom:.6rem">' . $e($title) . '</div>' . $body . '</div>';
        $line = 'display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.6rem 0;border-top:1px solid rgba(127,127,127,.2)';

        $now = '';
        foreach ($streams as $s) {
            $title = trim((string) ($s['show_title'] ?? '')) !== '' ? $s['show_title'] . ' · ' . ($s['media_title'] ?? '') : (string) ($s['media_title'] ?? '');
            $now .= '<div style="' . $line . '"><div><div style="font-weight:600">' . $e($title) . '</div><div style="opacity:.7;font-size:.9rem">'
                . $e(trim(($s['device'] ?? '') . ' · ' . ($s['player'] ?? ''), ' ·')) . (trim((string) ($s['profile'] ?? '')) !== '' ? ' · ' . $e(self::t('profile :name', ['name' => $s['profile']])) : '') . ' · ' . $e(self::t('since :time', ['time' => date('H:i', strtotime((string) ($s['started_at'] ?? 'now')))])) . '</div></div>'
                . '<form method="post">' . csrf_field() . '<input type="hidden" name="stop" value="' . $e($s['id']) . '"><button type="submit" class="border border-neutral rounded-lg px-3 py-1">' . $e(self::t('Stop')) . '</button></form></div>';
        }
        $html = $card(self::t('Playing now'), $now !== '' ? $now . '<p style="opacity:.7;font-size:.85rem;margin-top:.6rem">' . $e(self::t('Something you don\'t recognise? Stop it and choose a new password below.')) . '</p>'
            : '<p style="opacity:.8">' . $e($source ? self::t('Nothing is playing on your users right now.') : self::t('This isn\'t available on this server.')) . '</p>');

        $list = '';
        foreach (array_slice($devices, 0, 30) as $d) {
            $list .= '<div style="' . $line . '"><div><div style="font-weight:600">' . $e($d['device']) . '</div><div style="opacity:.7;font-size:.9rem">' . $e(trim($d['player'] . ' · ' . $d['server'], ' ·'))
                . (!empty($d['profiles']) ? ' · ' . $e(self::t('profiles: :list', ['list' => implode(', ', array_keys($d['profiles']))])) : '') . '</div></div>'
                . '<div style="text-align:right;opacity:.8;font-size:.9rem">' . $e(date(self::t('M j, H:i'), $d['last'])) . '<br>' . $e($d['plays'] === 1 ? self::t('1 play') : self::t(':count plays', ['count' => $d['plays']])) . '</div></div>';
        }
        $html .= $card(self::t('Devices, last 30 days'), $list !== '' ? $list : '<p style="opacity:.8">' . $e(self::t('No plays in the last 30 days.')) . '</p>');

        $pw = '';
        foreach ($services as $service) {
            $pw .= '<div style="' . $line . '"><div style="font-weight:600">' . $e($service->product->name ?? '') . '</div><form method="post">' . csrf_field()
                . '<input type="hidden" name="password" value="' . (int) $service->id . '"><button type="submit" class="bg-primary text-white font-semibold rounded-lg px-3 py-1">' . $e(self::t('Choose a new password')) . '</button></form></div>';
        }
        $html .= $card(self::t('Password'), '<p style="opacity:.8;margin-bottom:.4rem">' . $e(self::t('Opens a page where you choose a new password for your user (Jellyfin and Emby). Devices then need to log in again. On Plex, change the password of your Plex account.')) . '</p>'
            . ($pw !== '' ? $pw : '<p style="opacity:.8">' . $e(self::t('No subscription yet.')) . '</p>'));

        return view('layouts.app', ['slot' => new HtmlString($this->pageFrame(self::t('My devices'), $html, $notice, $error)), 'title' => self::t('My devices')]);
    }
}
