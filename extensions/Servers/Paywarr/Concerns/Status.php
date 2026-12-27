<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;
use Throwable;

/**
 * Service status for customers: a media server that goes down (Tracearr says
 * so twice in a row, or a Silo that doesn't answer) becomes a notice by
 * itself, and is posted in the announcements channel, down and up again; and
 * your own notices (planned maintenance), optionally mailed to the
 * customers on those servers. Notices show as a bar on top of the client
 * area for the customers they concern, and on the public /status page.
 * Part of Wizarr (Paywarr).
 */
trait Status
{
    /** Checks in a row before a server counts as down. */
    private const DOWN_AFTER = 2;

    private const GONE_AFTER_SECONDS = 600;

    /** All notices, newest first: id, title, text, kind (outage, maintenance, info), servers (Paymenter server IDs, [] = all), types (media server types), starts, ends, auto, key. */
    public static function notices(): array
    {
        return self::storeGet('status_notices', []);
    }

    private static function saveNotices(array $notices): void
    {
        usort($notices, fn ($a, $b) => $b['starts'] <=> $a['starts']);
        // A month of history is enough.
        $notices = array_values(array_filter($notices, fn ($n) => empty($n['ends']) || $n['ends'] > time() - 30 * 86400));
        self::storePut('status_notices', array_slice($notices, 0, 100));
        Cache::forget('paywarr:status:active');
        Cache::forget('paywarr:status:upcoming');
        Cache::forget('paywarr:maintenance:modes');
    }

    /** The notices in force now. */
    public static function activeNotices(?int $now = null): array
    {
        $now ??= time();

        return array_values(array_filter(self::notices(), fn ($n) => $n['starts'] <= $now && (empty($n['ends']) || $n['ends'] > $now)));
    }

    /**
     * Adds your own notice; posts it in the channel and mails the customers
     * it concerns when asked. Planned maintenance can also have reminders
     * (hours before, and how: see Maintenance) and maintenance mode (the
     * client area and shop closed while it lasts). Returns it.
     */
    public function addNotice(string $title, string $text, string $kind, array $servers, int $starts, ?int $ends, bool $mail = false, bool $discord = false, string $by = '',
        array $remind = [], array $via = [], bool $mode = false, string $schedule = '', ?int $now = null): array
    {
        if (!in_array($kind, ['outage', 'maintenance', 'info'], true)) {
            throw new \InvalidArgumentException('Unknown kind of notice.');
        }
        if ($ends !== null && $ends <= $starts) {
            throw new \InvalidArgumentException('"Until" has to be after "From".');
        }
        $notice = ['id' => bin2hex(random_bytes(6)), 'title' => $title, 'text' => $text, 'kind' => $kind, 'servers' => array_values(array_map('intval', $servers)),
            'types' => [], 'starts' => $starts, 'ends' => $ends, 'auto' => false, 'key' => '', 'by' => $by,
            'remind' => self::cleanRemindHours($remind), 'via' => self::cleanRemindVia($via), 'reminded' => [], 'mode' => $mode && $kind === 'maintenance',
            'schedule' => $schedule, 'created' => $now ?? time()];
        $notices = self::notices();
        $notices[] = $notice;
        self::saveNotices($notices);
        if ($discord) {
            $this->announce('**' . $title . '**' . "\n" . $text . "\n" . $this->statusPageUrl());
        }
        if ($mail) {
            $to = $servers ? array_map(fn ($id) => 'server:' . (int) $id, $servers) : ['all'];
            $sent = [];
            foreach ($to as $target) {
                foreach ($this->broadcastRecipients($target) as $userId => $service) {
                    $sent[$userId] = $service;
                }
            }
            $html = $this->mailLayout($title, $this->paragraphs($text), [self::t('See the status'), $this->statusPageUrl()]);
            foreach ($sent as $service) {
                $this->sendMail((string) $service->user->email, $title, $html, (int) $service->user_id);
            }
        }

        return $notice;
    }

    public function endNotice(string $id, ?int $now = null): void
    {
        $notices = self::notices();
        foreach ($notices as &$notice) {
            if ($notice['id'] === $id && (empty($notice['ends']) || $notice['ends'] > ($now ?? time()))) {
                $notice['ends'] = $now ?? time();
            }
        }
        unset($notice);
        self::saveNotices($notices);
    }

    public function deleteNotice(string $id): void
    {
        self::saveNotices(array_values(array_filter(self::notices(), fn ($n) => $n['id'] !== $id)));
    }

    /**
     * Every minute: Tracearr's media servers and every Silo. A server down
     * twice in a row gets a notice (and a post); up again, the notice ends
     * (and a post). Returns the servers' state: key => name, type, up, since.
     * What the play source calls down but answers Paywarr itself, is up: then
     * it is the play source that lost its connection. $answers: [type, name] => bool, ownAnswers().
     */
    public function monitorStatus(?int $now = null, ?array $tracearrServers = null, ?array $siloUp = null, ?callable $answers = null): array
    {
        $now ??= time();
        $state = self::storeGet('status_servers', []);
        $seen = [];
        $answers ??= $this->ownAnswers(...);
        $silent = false;
        if ($tracearrServers === null && ($source = $this->playSource()) !== null) {
            try {
                $tracearrServers = $source->servers();
            } catch (Throwable $e) {
                $silent = true; // Tracearr itself is away: nothing to say about the servers
            }
        }
        foreach ($tracearrServers ?? [] as $server) {
            if (!empty($server['historical'])) {
                continue;
            }
            $key = 'tracearr:' . $server['server_name'];
            $status = $server['status'] ?? '';
            $type = strtolower((string) ($server['server_type'] ?? ''));
            $doubted = ($status === 'down' || ($status === 'unknown' && empty($state[$key]['up'] ?? true))) && $answers($type, (string) $server['server_name']);
            if ($status === 'unknown' && !$doubted) {
                $silent = true;

                continue;
            }
            $seen[$key] = ['name' => (string) $server['server_name'], 'type' => $type, 'up' => $status !== 'down' || $doubted, 'servers' => [], 'doubted' => $doubted,
                'reason' => mb_substr(trim((string) ($server['reason'] ?? '')), 0, 200)];
        }
        $tracearrSilo = array_filter($tracearrServers ?? [], fn ($s) => strtolower((string) ($s['server_type'] ?? '')) === 'silo');
        if ($siloUp === null && $tracearrSilo) {
            $siloUp = []; // Tracearr watches Silo: its word, not a second check
        }
        if ($siloUp === null) {
            $siloUp = [];
            try {
                foreach (\App\Models\Server::where('extension', 'Paywarr')->with('settings')->get() as $server) {
                    $ext = new static(self::serverSettings($server));
                    if ($ext->isSilo()) {
                        try {
                            $ext->client()->status();
                            $siloUp[$server->id] = [$server->name, true];
                        } catch (Throwable $e) {
                            $siloUp[$server->id] = [$server->name, false];
                        }
                    }
                }
            } catch (Throwable $e) {
                // No servers to read.
            }
        }
        foreach ($siloUp as $id => [$name, $up]) {
            $seen['silo:' . $id] = ['name' => (string) $name, 'type' => 'silo', 'up' => (bool) $up, 'servers' => [(int) $id]];
        }

        $notices = self::notices();
        $changed = false;
        foreach ($seen as $key => $server) {
            $before = $state[$key] ?? ['up' => true, 'down_checks' => 0, 'since' => $now];
            $downChecks = $server['up'] ? 0 : ($before['down_checks'] ?? 0) + 1;
            $wasUp = ($before['down_checks'] ?? 0) < self::DOWN_AFTER;
            $isUp = $downChecks < self::DOWN_AFTER;
            $state[$key] = $server + ['down_checks' => $downChecks, 'since' => $wasUp === $isUp ? ($before['since'] ?? $now) : $now, 'checked' => $now];
            $state[$key]['up'] = $isUp;
            // Down during planned maintenance: expected, so no notice and no post. Still down after it: now there is.
            $tell = !$isUp && ($wasUp || !empty($before['held']));
            if ($tell && self::maintenanceCovers($key, $now)) {
                if ($wasUp) {
                    Log::info('Paywarr: ' . $server['name'] . ' is down during planned maintenance; customers are not told.');
                }
                $state[$key]['held'] = true;
            } elseif ($tell) {
                $notices[] = ['id' => bin2hex(random_bytes(6)), 'title' => self::t(':name is down', ['name' => $server['name']]), 'text' => self::t('We know, and we are working on it. This message goes away by itself when it is back.'),
                    'kind' => 'outage', 'servers' => $server['servers'], 'types' => $server['servers'] ? [] : [$server['type']], 'starts' => $now, 'ends' => null, 'auto' => true, 'key' => $key, 'by' => ''];
                $changed = true;
                $this->announce('🔴 ' . self::t(':name is down. We are working on it.', ['name' => $server['name']]) . ' ' . $this->statusPageUrl());
                Log::warning('Paywarr: ' . $server['name'] . ' is down' . (($server['reason'] ?? '') !== '' ? ' (' . $server['reason'] . ')' : '') . '; customers are told.');
            } elseif (!$wasUp && $isUp) {
                $told = false;
                foreach ($notices as &$notice) {
                    if (!empty($notice['auto']) && $notice['key'] === $key && empty($notice['ends'])) {
                        $notice['ends'] = $now;
                        $changed = $told = true;
                    }
                }
                unset($notice);
                if ($told) {
                    $this->announce('🟢 ' . self::t(':name is back up.', ['name' => $server['name']]));
                }
                Log::info('Paywarr: ' . $server['name'] . ' is back up.');
            }
        }
        // Taken away in the play source, or the play source itself: nobody will say that it is back.
        foreach ($state as $key => $server) {
            if (isset($seen[$key]) || ($silent && str_starts_with($key, 'tracearr:')) || $now - ($server['checked'] ?? 0) < self::GONE_AFTER_SECONDS) {
                continue;
            }
            unset($state[$key]);
            foreach ($notices as &$notice) {
                if (!empty($notice['auto']) && ($notice['key'] ?? '') === $key && empty($notice['ends'])) {
                    $notice['ends'] = $now;
                    $changed = true;
                }
            }
            unset($notice);
        }
        self::storePut('status_servers', $state);
        $this->recordUptime($seen, $now);
        $this->monitorNativeJellyfin($now);
        if ($changed) {
            self::saveNotices($notices);
        }

        return $state;
    }

    /** Connection health for Watch cards. A rejected credential is not an outage alert. */
    private function monitorNativeJellyfin(int $now): void
    {
        $previous = self::storeGet('status_native_jellyfin', []);
        $checked = [];
        try {
            $servers = $this->additionalServerRecords();
        } catch (Throwable) {
            return;
        }
        foreach ($servers as $server) {
            $connection = new static(self::serverSettings($server));
            if (!$connection->isOwn() || ($connection->config('media_type') ?: 'jellyfin') !== 'jellyfin') {
                continue;
            }

            $key = $connection->nativeJellyfinStatusKey((int) $server->id);
            $last = $previous[$key] ?? [];
            if (($last['checked'] ?? 0) <= $now - self::GONE_AFTER_SECONDS) {
                $last = [];
            }
            $up = null;
            $failures = 0;
            try {
                $client = $connection->ownClient();
                if ($client !== null) {
                    $client->status();
                    $up = true;
                }
            } catch (Throwable $e) {
                if (!$e instanceof WizarrException || !in_array($e->status, [401, 403, 404], true)) {
                    $failures = ($last['failures'] ?? 0) + 1;
                    $up = $failures >= self::DOWN_AFTER ? false : ($last['up'] ?? null);
                }
            }
            $checked[$key] = [
                'up' => $up,
                'since' => $up === null ? null : ($up === ($last['up'] ?? null) ? $last['since'] : $now),
                'checked' => $now,
                'failures' => $failures,
            ];
        }
        if ($checked !== $previous) {
            self::storePut('status_native_jellyfin', $checked);
        }
    }

    private function nativeJellyfinStatusKey(int $server): string
    {
        return $server . ':' . hash('sha256', $this->connectionIdentity());
    }

    /** Whether a media server Paywarr itself connects to calls itself this, and answers now. */
    private function ownAnswers(string $type, string $name): bool
    {
        foreach ($this->shopServers() as $server) {
            if ($server['type'] !== $type) {
                continue;
            }
            try {
                $answer = $this->instanceForServer($server['record'])->ownClient()?->status();
                if ($answer !== null && strcasecmp(trim((string) $answer['name']), trim($name)) === 0) {
                    return true;
                }
            } catch (Throwable) {
                // It does not answer Paywarr either.
            }
        }

        return false;
    }

    /** Counts each check per server per day (90 days kept): [checks, down]. */
    private function recordUptime(array $seen, int $now): void
    {
        if (!$seen) {
            return;
        }
        $uptime = self::storeGet('status_uptime', []);
        $day = date('Y-m-d', $now);
        $oldest = date('Y-m-d', $now - 90 * 86400);
        foreach ($seen as $key => $server) {
            $uptime[$key]['name'] = $server['name'];
            $uptime[$key]['days'][$day] = [($uptime[$key]['days'][$day][0] ?? 0) + 1, ($uptime[$key]['days'][$day][1] ?? 0) + ($server['up'] ? 0 : 1)];
            $uptime[$key]['days'] = array_filter($uptime[$key]['days'], fn ($d) => $d >= $oldest, ARRAY_FILTER_USE_KEY);
        }
        self::storePut('status_uptime', $uptime);
    }

    /**
     * Uptime per server over $days days: key => name, percent (null: no
     * checks), and per day (oldest first) the percent or null.
     */
    public static function uptime(int $days = 30, ?int $now = null): array
    {
        $now ??= time();
        $result = [];
        foreach (self::storeGet('status_uptime', []) as $key => $row) {
            $checks = 0;
            $down = 0;
            $perDay = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $d = $row['days'][date('Y-m-d', $now - $i * 86400)] ?? null;
                $perDay[] = $d ? round(100 * ($d[0] - $d[1]) / max(1, $d[0]), 2) : null;
                $checks += $d[0] ?? 0;
                $down += $d[1] ?? 0;
            }
            $result[$key] = ['name' => (string) ($row['name'] ?? $key), 'percent' => $checks ? round(100 * ($checks - $down) / $checks, 2) : null, 'days' => $perDay];
        }

        return $result;
    }

    /** Small day bars for uptime (green, orange, red; grey without checks). */
    public static function uptimeBars(array $days): string
    {
        $bars = '';
        foreach ($days as $percent) {
            $colour = $percent === null ? 'rgba(127,127,127,.25)' : ($percent >= 99.5 ? '#22c55e' : ($percent >= 95 ? '#f59e0b' : '#ef4444'));
            $bars .= '<span title="' . e($percent === null ? '—' : $percent . '%') . '" style="flex:1;height:1.6rem;border-radius:2px;background:' . $colour . '"></span>';
        }

        return '<div style="display:flex;gap:2px;margin-top:.4rem">' . $bars . '</div>';
    }

    /** The notices that concern this customer now (their servers and media server types), kept a minute. */
    public function noticesFor($user, ?int $now = null): array
    {
        $active = Cache::remember('paywarr:status:active', 60, fn () => self::activeNotices($now));
        if (!$active || !$user) {
            return [];
        }
        [$servers, $types] = Cache::remember('paywarr:status:who:' . $user->id, 300, fn () => $this->statusTargetsOf($user));

        return array_values(array_filter($active, fn ($n) => self::concerns($n, $servers, $types)));
    }

    /** @return array{}|array{known: list<array{title: string, text: string}>, ways: list<array{name: string, url: string}>} */
    public function supportFirst($user): array
    {
        try {
            $known = $this->noticesFor($user);
            $report = Cache::remember('wizarr:can-report:' . $user->id, 300, fn () => $this->reportSources($user) !== []);
        } catch (Throwable $e) {
            report($e);

            return []; // not known is not "no faults"
        }

        return [
            'known' => array_map(fn (array $n): array => ['title' => (string) $n['title'], 'text' => mb_substr((string) $n['text'], 0, 240)], array_slice($known, 0, 3)),
            'ways' => array_filter([
                ['name' => self::t('Service status'), 'url' => $this->statusPageUrl()],
                ['name' => self::t('Help'), 'url' => $this->routeOr('extensions.wizarr.help', '/paywarr/help')],
                $report ? ['name' => self::t('Report a problem'), 'url' => route('extensions.wizarr.report')] : null,
            ]),
        ];
    }

    private static function concerns(array $notice, array $servers, array $types): bool
    {
        return (!$notice['servers'] && !$notice['types']) || array_intersect($notice['servers'], $servers) || array_intersect($notice['types'], $types);
    }

    /**
     * Planned maintenance for this customer that starts soon: from its
     * first reminder (at least 24 hours before), soonest first.
     */
    public function upcomingFor($user, ?int $now = null): array
    {
        $now ??= time();
        $planned = Cache::remember('paywarr:status:upcoming', 60, fn () => array_values(array_filter(self::notices(),
            fn ($n) => $n['kind'] === 'maintenance' && $n['starts'] > time() && $n['starts'] - time() <= 8 * 86400)));
        $planned = array_values(array_filter($planned, fn ($n) => $n['starts'] > $now && $n['starts'] - $now <= max(24, ...($n['remind'] ?? [] ?: [24])) * 3600));
        if (!$planned || !$user) {
            return [];
        }
        [$servers, $types] = Cache::remember('paywarr:status:who:' . $user->id, 300, fn () => $this->statusTargetsOf($user));
        $planned = array_values(array_filter($planned, fn ($n) => self::concerns($n, $servers, $types)));
        usort($planned, fn ($a, $b) => $a['starts'] <=> $b['starts']);

        return $planned;
    }

    /** The customer's Paymenter servers and media server types (also before their user is made). */
    private function statusTargetsOf($user): array
    {
        $servers = [];
        $types = [];
        foreach (Service::where('user_id', $user->id)->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))->with(['product.server', 'properties'])->get() as $service) {
            if (!in_array($service->status, ['active', 'suspended'], true)) {
                continue;
            }
            $servers[] = (int) ($service->product->server->id ?? 0);
            foreach ($this->streamAccounts(ExtensionHelper::getServiceProperties($service)) as $account) {
                $types[] = explode('|', $account)[0];
            }
            if ((ExtensionHelper::settingsToArray($service->product->server->settings ?? [])['backend'] ?? '') === 'silo') {
                $types[] = 'silo';
            }
            // Invited, user not made yet: the type of each server it is invited to.
            try {
                $ext = $this->forServiceServer($service);
                foreach ($ext->grantKeys(ExtensionHelper::getServiceProperties($service)) as $grant) {
                    if ($grant !== '' && ($type = $ext->serverInfo()[(int) $grant]['type'] ?? '') !== '') {
                        $types[] = $type;
                    }
                }
            } catch (Throwable $e) {
                // Wizarr away: the users' types are enough.
            }
        }

        return [array_values(array_unique($servers)), array_values(array_unique($types))];
    }

    /** The bar on top of the client area (footer hook, as ['view' => …]; moved to the top by a line of script). */
    /** 🟢 all running, 🟠 maintenance, 🔴 a server the customer uses is down (the top bar's Open). */
    public function navStatusDot($user): string
    {
        try {
            $kinds = array_column($this->noticesFor($user), 'kind');
        } catch (Throwable $e) {
            return '🟢';
        }

        return in_array('outage', $kinds, true) ? '🔴' : (in_array('maintenance', $kinds, true) ? '🟠' : '🟢');
    }

    public function renderStatusBar(): array
    {
        if (!Auth::check() || !$this->hasSubscription(Auth::user())) {
            return [];
        }
        $now = time();
        try {
            $notices = $this->noticesFor(Auth::user());
            $upcoming = $notices ? [] : $this->upcomingFor(Auth::user(), $now);
        } catch (Throwable $e) {
            return [];
        }
        if (!$notices && !$upcoming) {
            return [];
        }
        $n = $notices[0] ?? $upcoming[0];
        $colour = $n['kind'] === 'outage' ? '#b91c1c' : ($n['kind'] === 'maintenance' ? '#b45309' : '#1d4ed8');
        $id = 'paywarr-status-' . $n['id'] . ($notices ? '' : '-soon');
        if (!$notices) {
            // Coming: when, and a countdown instead of the text.
            $n['title'] = self::t('Planned maintenance: :title', ['title' => $n['title']]);
            $n['text'] = self::maintenanceWhen($n);
            $soon = ' <span data-paywarr-in="' . ($n['starts'] - $now) . '" style="font-weight:600">' . e(self::timeUntil($n['starts'] - $now)) . '</span>' . self::countdownScript();
        }

        return ['view' => new HtmlString('<div id="' . e($id) . '" style="background:' . $colour . ';color:#fff;padding:.7rem 2.6rem .7rem 1rem;margin:1rem auto;border-radius:.8rem;max-width:72rem;width:calc(100% - 2rem);box-sizing:border-box;font-size:.95rem;display:flex;gap:.8rem;align-items:center;justify-content:center;flex-wrap:wrap;position:relative">'
            . '<strong>' . e($n['title']) . '</strong><span style="opacity:.9">' . e(mb_substr($n['text'], 0, 200)) . ($soon ?? '') . '</span>'
            . '<a href="' . e($this->statusPageUrl()) . '" style="color:#fff;text-decoration:underline">' . e(self::t('Status')) . '</a>'
            . '<button type="button" aria-label="' . e(self::t('Close')) . '" style="position:absolute;right:.8rem;background:none;border:0;color:#fff;font-size:1.2rem;cursor:pointer" onclick="try{sessionStorage.setItem(\'' . e($id) . '\',1)}catch(e){};this.parentNode.remove()">×</button></div>'
            . '<script>(function(){var b=document.getElementById(' . json_encode($id) . ');if(!b)return;try{if(sessionStorage.getItem(' . json_encode($id) . ')){b.remove();return;}}catch(e){}var t=document.querySelector("main")||document.body;t.insertBefore(b,t.firstChild);})();</script>')];
    }

    /** GET /status: every media server, up or down, and the notices; for everyone. */
    public function statusPage()
    {
        $now = time();
        $planned = array_filter(self::notices(), fn ($n) => $n['kind'] === 'maintenance' && $n['starts'] > $now && $n['starts'] <= $now + 14 * 86400);
        usort($planned, fn ($a, $b) => $a['starts'] <=> $b['starts']);
        $uptime = self::uptime(30);
        $servers = [];
        foreach (self::storeGet('status_servers', []) as $key => $server) {
            $servers[] = ['name' => $server['name'], 'up' => (bool) $server['up'], 'percent' => $uptime[$key]['percent'] ?? null, 'days' => $uptime[$key]['days'] ?? null];
        }

        return CustomerPage::show('status', self::t('Service status'), [
            'active' => self::activeNotices(),
            'planned' => array_map(fn ($n) => ['in' => $n['starts'] - $now, 'when' => self::maintenanceWhen($n)] + $n, $planned),
            'servers' => $servers,
            'past' => array_filter(self::notices(), fn ($n) => !empty($n['ends']) && $n['ends'] <= $now && $n['ends'] > $now - 14 * 86400),
        ]);
    }

    private function statusPageUrl(): string
    {
        try {
            return route('extensions.wizarr.status-page');
        } catch (Throwable $e) {
            return url('/status');
        }
    }
}
