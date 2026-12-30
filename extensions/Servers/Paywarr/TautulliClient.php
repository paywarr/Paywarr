<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tautulli (Plex only), as a PlaySource: what plays now, stopping a stream,
 * plays, what was added and the libraries, translated to Tracearr's field
 * names. From 2.18.0 Tautulli takes its key in a header; before that in the
 * address only, so errors give the command, never the address. Tautulli has
 * no rule breaks, so there is no sharing check with it.
 */
class TautulliClient implements PlaySource
{
    /** Kept as the server's ID in rows: Tautulli watches one Plex server. */
    public const SERVER_ID = 'tautulli';

    /** user ID => plays, for watchedMedia() (asked twice per customer). */
    private array $userPlays = [];

    private ?string $serverName = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 15,
    ) {}

    public function name(): string
    {
        return 'Tautulli';
    }

    public function servers(): array
    {
        try {
            $up = !empty($this->call('server_status')['connected']);
        } catch (WizarrException $e) {
            $up = null;
        }

        return [['server_id' => self::SERVER_ID, 'server_name' => $this->serverName(), 'server_type' => 'plex',
            'status' => $up === null ? 'unknown' : ($up ? 'up' : 'down'), 'historical' => false]];
    }

    /** Tautulli has no start time for a stream: it is when Paywarr first saw it (checked every minute). */
    public function streams(): array
    {
        $now = time();
        $seen = Cache::get($seenKey = 'paywarr:tautulli:seen:' . hash('sha256', rtrim($this->baseUrl, '/')), []);
        $decision = fn ($v) => match (strtolower((string) $v)) {
            'direct play' => 'directplay',
            'copy' => 'copy',
            'transcode' => 'transcode',
            default => null,
        };
        $rows = [];
        $still = [];
        foreach (array_filter($this->call('get_activity')['sessions'] ?? [], 'is_array') as $s) {
            $id = (string) ($s['session_id'] ?? '') !== '' ? (string) $s['session_id'] : 'key:' . (int) ($s['session_key'] ?? 0);
            $still[$id] = $seen[$id] ?? $now;
            $episode = ($s['media_type'] ?? '') === 'episode';
            $rows[] = [
                'id' => $id,
                'server_type' => 'plex',
                'server_name' => (string) ($s['server_name'] ?? '') ?: $this->serverName(),
                'username' => (string) ($s['user'] ?? $s['username'] ?? ''),
                'media_type' => (string) ($s['media_type'] ?? ''),
                'media_title' => (string) ($s['title'] ?? ''),
                'show_title' => $episode ? (string) ($s['grandparent_title'] ?? '') : '',
                'season_number' => $episode && ($s['parent_media_index'] ?? '') !== '' ? (int) $s['parent_media_index'] : null,
                'episode_number' => $episode && ($s['media_index'] ?? '') !== '' ? (int) $s['media_index'] : null,
                'year' => ($s['year'] ?? '') !== '' ? (int) $s['year'] : null,
                'started_at' => gmdate('Y-m-d\TH:i:s\Z', $still[$id]),
                'device' => trim((string) ($s['device'] ?? '')) ?: (string) ($s['player'] ?? ''),
                'player' => (string) ($s['product'] ?? ''),
                'product' => (string) ($s['product'] ?? ''),
                'platform' => (string) ($s['platform'] ?? ''),
                'state' => (string) ($s['state'] ?? ''),
                'duration_ms' => (int) ($s['duration'] ?? 0),
                'progress_ms' => (int) ($s['view_offset'] ?? 0),
                'video_decision' => $decision($s['video_decision'] ?? ''),
                'audio_decision' => $decision($s['audio_decision'] ?? ''),
                'is_transcode' => strtolower((string) ($s['transcode_decision'] ?? '')) === 'transcode',
                'poster_url' => self::posterPath((string) ($episode ? ($s['grandparent_rating_key'] ?? '') : ($s['rating_key'] ?? ''))),
            ];
        }
        Cache::put($seenKey, $still, 86400);

        return $rows;
    }

    /** Plex shows $reason on the screen (Plex Pass). */
    public function terminate(string $sessionId, string $reason): void
    {
        $by = str_starts_with($sessionId, 'key:') ? ['session_key' => (int) substr($sessionId, 4)] : ['session_id' => $sessionId];
        $this->call('terminate_session', $by + ['message' => mb_substr($reason, 0, 500)]);
    }

    public function history(int $since, int $max = 3000): array
    {
        return $this->plays(['after' => gmdate('Y-m-d', $since - 86400)], $since, $max);
    }

    public function users(): array
    {
        $users = [];
        foreach (array_filter($this->call('get_users'), 'is_array') as $user) {
            $id = (string) ($user['user_id'] ?? '');
            if ($id === '' || (string) ($user['username'] ?? '') === '') {
                continue;
            }
            // Tautulli's user_id is the Plex account ID: the ID Paywarr keeps for a Plex user.
            $users[] = ['id' => $id, 'accounts' => [['server_id' => self::SERVER_ID, 'server_type' => 'plex', 'server_user_id' => $id, 'external_user_id' => $id, 'username' => (string) $user['username'],
                'removed_at' => isset($user['is_active']) && !(int) $user['is_active'] ? 'removed' : null]]];
        }

        return $users;
    }

    public function userStats(string $id): array
    {
        $windows = ['last_7' => ['plays' => 0, 'watch_time_ms' => 0], 'last_30' => ['plays' => 0, 'watch_time_ms' => 0], 'all_time' => ['plays' => 0, 'watch_time_ms' => 0]];
        foreach (array_filter($this->call('get_user_watch_time_stats', ['user_id' => $id, 'query_days' => '7,30,0']), 'is_array') as $row) {
            $key = match ((int) ($row['query_days'] ?? -1)) {
                7 => 'last_7',
                30 => 'last_30',
                0 => 'all_time',
                default => null,
            };
            if ($key !== null) {
                $windows[$key] = ['plays' => (int) ($row['total_plays'] ?? 0), 'watch_time_ms' => 1000 * (int) ($row['total_time'] ?? 0)];
            }
        }

        return ['windows' => $windows, 'top_genres' => []];
    }

    public function userHistory(string $id, int $max = 200): array
    {
        return $this->plays(['user_id' => $id], 0, $max);
    }

    /** get_plays_by_date for one user: a date per day and a series per library type (and "Total"). */
    public function dailyPlays(string $id, int $days): ?array
    {
        try {
            $graph = $this->call('get_plays_by_date', ['time_range' => (string) $days, 'user_id' => $id, 'y_axis' => 'plays']);
        } catch (WizarrException $e) {
            return null; // an older Tautulli, or none to give: the streaks use the latest plays
        }
        $dates = $graph['categories'] ?? null;
        if (!is_array($dates)) {
            return null;
        }
        $daily = array_fill_keys(array_map('strval', $dates), 0);
        foreach ($graph['series'] ?? [] as $series) {
            if (!is_array($series) || ($series['name'] ?? '') === 'Total' || !is_array($series['data'] ?? null)) {
                continue;
            }
            foreach (array_values($series['data']) as $i => $plays) {
                if (isset($dates[$i])) {
                    $daily[(string) $dates[$i]] += (int) $plays;
                }
            }
        }

        return $daily;
    }

    /** From the identity's plays (up to 5000): each title once. */
    public function watchedMedia(string $id, string $type): array
    {
        $this->userPlays[$id] ??= $this->plays(['user_id' => $id], 0, 5000);
        $titles = [];
        foreach ($this->userPlays[$id] as $play) {
            $day = substr((string) $play['started_at'], 0, 10);
            if ($type === 'show' && $play['media_type'] === 'episode' && $play['show_title'] !== '') {
                $key = $play['grandparent_rating_key'] !== '' ? $play['grandparent_rating_key'] : strtolower($play['show_title']);
                $titles[$key] ??= ['title' => $play['show_title'], 'plays' => 0, 'seen' => [], 'last_watched_day' => '', 'media_id' => $play['show_media_id']];
                $titles[$key]['plays']++;
                if ($play['watched']) {
                    $titles[$key]['seen'][$play['rating_key'] !== '' ? $play['rating_key'] : $play['media_title']] = true;
                }
                $titles[$key]['last_watched_day'] = max($titles[$key]['last_watched_day'], $day);
            } elseif ($type === 'movie' && $play['media_type'] === 'movie') {
                $key = $play['rating_key'] !== '' ? $play['rating_key'] : strtolower($play['media_title']);
                $titles[$key] ??= ['title' => $play['media_title'], 'plays' => 0, 'watched_state' => 'partial', 'last_watched_day' => ''];
                $titles[$key]['plays']++;
                if ($play['watched']) {
                    $titles[$key]['watched_state'] = 'watched';
                }
                $titles[$key]['last_watched_day'] = max($titles[$key]['last_watched_day'], $day);
            }
        }

        return array_values(array_map(fn ($t) => isset($t['seen'])
            ? ['title' => $t['title'], 'plays' => $t['plays'], 'episodes_watched' => count($t['seen']), 'episode_count' => null, 'last_watched_day' => $t['last_watched_day'], 'media_id' => $t['media_id']]
            : $t, $titles));
    }

    /** Plays (Tracearr's field names), newest first, from $since, up to $max. */
    private function plays(array $filter, int $since, int $max): array
    {
        $rows = [];
        $size = 500;
        for ($start = 0; $start < $max; $start += $size) {
            $page = array_filter($this->call('get_history', $filter + ['start' => $start, 'length' => min($size, $max - $start), 'order_column' => 'date', 'order_dir' => 'desc'])['data'] ?? [], 'is_array');
            foreach ($page as $p) {
                $started = (int) ($p['started'] ?? $p['date'] ?? 0);
                if ($started < $since) {
                    return $rows;
                }
                $rows[] = $this->play($p, $started);
            }
            if (count($page) < min($size, $max - $start)) {
                break;
            }
        }

        return $rows;
    }

    private function play(array $p, int $started): array
    {
        $type = (string) ($p['media_type'] ?? '');
        $episode = $type === 'episode';

        return [
            'server_type' => 'plex',
            'server_id' => self::SERVER_ID,
            'server_name' => $this->serverName(),
            'user' => ['username' => (string) ($p['user'] ?? ''), 'server_user_id' => (string) ($p['user_id'] ?? '')],
            'media_type' => $type,
            'media_title' => (string) ($p['title'] ?? ''),
            'show_title' => $episode ? (string) ($p['grandparent_title'] ?? '') : '',
            'season_number' => $episode && ($p['parent_media_index'] ?? '') !== '' ? (int) $p['parent_media_index'] : null,
            'episode_number' => $episode && ($p['media_index'] ?? '') !== '' ? (int) $p['media_index'] : null,
            'year' => ($p['year'] ?? '') !== '' ? (int) $p['year'] : null,
            'duration_ms' => 1000 * (int) ($p['play_duration'] ?? $p['duration'] ?? 0),
            'percent_complete' => (float) ($p['percent_complete'] ?? 0),
            'watched' => (float) ($p['watched_status'] ?? 0) >= 1,
            'started_at' => gmdate('Y-m-d\TH:i:s\Z', $started),
            'device' => (string) ($p['player'] ?? ''),
            'player' => (string) ($p['product'] ?? ''),
            'product' => (string) ($p['product'] ?? ''),
            'platform' => (string) ($p['platform'] ?? ''),
            'is_transcode' => isset($p['transcode_decision']) ? strtolower((string) $p['transcode_decision']) === 'transcode' : null,
            'rating_key' => (string) ($p['rating_key'] ?? ''),
            'grandparent_rating_key' => (string) ($p['grandparent_rating_key'] ?? ''),
            // Plex's IDs where Tracearr has its own media IDs (one Plex server, so they are unique).
            'media_id' => ($p['rating_key'] ?? '') !== '' ? 'plex-' . $p['rating_key'] : null,
            'show_media_id' => $episode && ($p['grandparent_rating_key'] ?? '') !== '' ? 'plex-' . $p['grandparent_rating_key'] : null,
            'poster_url' => self::posterPath((string) ($episode ? ($p['grandparent_rating_key'] ?? '') : ($p['rating_key'] ?? ''))),
        ];
    }

    private function serverName(): string
    {
        if ($this->serverName === null) {
            try {
                $this->serverName = (string) ($this->call('get_server_info')['pms_name'] ?? '') ?: 'Plex';
            } catch (WizarrException $e) {
                $this->serverName = 'Plex';
            }
        }

        return $this->serverName;
    }

    public function violations(int $since, int $max = 500): array
    {
        return [];
    }

    /** Movies and shows (a new season or episode counts as its show, once). */
    public function recentlyAdded(int $since, int $max = 300): array
    {
        $rows = [];
        foreach ($this->added($since, $max) as $r) {
            $type = (string) ($r['media_type'] ?? '');
            if ($type === 'movie') {
                $key = (string) ($r['rating_key'] ?? '');
                $title = (string) ($r['title'] ?? '');
            } elseif (in_array($type, ['show', 'season', 'episode'], true)) {
                $key = (string) match ($type) {
                    'episode' => $r['grandparent_rating_key'] ?? '',
                    'season' => $r['parent_rating_key'] ?? '',
                    default => $r['rating_key'] ?? '',
                };
                $title = (string) match ($type) {
                    'episode' => $r['grandparent_title'] ?? '',
                    'season' => $r['parent_title'] ?? '',
                    default => $r['title'] ?? '',
                };
                $type = 'show';
            } else {
                continue;
            }
            if ($title === '' || isset($rows[$type . $key])) {
                continue;
            }
            $rows[$type . $key] = ['title' => $title, 'year' => $type === 'movie' && ($r['year'] ?? '') !== '' ? (int) $r['year'] : null, 'media_type' => $type,
                'added_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $r['added_at']), 'server_type' => 'plex', 'server_id' => self::SERVER_ID,
                'library_id' => (string) ($r['section_id'] ?? ''), 'rating_key' => $key, 'poster_url' => self::posterPath($key)];
        }

        return array_values($rows);
    }

    /** Episodes; Plex shows several new episodes of a season as the season, which then counts as one. */
    public function recentlyAddedEpisodes(int $since, int $max = 1000): array
    {
        $rows = [];
        foreach ($this->added($since, $max, 'show') as $r) {
            $type = (string) ($r['media_type'] ?? '');
            if (!in_array($type, ['episode', 'season'], true)) {
                continue;
            }
            $rows[] = ['title' => (string) ($r['title'] ?? ''), 'server_type' => 'plex', 'added_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $r['added_at']),
                'grandparent_rating_key' => (string) ($type === 'episode' ? ($r['grandparent_rating_key'] ?? '') : ($r['parent_rating_key'] ?? ''))];
        }

        return $rows;
    }

    public function libraries(): array
    {
        $rows = [];
        foreach (array_filter($this->call('get_libraries'), 'is_array') as $l) {
            $type = (string) ($l['section_type'] ?? '');
            if (isset($l['is_active']) && !(int) $l['is_active']) {
                continue;
            }
            $rows[] = ['library_id' => (string) ($l['section_id'] ?? ''), 'name' => (string) ($l['section_name'] ?? ''), 'server_id' => self::SERVER_ID, 'server_type' => 'plex',
                'movie_count' => $type === 'movie' ? (int) ($l['count'] ?? 0) : 0,
                'show_count' => $type === 'show' ? (int) ($l['count'] ?? 0) : 0,
                'episode_count' => $type === 'show' ? (int) ($l['child_count'] ?? 0) : 0,
                'total_file_size' => 0, 'resolutions' => []];
        }

        return $rows;
    }

    /**
     * A poster through Tautulli's image proxy, by Plex's ID of the title
     * only ("tautulli:123", or "tautulli-art:123:720" for the wide one), so
     * nothing else can be asked for.
     */
    public function poster(string $path): ?array
    {
        if (!self::isPosterPath($path)) {
            return null;
        }
        [$kind, $id, $width] = [...explode(':', $path), 300];
        $what = $kind === 'tautulli-art' ? ['img' => '/library/metadata/' . $id . '/art', 'width' => $width, 'height' => intdiv($width * 9, 16)] : ['rating_key' => $id, 'width' => 300, 'height' => 450];
        try {
            $response = $this->ask(['cmd' => 'pms_image_proxy', 'img_format' => 'jpg'] + $what, 'image/*');
        } catch (Throwable $e) {
            return null;
        }

        return OwnClient::picture($response);
    }

    public static function isPosterPath(string $path): bool
    {
        return (bool) preg_match('~^tautulli(:[1-9]\d{0,11}|-art:[1-9]\d{0,11}:\d{3,4})$~', $path);
    }

    public static function posterPath(string $ratingKey): string
    {
        return ctype_digit($ratingKey) && self::isPosterPath('tautulli:' . $ratingKey) ? 'tautulli:' . $ratingKey : '';
    }

    /** Recently added items since $since (Tautulli's own fields), newest first. */
    private function added(int $since, int $max, string $type = ''): array
    {
        $rows = [];
        $size = 100;
        for ($start = 0; $start < $max; $start += $size) {
            $page = array_filter($this->call('get_recently_added', array_filter(['count' => $size, 'start' => $start, 'media_type' => $type]))['recently_added'] ?? [], 'is_array');
            foreach ($page as $r) {
                if ((int) ($r['added_at'] ?? 0) < $since) {
                    return $rows;
                }
                $rows[] = $r;
            }
            if (count($page) < $size) {
                break;
            }
        }

        return $rows;
    }

    /** Asks what needs the key, and throws where the rest of the client makes do: for the connection test. */
    public function check(): void
    {
        $this->call('get_server_info');
    }

    /** Whether this Tautulli takes its key in a header; asked anew once a day, so an update is noticed. */
    public function keyInHeader(): bool
    {
        return Cache::get($this->oldKey()) === null;
    }

    private function oldKey(): string
    {
        return 'paywarr:tautulli:key-in-address:' . hash('sha256', rtrim($this->baseUrl, '/'));
    }

    /** One question to Tautulli, with the key in the header from 2.18.0. What this throws has the address in it: never pass it on. @return \Illuminate\Http\Client\Response */
    private function ask(array $params, string $accept): object
    {
        $header = $this->keyInHeader();
        $response = Http::withHeaders(['Accept' => $accept] + ($header ? ['X-Api-Key' => $this->apiKey] : []))->timeout($this->timeout)->withoutRedirecting()
            ->get(rtrim($this->baseUrl, '/') . '/api/v2?' . http_build_query(($header ? [] : ['apikey' => $this->apiKey]) + $params));
        // Before 2.18.0 a key in the header is not seen at all. Nothing was done yet, so the same is asked again.
        if ($header && stripos($response->body(), 'Parameter apikey is required') !== false) {
            Cache::put($this->oldKey(), true, 86400);

            return $this->ask($params, $accept);
        }

        return $response;
    }

    /** The "data" of an API command. */
    private function call(string $cmd, array $params = []): array
    {
        try {
            $response = $this->ask(['cmd' => $cmd] + $params, 'application/json');
        } catch (Throwable $e) {
            throw new WizarrException('Could not reach Tautulli (' . $cmd . '). Check the Tautulli URL.');
        }
        $status = $response->status();
        $answer = $response->json()['response'] ?? null;
        if ($status === 401 || $status === 403 || (is_array($answer) && stripos((string) ($answer['message'] ?? ''), 'apikey') !== false)) {
            throw new WizarrException('Tautulli rejected the API key. Find it in Tautulli under Settings -> Web Interface -> API.');
        }
        if ($status < 200 || $status >= 300 || !is_array($answer) || ($answer['result'] ?? '') !== 'success') {
            throw new WizarrException('Tautulli answered ' . $status . ' for ' . $cmd . ': ' . mb_substr(str_replace($this->apiKey, '***', (string) ($answer['message'] ?? '?')), 0, 200));
        }

        return is_array($answer['data'] ?? null) ? $answer['data'] : [];
    }
}
