<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Models\Property;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\MediaFlow;
use Paymenter\Extensions\Servers\Paywarr\MediaTools;
use Paymenter\Extensions\Servers\Paywarr\SeerrException;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Throwable;

/** Everyone's requests from every Seerr and from products that ask Sonarr and Radarr themselves, for staff only. */
trait MediaPipeline
{
    private const FLOW_FRESH = 60;

    /** A page never waits longer than this for the titles of Sonarr and Radarr; the rest come the next time. */
    private const FLOW_SECONDS = 8;

    /** rows: by a key of their own, what needs a person first. sources: name, state and at (Shared::state()) and text of each service. */
    public function mediaPipeline(): array
    {
        $arrs = $this->arrOperations();
        $requests = $sources = [];
        $names = array_column(Connections::all('seerr'), 'name', 'n');
        foreach ($this->seerrInstances() as $n) {
            $key = $this->flowKey($n);
            $name = $names[(int) $n] ?? 'Seerr ' . $n;
            $text = '';
            try {
                $answer = Shared::get($key, self::FLOW_FRESH, fn () => $this->seerr($n)->everyonesRequests());
                $text = $answer['total'] > $answer['read'] ? "Shows the newest {$answer['read']} of {$answer['total']} open requests." : '';
                foreach ($answer['rows'] as $row) {
                    $requests["seerr:$n:{$row['id']}"] = ['seerr' => $n, 'source' => $name] + $row;
                }
            } catch (Throwable) {
                $text = 'Its requests are missing here.';
            }
            $sources["seerr:$n"] = ['name' => $name, 'text' => $text] + Shared::state($key, self::FLOW_FRESH);
        }
        $requests += $this->directFlow($arrs);
        foreach ($arrs as $name => $arr) {
            $short = $arr['total'] > count($arr['records']) ? ['Checked the first ' . count($arr['records']) . " of {$arr['total']} downloads."] : [];
            $sources[$arr['provider']] = ['name' => $name, 'state' => $arr['errors'] === [] ? 'ready' : 'away', 'at' => $arr['at'], 'text' => implode(' ', [...$arr['errors'], ...$short])];
        }

        $rows = MediaFlow::rows($requests, $this->flowTitles($requests, $arrs), time());
        $people = $this->flowPeople($rows);
        foreach ($rows as $id => &$row) {
            $place = array_values($row['places'])[0]['title'] ?? '';
            $row = ['key' => $id, 'title' => ($row['title'] ?? '') ?: ($place ?: $this->flowTitle($row)), 'person' => $people[$id] ?? null] + $row;
        }
        unset($row);
        uasort($rows, fn ($a, $b) => [MediaFlow::needsPerson($b), $b['asked']] <=> [MediaFlow::needsPerson($a), $a['asked']]);

        return ['rows' => $rows, 'sources' => $sources];
    }

    /** What each connected Prowlarr, Bazarr and Uptime Kuma says: name, state and at (Shared::state()), notes and problems. */
    public function mediaTools(): array
    {
        $until = microtime(true) + self::FLOW_SECONDS;
        $tools = [];
        foreach (array_keys(MediaTools::TYPES) as $type) {
            foreach (Connections::working($type) as $id => $connection) {
                [$url, $secret] = [$connection['values'][$type . '_url'], $connection['values'][$type . '_api_key']];
                $key = "paywarr:tool:$id:" . hash('sha256', $url);
                $answer = [];
                // A page waits for a few slow ones, not for all of them; the rest come the next time.
                if (Shared::state($key, self::FLOW_FRESH)['at'] !== null || microtime(true) < $until) {
                    try {
                        $answer = Shared::get($key, self::FLOW_FRESH, fn () => MediaTools::read($type, $url, $secret));
                    } catch (Throwable) {
                        // Its state says so.
                    }
                }
                $tools[$id] = ['name' => $connection['name']] + Shared::state($key, self::FLOW_FRESH) + $answer + ['notes' => [], 'problems' => []];
            }
        }

        return $tools;
    }

    /** Approves, declines or sends a Seerr request again. False when it was already answered. */
    public function decideRequest(string $n, int $id, string $decision, int $actor): bool
    {
        if (!in_array($n, $this->seerrInstances(), true)) {
            throw new SeerrException('This Seerr is no longer connected.');
        }
        $done = $this->seerr($n)->decide($id, $decision);
        Log::info('Paywarr: request ' . ($done ? $decision : 'not changed'), ['seerr' => $n, 'request' => $id, 'user_id' => $actor]);
        Shared::forget($this->flowKey($n));

        return $done;
    }

    public function searchTitleAgain(string $provider, string $type, int $record, array $seasons, int $actor): void
    {
        $source = $this->arrOperationsSources()[$provider] ?? throw new SeerrException('This server is no longer connected.');
        $source['client']->searchAgain($type, $record, $seasons);
        Log::info('Paywarr: searched for a title again', ['provider' => $provider, 'type' => $type, 'record' => $record, 'user_id' => $actor]);
    }

    private function flowKey(string $n): string
    {
        return 'paywarr:flow:' . $n . ':' . hash('sha256', trim((string) $this->config($this->seerrPrefix($n) . 'url')));
    }

    /** Requests kept by the shop itself, of the last 30 days or still open. */
    private function directFlow(array $arrs): array
    {
        $providers = [];
        foreach ($this->arrConnections() as $provider => $arr) {
            $providers[hash('sha256', $arr['url'])] = $provider;
        }
        $rows = [];
        foreach (Property::where('model_type', (new Service)->getMorphClass())->where('key', 'like', self::DIRECT_REQUEST_PREFIX . '%')->get() as $property) {
            $record = json_decode((string) $property->value, true);
            $state = is_array($record) ? ($record['state'] ?? '') : '';
            if ($state === '' || (!in_array($state, ['queued', 'requested'], true) && $record['created'] < time() - 30 * 86400)) {
                continue;
            }
            $movie = $record['type'] === 'movie';
            $rows['own:' . $property->model_id . ':' . substr((string) $property->key, strlen(self::DIRECT_REQUEST_PREFIX))] = [
                'source' => 'Paywarr', 'provider' => $providers[$record['server']] ?? '', 'type' => $movie ? 'movie' : 'tv', 'title' => (string) $record['title'],
                'tmdb' => $movie ? (int) $record['id'] : 0, 'tvdb' => 0, 'is4k' => false, 'asked' => (int) $record['created'], 'seasons' => $movie ? [] : [(int) $record['season']],
                'service' => (int) $property->model_id, 'status' => ['queued' => 'approved', 'requested' => 'processing'][$state] ?? $state,
            ] + ($movie ? [] : ['episode_id' => (int) $record['id']]);
        }

        return $rows;
    }

    /** Adds what each Sonarr and Radarr knows about the open titles. Remembered for ten minutes, also that a title is not there. */
    private function flowTitles(array $requests, array $arrs): array
    {
        $until = microtime(true) + self::FLOW_SECONDS;
        $clients = $this->arrOperationsSources();
        foreach ($arrs as &$arr) {
            $arr['known'] = [];
            foreach ($requests as $request) {
                $id = $request['type'] === 'movie' ? $request['tmdb'] : $request['tvdb'];
                if ($id < 1 || $arr['type'] !== ($request['type'] === 'movie' ? 'radarr' : 'sonarr') || !in_array($request['status'], ['approved', 'processing', 'partial'], true)) {
                    continue;
                }
                $key = MediaFlow::key($request);
                $cache = 'paywarr:flow:title:' . $clients[$arr['provider']]['id'] . ':' . $key;
                $found = Cache::get($cache);
                if ($found === null && microtime(true) < $until && !isset($arr['silent'])) {
                    try {
                        Cache::put($cache, $found = ['title' => $clients[$arr['provider']]['client']->known($request['type'], $id)], 600);
                    } catch (Throwable) {
                        $arr['silent'] = true; // Not asked again for this page.
                    }
                }
                if ($found !== null) {
                    $arr['known'][$key] = $found['title'];
                }
            }
        }

        return $arrs;
    }

    /** A title's name from Seerr, kept for a week. At most 10 new ones for one page. */
    private function flowTitle(array $row): string
    {
        static $asked = 0;
        $key = 'paywarr:flow:name:' . $row['type'] . ':' . $row['tmdb'];
        $name = Cache::get($key);
        if ($name === null && isset($row['seerr']) && $asked < 10) {
            $asked++;
            try {
                $title = $this->seerr($row['seerr'])->title($row['type'], $row['tmdb']);
                $name = $title === null ? '' : $title['title'] . ($title['year'] ? ' (' . $title['year'] . ')' : '');
                Cache::put($key, $name, 7 * 86400);
            } catch (Throwable) {
                $asked = 10;
            }
        }

        return $name ?: 'TMDB ' . $row['tmdb'];
    }

    /** The customer behind each request: the account on that very Seerr, or the subscription. Never the name alone. */
    private function flowPeople(array $rows): array
    {
        $morph = (new Service)->getMorphClass();
        $owners = [];
        if (array_filter($rows, fn ($row) => isset($row['seerr']))) {
            $instances = Property::where('model_type', $morph)->where('key', 'like', self::PROP_SEERR_INSTANCE . '%')->get()
                ->mapWithKeys(fn ($p) => [$p->model_id . substr((string) $p->key, strlen(self::PROP_SEERR_INSTANCE)) => (string) $p->value]);
            foreach (Property::where('model_type', $morph)->where('key', 'like', self::PROP_SEERR_USER . '%')->get() as $p) {
                // An account without a number was made on the first Seerr, before there were more.
                $n = ($instances[$p->model_id . substr((string) $p->key, strlen(self::PROP_SEERR_USER))] ?? '') ?: '1';
                $owners[$n . ':' . $p->value][] = (int) $p->model_id;
            }
        }
        $services = [];
        foreach ($rows as $id => $row) {
            $services[$id] = isset($row['service']) ? [$row['service']] : ($owners[($row['seerr'] ?? '') . ':' . ($row['user'] ?? '')] ?? []);
        }
        $found = Service::whereIn('id', array_values(array_unique(array_merge([], ...array_values($services)))))->with('user')->get()->keyBy('id');
        $people = [];
        foreach ($services as $id => $ids) {
            // An account shared by subscriptions of different customers is nobody's here.
            $users = array_filter(array_map(fn ($service) => $found[$service]->user ?? null, $ids));
            $people[$id] = count(array_unique(array_map(fn ($user) => (int) $user->id, $users))) === 1 ? ['id' => (int) reset($users)->id, 'name' => (string) reset($users)->name] : null;
        }

        return $people;
    }
}
