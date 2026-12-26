<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\PlaySource;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;
use Paymenter\Extensions\Servers\Paywarr\TautulliClient;
use Paymenter\Extensions\Servers\Paywarr\TracearrClient;
use Throwable;

/**
 * Tracearr (or Tautulli, for Plex) in Paywarr: where plays, streams and
 * new titles come from (playSource()), "Max streams at once" on a product
 * (every minute: the newest streams over the limit are stopped, with a
 * message on the screen, and the customer is warned), and Tracearr's own
 * rule breaks (e.g. one account streaming from two places) on the customer
 * card and the Sharing page. Tautulli has no rule breaks. Part of Wizarr
 * (Paywarr).
 */
trait Streams
{
    /** Service: the last times it went over its limit (JSON, newest first). */
    public const PROP_STREAMS_OVER = 'streams_over';

    /** Service: when the customer was last warned. */
    private const PROP_STREAMS_WARNED = 'streams_warned_at';

    private ?PlaySource $playClient = null;

    private const SILO_NATIVE_STREAM_LIMIT = 'paywarr_silo_stream_limit:';

    /**
     * Native Silo per-account concurrency, independent of monitoring. Only
     * enforce a positive product limit in stop mode. Aggregate shared limits
     * still need the existing monitor, and warn mode never blocks playback.
     */
    private function syncSiloStreamLimits(Service $service, array $settings, array $properties): void
    {
        $max = (int) ($settings['max_streams'] ?? 0);
        $desired = $max > 0 && $max <= 20 && ($this->config('streams_over_limit') ?: 'stop') === 'stop' ? $max : null;
        if ($desired === null && !array_filter(array_keys($properties), fn ($key) => str_starts_with((string) $key, self::SILO_NATIVE_STREAM_LIMIT))) {
            return;
        }
        foreach ($this->grantKeys($properties) as $grant) {
            try {
                $this->withGrant($grant, function () use ($service, $properties, $grant, $desired) {
                    if (!$this->grantConnection()->isSilo()) {
                        return;
                    }
                    $view = $this->grantView($properties);
                    $this->assertGrantConnection($view);
                    $client = $this->client();
                    if (!$client instanceof SiloClient) {
                        return;
                    }
                    $users = $this->parseUsers((string) ($view[self::PROP_USERS] ?? ''));
                    if (!$users && $desired !== null) {
                        $users = $this->resolveUsers($view, $this->findInvitation($view));
                        if ($users) {
                            $this->rememberUsers($service, $users);
                        }
                    }
                    foreach ($users as $user) {
                        $key = self::SILO_NATIVE_STREAM_LIMIT . ($grant === '' ? 'legacy' : $grant) . ':' . $user['id'];
                        $record = json_decode((string) ($properties[$key] ?? ''), true);
                        if (!is_array($record) || ($record['username'] ?? null) !== $user['username'] || !array_key_exists('original', $record)) {
                            $record = null;
                        }
                        if ($desired === null && $record === null) {
                            continue;
                        }
                        // A completed, unchanged policy needs no provider traffic.
                        if ($record !== null && ($record['complete'] ?? false) && $desired !== null && ($record['target'] ?? null) === $desired) {
                            continue;
                        }
                        $finished = false;
                        $client->updateMaxStreams($user['id'], $user['username'], function (?int $current) use ($service, $key, $user, $desired, &$record, &$finished): array {
                            $finished = false;
                            if ($record !== null && $current !== ($record['expected'] ?? null) && $current !== ($record['target'] ?? null)) {
                                // Someone changed this override outside Paywarr. Do not overwrite or clear it.
                                Log::warning('Paywarr: Silo stream limit changed externally for service ' . $service->id . '. Review the account.');

                                return [];
                            }
                            if ($record === null && $desired === $current) {
                                return []; // do not take ownership of an existing administrator-set value
                            }
                            $original = $record === null ? $current : $record['original'];
                            $target = $desired ?? $original;
                            if ($desired === null && $current === $original) {
                                $this->setProperty($service, $key, '', null);
                                $record = null;

                                return [];
                            }
                            // Record before the network write, including both possible states if the response is lost.
                            $record = ['username' => $user['username'], 'original' => $original, 'expected' => $current, 'target' => $target, 'complete' => false];
                            $this->setProperty($service, $key, 'Silo native stream limit', json_encode($record));
                            $finished = true;

                            return $current === $target ? [] : ['max_streams' => $target];
                        });
                        if ($finished && $record !== null) {
                            if ($desired === null) {
                                $this->setProperty($service, $key, '', null);
                            } else {
                                $record['expected'] = $record['target'];
                                $record['complete'] = true;
                                $this->setProperty($service, $key, 'Silo native stream limit', json_encode($record));
                            }
                        }
                    }
                });
            } catch (Throwable $e) {
                Log::warning('Paywarr: Silo stream limit for service ' . $service->id . ' could not be synchronized, will retry: ' . $e->getMessage());
            }
        }
    }

    /** Which tool tells Paywarr what is watched: "tracearr" (the default) or "tautulli" (Plex only). */
    public function playSourceKind(): string
    {
        return (string) ($this->config('play_source') ?? '') === 'tautulli' ? 'tautulli' : 'tracearr';
    }

    /** Whether the chosen tool has its URL and key. */
    public function playSourceConfigured(): bool
    {
        return $this->playSettings() !== [];
    }

    public function playClient(): PlaySource
    {
        $sources = array_map(fn (array $s) => $this->playSourceKind() === 'tautulli' ? new TautulliClient(...$s) : new TracearrClient(...$s), $this->playSettings());

        return $this->playClient ??= count($sources) > 1 ? new PlaySources($sources) : reset($sources);
    }

    /** Address and key of every connection of the chosen kind that has both, by number. @return array<int, array{0: string, 1: string}> */
    public function playSettings(): array
    {
        $kind = $this->playSourceKind();
        $found = [];
        foreach (Connections::numbers($kind) as $n) {
            $url = trim((string) $this->config(Connections::key($kind, $n, $kind . '_url')));
            $key = trim((string) $this->config(Connections::key($kind, $n, $kind . '_api_key')));
            if ($url !== '' && $key !== '') {
                $found[$n] = [$url, $key];
            }
        }

        return $found;
    }

    /** Tracearr or Tautulli (as chosen), here or on the first Wizarr server that has it; null when none has. */
    public function playSource(): ?PlaySource
    {
        if ($this->playSourceConfigured()) {
            return $this->playClient();
        }
        try {
            foreach (\App\Models\Server::where('extension', 'Paywarr')->with('settings')->get() as $server) {
                $ext = new static(self::serverSettings($server));
                if ($ext->playSourceConfigured()) {
                    return $ext->playClient();
                }
            }
        } catch (Throwable $e) {
            // None then.
        }

        return null;
    }

    /**
     * Whether Tracearr watches a Silo server too (Tracearr 3.3 and newer):
     * then Silo's plays, streams and users come from Tracearr like the others',
     * and Paywarr stops asking Silo itself. Kept an hour.
     */
    public function tracearrHasSilo(): bool
    {
        try {
            return (bool) Cache::remember('paywarr:tracearr:silo', 3600, function () {
                $source = $this->playSource();
                if ($source === null) {
                    return 0;
                }
                foreach ($source->servers() as $server) {
                    if (strtolower((string) ($server['server_type'] ?? $server['type'] ?? '')) === 'silo') {
                        return 1;
                    }
                }

                return 0;
            });
        } catch (Throwable $e) {
            return false;
        }
    }

    /** The media server accounts of a subscription, as "type|username" (lowercase); Silo only when Tracearr watches it. */
    public function streamAccounts(array $properties, ?bool $withSilo = null): array
    {
        $withSilo ??= $this->tracearrHasSilo();
        $keys = [];
        foreach ($properties as $key => $value) {
            if ($key === self::PROP_USERS || str_starts_with((string) $key, self::PROP_USERS . ':')) {
                foreach ($this->parseUsers((string) $value) as $user) {
                    if ($withSilo || strtolower($user['type']) !== 'silo') {
                        $keys[] = strtolower($user['type']) . '|' . strtolower($user['username']);
                    }
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Every minute: subscriptions on products with "max_streams" that stream
     * more at once. The newest over the limit are stopped (or, with
     * "streams_over_limit" = warn, left), the customer is told at most once
     * a day, and it is noted on the subscription.
     *
     * @return array<int, int> service ID => streams over the limit
     */
    public function enforceStreamLimits(?array $streams = null, ?iterable $services = null, ?int $now = null, ?PlaySource $source = null): array
    {
        $now ??= time();
        $source ??= $this->playSource();
        if ($source === null) {
            return [];
        }
        $services ??= Service::where('status', 'active')
            ->whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'))
            ->whereHas('product.settings', fn ($query) => $query->where('key', 'max_streams')->where('value', '!=', ''))
            ->with(['product.settings', 'product.server', 'properties', 'user'])->get();
        $limited = [];
        foreach ($services as $service) {
            $settings = ExtensionHelper::settingsToArray($service->product->settings);
            $max = (int) ($settings['max_streams'] ?? 0);
            if ($max > 0) {
                $accounts = $this->streamAccounts(ExtensionHelper::getServiceProperties($service));
                $on = $this->deviceAccounts([$service]);
                // Extra users each have the limit, unless they share it.
                $share = count($accounts) < 2 || $this->truthy($settings['extra_users_share_streams'] ?? false);
                foreach ($accounts as $account) {
                    $limited[$account][] = [$service, $max, $share ? (string) $service->id : $service->id . '|' . $account, $on[$account] ?? []];
                }
            }
        }
        if (!$limited) {
            return [];
        }
        try {
            $streams ??= $source->streams();
        } catch (Throwable $e) {
            Log::info('Paywarr: stream limits not checked, ' . $source->name() . ': ' . $e->getMessage());

            return [];
        }
        $known = [];
        try {
            foreach ($source->servers() as $server) {
                $known += array_flip(self::rowMarks($server));
            }
        } catch (Throwable $e) {
            // The streams' own servers then, below.
        }
        foreach ($streams as $stream) {
            $known += array_flip(self::rowMarks($stream));
        }
        $byService = [];
        foreach ($streams as $stream) {
            $account = strtolower((string) ($stream['server_type'] ?? '')) . '|' . strtolower((string) ($stream['username'] ?? ''));
            $server = array_flip(self::rowMarks($stream));
            foreach ($limited[$account] ?? [] as [$service, $max, $group, $on]) {
                // Someone else's when it plays on another server than theirs. A server the play source
                // Paywarr has no link to can't be told apart: the name counts, or no limit would hold.
                if (is_array($on) && $server && !array_intersect_key($on, $server) && array_intersect_key($on, $known)) {
                    continue;
                }
                $byService[$group] ??= ['service' => $service, 'max' => $max, 'streams' => []];
                $byService[$group]['streams'][] = $stream;
            }
        }
        $over = [];
        foreach ($byService as $id => $group) {
            if (count($group['streams']) <= $group['max']) {
                continue;
            }
            try {
                $over[(int) $group['service']->id] = ($over[(int) $group['service']->id] ?? 0) + $this->forServiceServer($group['service'])->handleOverLimit($group['service'], $group['streams'], $group['max'], $now, $source);
            } catch (Throwable $e) {
                Log::warning('Paywarr: service ' . $id . ' is over its stream limit, not handled: ' . $e->getMessage());
            }
        }

        return $over;
    }

    private function handleOverLimit(Service $service, array $streams, int $max, int $now, PlaySource $source): int
    {
        usort($streams, fn ($a, $b) => strcmp((string) ($b['started_at'] ?? ''), (string) ($a['started_at'] ?? '')));
        $extra = array_slice($streams, 0, count($streams) - $max);
        $stop = ($this->config('streams_over_limit') ?: 'stop') === 'stop';
        $reason = self::t('Your subscription allows :count stream(s) at once. This one was stopped because more were playing.', ['count' => $max]);
        $stopped = [];
        foreach ($extra as $stream) {
            $what = trim((string) ($stream['show_title'] ?? '') !== '' ? $stream['show_title'] . ' · ' . ($stream['media_title'] ?? '') : (string) ($stream['media_title'] ?? ''));
            $where = trim((string) ($stream['device'] ?? '') . ' · ' . (string) ($stream['product'] ?? $stream['player'] ?? ''), ' ·');
            if ($stop) {
                try {
                    $source->terminate((string) $stream['id'], $reason);
                } catch (Throwable $e) {
                    Log::warning('Paywarr: stream ' . ($stream['id'] ?? '?') . ' of service ' . $service->id . ' not stopped: ' . $e->getMessage());

                    continue;
                }
            }
            $stopped[] = $what . ($where !== '' ? ' (' . $where . ')' : '');
        }
        $properties = ExtensionHelper::getServiceProperties($service);
        $log = json_decode((string) ($properties[self::PROP_STREAMS_OVER] ?? '[]'), true) ?: [];
        array_unshift($log, ['at' => $now, 'streams' => count($streams), 'max' => $max, 'stopped' => $stop, 'which' => $stopped]);
        $this->setProperty($service, self::PROP_STREAMS_OVER, 'Over the stream limit', json_encode(array_slice($log, 0, 20)));
        self::logAdmin($service->user, (int) $service->id, count($streams) . ' streams at once (max ' . $max . ')' . ($stop && $stopped ? ', stopped: ' . implode('; ', $stopped) : ''), $source->name());
        Cache::forget('paywarr:admin:sharing');

        if ((int) ($properties[self::PROP_STREAMS_WARNED] ?? 0) < $now - 86400) {
            $this->setProperty($service, self::PROP_STREAMS_WARNED, 'Warned about streams', (string) $now);
            $this->notifyMail($service, 'streams', ['product' => (string) ($service->product->name ?? ''), 'count' => $max, 'n' => count($streams), '_stopped' => $stop ? '1' : ''], $this->shopUrl());
        }

        return count($streams) - $max;
    }

    /**
     * Tracearr's rule breaks of the last $days days, each with the
     * subscription whose user it was (or null): rule, severity, at, username,
     * server, service. Kept 5 minutes. Throws when they can't be read: that is not "none".
     */
    public function sharingRows(iterable $services, int $days = 30, ?PlaySource $source = null): array
    {
        $source ??= $this->playSource();
        if ($source === null) {
            return [];
        }
        $violations = Cache::remember('paywarr:tracearr:violations:' . $days, 300, fn () => $source->violations(time() - $days * 86400));
        if ($violations === []) {
            return [];
        }
        $owners = [];
        foreach ($services as $service) {
            // As playOwners(), but the subscription; an active one before an old one.
            foreach ($this->deviceAccounts([$service]) as $account => $servers) {
                foreach ($servers === true ? [''] : array_keys($servers) as $server) {
                    if (!isset($owners[$account][$server]) || $service->status === 'active') {
                        $owners[$account][$server] = $service;
                    }
                }
            }
        }
        $rows = [];
        foreach ($violations as $violation) {
            $on = $owners[strtolower((string) ($violation['server']['type'] ?? '')) . '|' . strtolower((string) ($violation['user']['username'] ?? ''))] ?? [];
            $marks = self::rowMarks(['server_id' => $violation['server']['id'] ?? '', 'server_name' => $violation['server']['name'] ?? '']);
            $rows[] = [
                'id' => (string) ($violation['id'] ?? ''),
                'rule' => (string) ($violation['rule']['name'] ?? 'Rule'),
                'severity' => (string) ($violation['severity'] ?? 'warning'),
                'at' => strtotime((string) ($violation['created_at'] ?? '')) ?: null,
                'username' => (string) ($violation['user']['username'] ?? ''),
                'server' => (string) ($violation['server']['name'] ?? ''),
                'service' => array_values(array_intersect_key($on, array_flip($marks)))[0] ?? $on[''] ?? null,
            ];
        }

        return $rows;
    }
}
