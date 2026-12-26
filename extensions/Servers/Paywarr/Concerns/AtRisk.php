<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Customers at risk (Paywarr → At risk): paying customers who haven't watched
 * for a while, soonest renewal first, so you can reach them before they
 * cancel. The automatic "we miss you" mail is Paywarr Stats' reminder; it
 * goes out as Paywarr's "Watched nothing for a while" mail, with what is new.
 * Part of Wizarr (Paywarr).
 */
trait AtRisk
{
    /**
     * Who watched in the last $days days: 'on' (type => the marks of every
     * server the play source watches), 'last' ("type|username" => server mark
     * => time) and 'from', since when it is complete. Null when nobody can
     * tell: no play source, or it does not answer. Kept 10 minutes, a failure one.
     * At most $max plays are read; with more, only the days they cover are known.
     */
    private function activity(int $days, int $max = 20000): ?array
    {
        $source = $this->playSource();
        if ($source === null) {
            return null;
        }
        $key = 'paywarr:activity:' . $days;
        $kept = Cache::get($key);
        if ($kept === null) {
            try {
                $since = time() - $days * 86400;
                $kept = self::activityFrom($source->history($since, $max), $source->servers(), $since, $max);
            } catch (Throwable $e) {
                Log::info('Paywarr: who watched can\'t be read, ' . $source->name() . ': ' . $e->getMessage());
                $kept = false;
            }
            Cache::put($key, $kept, $kept === false ? 60 : 600);
        }

        return $kept ?: null;
    }

    private static function activityFrom(array $plays, array $servers, int $since, int $max): array
    {
        $activity = ['on' => [], 'last' => [], 'from' => $since];
        foreach ($servers as $server) {
            // Tracearr keeps the history of a server it no longer watches, and learns nothing new.
            foreach (empty($server['historical']) ? self::rowMarks($server) : [] as $mark) {
                $activity['on'][strtolower((string) ($server['server_type'] ?? ''))][$mark] = true;
            }
        }
        $times = [];
        foreach ($plays as $play) {
            $times[] = $at = strtotime((string) ($play['started_at'] ?? '')) ?: 0;
            if (isset($play['duration_ms']) && (int) $play['duration_ms'] < 120000 && empty($play['watched'])) {
                continue;
            }
            $account = strtolower((string) ($play['server_type'] ?? '')) . '|' . strtolower((string) ($play['user']['username'] ?? ''));
            foreach (['*', ...self::rowMarks($play)] as $mark) {
                $activity['last'][$account][$mark] = max($activity['last'][$account][$mark] ?? 0, $at);
            }
        }
        if (count($plays) >= $max) {
            $activity['from'] = max($since, min($times));
        }

        return $activity;
    }

    /**
     * When the owner of these accounts (deviceAccounts()) last watched: a
     * time, 0 for nothing since $activity['from'], or null when that can't be
     * told, for example for a server the play source does not watch.
     */
    private static function lastWatched(?array $activity, array $accounts): ?int
    {
        $last = 0;
        $unknown = $activity === null || $accounts === [];
        foreach ($activity === null ? [] : $accounts as $account => $servers) {
            $plays = $activity['last'][$account] ?? [];
            // true: Tautulli, which watches one Plex server and leaves its name out.
            $mine = $servers === true ? array_intersect_key($plays, ['*' => 1]) : array_intersect_key($plays, $servers);
            $last = max($last, ...array_values($mine), ...[0]);
            $on = $activity['on'][explode('|', $account, 2)[0]] ?? [];
            $unknown = $unknown || !($servers === true ? $on : array_intersect_key($servers, $on));
        }

        return $last ?: ($unknown ? null : 0);
    }

    /**
     * Paying subscriptions with when they last watched: ['service', 'last'
     * (timestamp, 0 = not in the period, null = can't tell), 'idle' days
     * (null = can't tell)].
     */
    public function atRiskRows(iterable $services, ?array $activity, ?int $now = null): array
    {
        $now ??= time();
        $rows = [];
        foreach ($services as $service) {
            $settings = ExtensionHelper::settingsToArray($service->product->settings ?? []);
            if ((float) $service->price <= 0 || (int) ($settings['trial_days'] ?? 0) > 0 || (int) ($settings['gift_months'] ?? 0) > 0 || (int) ($settings['extra_requests'] ?? 0) > 0) {
                continue;
            }
            $properties = ExtensionHelper::getServiceProperties($service);
            $seen = $this->streamAccounts($properties);
            if (!$seen) {
                continue; // no user (yet), or only Silo
            }
            $accounts = $this->deviceAccounts([$service]);
            $last = self::lastWatched($activity, $accounts);
            if ($last === 0 && (array_diff($this->streamAccounts($properties, true), $seen) || array_diff($seen, array_keys($accounts)))) {
                $last = null; // they also have a user nobody can tell about
            }
            $from = $last ?: max($activity['from'] ?? 0, $service->created_at ? (int) strtotime((string) $service->created_at) : 0);
            $rows[(int) $service->id] = ['service' => $service, 'last' => $last, 'idle' => $last === null ? null : (int) floor(($now - $from) / 86400),
                'renews' => $service->expires_at ? (int) strtotime((string) $service->expires_at) : null];
        }

        return $rows;
    }

    /** The paying subscriptions and their last play in 60 days. */
    public function atRiskNow(): array
    {
        $services = Service::where('status', 'active')->whereHas('product.server', fn ($q) => $q->where('extension', 'Paywarr'))
            ->with(['product.settings', 'product.server', 'properties', 'user'])->get();

        return $this->atRiskRows($services, $this->activity(60));
    }

    /** "We miss you" with a few new titles; Paywarr Stats' reminder sends this when it can. */
    public function remindInactiveMail(Service $service, int $days): array
    {
        $titles = [];
        try {
            foreach ($this->shelves()['new'] ?? [] as $item) {
                $titles[$item['title']] = true;
                if (count($titles) >= 5) {
                    break;
                }
            }
        } catch (Throwable $e) {
            // Without titles.
        }

        return $this->forServiceServer($service)->notifyMail($service, 'inactive', ['name' => trim((string) ($service->user->first_name ?? '')), 'product' => (string) ($service->product->name ?? ''),
            'days' => $days, 'titles' => implode(', ', array_keys($titles))], $this->hubUrl());
    }
}
