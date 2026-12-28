<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tracearr's public API (a "trr_pub_" key): what is streaming now, stopping a
 * stream, Tracearr's own rule breaks (violations, e.g. sharing from two
 * places), what was added to the libraries, and what each person watched
 * (Paywarr Stats). Tracearr watches Plex, Jellyfin and Emby, and Silo from 3.3.
 */
class TracearrClient implements PlaySource
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 10,
    ) {}

    public function name(): string
    {
        return 'Tracearr';
    }

    public function scope(): string
    {
        return hash('sha256', rtrim($this->baseUrl, '/') . '|' . $this->apiKey);
    }

    /** Server and account IDs belong to the directory, regardless of which API key reads it. */
    public function directoryScope(): string
    {
        return hash('sha256', rtrim($this->baseUrl, '/'));
    }

    public static function isPosterPath(string $path): bool
    {
        return str_starts_with($path, '/api/v1/images/proxy?');
    }

    /** The media servers Tracearr watches: server_name, server_type, status ("up", "down", "unknown"), historical. */
    public function servers(): array
    {
        return $this->call('get', '/api/v2/public/servers')['data'] ?? [];
    }

    /** Every stream now: id, server_type, server_name, username, media_title, show_title, started_at, device, product, player. */
    public function streams(): array
    {
        return $this->call('get', '/api/v2/public/streams')['data'] ?? [];
    }

    /**
     * Public v2 uses an identity display name in streams and omits the account ID.
     * Resolve that label only when the directory identifies one account on that exact server.
     */
    public function customerStreams(bool $checkDirectory = false): array
    {
        $rows = $this->streams();
        if (!$checkDirectory && !array_filter($rows, fn ($row) => !empty($row['server_id']))) {
            return $rows;
        }
        $directory = $this->customerDirectory();
        foreach ($rows as &$row) {
            if (empty($row['server_id'])) {
                continue;
            }
            $id = (string) ($row['user']['server_user_id'] ?? $row['server_user_id'] ?? '');
            $matches = $directory['labels'][self::rowAccountKey($row, (string) ($row['username'] ?? ''))] ?? [];
            $account = $id !== ''
                ? ($directory['ids'][self::rowAccountKey($row, $id)] ?? null)
                : (count($matches) === 1 ? reset($matches) : null);
            if ($account === null || !empty($account['removed_at'])) {
                $row['account_unmapped'] = true;

                continue;
            }
            $row['username'] = $account['username'];
            $row['external_user_id'] = $account['external_user_id'] ?? '';
        }
        unset($row);

        return $rows;
    }

    /** History already includes Tracearr's per-server account ID. */
    public function customerHistory(int $since, int $max): array
    {
        $rows = $this->history($since, $max);
        if (!array_filter($rows, fn ($row) => !empty($row['user']['server_user_id']))) {
            return $rows;
        }
        $accounts = $this->customerDirectory()['ids'];
        foreach ($rows as &$row) {
            $id = (string) ($row['user']['server_user_id'] ?? '');
            if ($id === '') {
                continue;
            }
            $account = $accounts[self::rowAccountKey($row, $id)] ?? null;
            if ($account === null) {
                $row['account_unmapped'] = true;

                continue;
            }
            $row['user']['username'] = $account['username'];
            $row['external_user_id'] = $account['external_user_id'] ?? '';
        }
        unset($row);

        return $rows;
    }

    private function customerDirectory(): array
    {
        $directory = ['labels' => [], 'ids' => []];
        foreach ($this->users() as $identity) {
            foreach ($identity['accounts'] ?? [] as $account) {
                $id = (string) ($account['server_user_id'] ?? '');
                if ($id === '' || empty($account['server_id']) || empty($account['username'])) {
                    continue;
                }
                $directory['ids'][self::rowAccountKey($account, $id)] = $account;
                // Include both values when detecting collisions, including removed accounts.
                foreach ([$account['username'], $identity['identity_name'] ?? ''] as $label) {
                    if ($label !== '') {
                        $directory['labels'][self::rowAccountKey($account, $label)][$id] = $account;
                    }
                }
            }
        }

        return $directory;
    }

    private static function rowAccountKey(array $row, string $value): string
    {
        return json_encode([$row['server_id'] ?? '', strtolower((string) ($row['server_type'] ?? '')), mb_strtolower(trim($value))], JSON_THROW_ON_ERROR);
    }

    public static function accountId(string $id): string
    {
        return preg_match('/^[a-f0-9]{8}(?:-?[a-f0-9]{4}){3}-?[a-f0-9]{12}$/i', $id)
            ? strtolower(str_replace('-', '', $id)) : $id;
    }

    /** Stops a stream. Plex shows $reason on the screen; Jellyfin and Emby just stop. */
    public function terminate(string $sessionId, string $reason): void
    {
        $this->call('post', '/api/v1/public/streams/' . rawurlencode($sessionId) . '/terminate', ['reason' => mb_substr($reason, 0, 500)]);
    }

    /** Every play since $since, newest first, up to $max: server_type, user.username, media_type, media_title, show_title, duration_ms, watched, started_at. */
    public function history(int $since, int $max = 3000): array
    {
        return $this->historyPages('/history', ['since' => gmdate('Y-m-d\TH:i:s\Z', $since)], $max);
    }

    /**
     * Every Tracearr identity with its accounts on each media server.
     *
     * @return list<array{
     *     id: string,
     *     identity_name?: ?string,
     *     accounts?: list<array{server_id?: string, server_type?: string, server_user_id?: string, external_user_id?: string, username?: string, removed_at?: ?string}>
     * }>
     */
    public function users(): array
    {
        $users = [];
        $seen = [];
        $cursor = null;
        do {
            $page = $this->call('get', '/api/v2/public/users', array_filter(['pageSize' => 100, 'cursor' => $cursor], static fn ($value) => $value !== null));
            foreach ($page['data'] as $user) {
                $users[] = $user;
            }
            $cursor = $page['meta']['nextCursor'] ?? null;
            if ($cursor === null) {
                break;
            }
            if (!is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 110) {
                throw new WizarrException('Could not complete Tracearr directory pagination.');
            }
            $seen[$cursor] = true;
        } while (true);

        return $users;
    }

    /** Plays and watch time (last 7 days, last 30 days, all time) and top genres. */
    public function userStats(string $id): array
    {
        return $this->call('get', '/api/v2/public/users/' . rawurlencode($id) . '/stats', rows: false);
    }

    /** The latest plays, newest first: up to $max, in pages of 100. */
    public function userHistory(string $id, int $max = 200): array
    {
        return $this->historyPages('/users/' . rawurlencode($id) . '/history', [], $max);
    }

    private function historyPages(string $path, array $query, int $max): array
    {
        if ($max <= 0) {
            return [];
        }
        $plays = [];
        $seen = [];
        $pages = [];
        do {
            $query['pageSize'] = min(100, $max - count($plays));
            $page = $this->call('get', '/api/v2/public' . $path, $query);
            foreach ($page['data'] as $play) {
                // Public v2's id identifies a playback chain, not a title.
                $id = $play['id'] ?? null;
                if (is_string($id) && $id !== '') {
                    $key = ($play['server_id'] ?? '') . '|' . $id;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                }
                $plays[] = $play;
                if (count($plays) >= $max) {
                    return $plays;
                }
            }
            $cursor = $page['meta']['nextCursor'] ?? null;
            if ($cursor === null) {
                break;
            }
            if (!is_string($cursor) || $cursor === '' || isset($pages[$cursor]) || count($pages) >= ceil($max / 100) + 10) {
                throw new WizarrException('Could not complete Tracearr history pagination.');
            }
            $pages[$cursor] = true;
            $query['cursor'] = $cursor;
        } while (true);

        return $plays;
    }

    /** Tracearr's public API has no daily totals per user (only the viewer's own page has). */
    public function dailyPlays(string $id, int $days): ?array
    {
        return null;
    }

    /**
     * Every movie or show this identity has watched (fully or partly), with
     * plays and, for shows, episodes watched out of episodes in the library.
     */
    public function watchedMedia(string $id, string $type): array
    {
        return $this->call('get', '/api/v2/public/watched-media', ['media_type' => $type, 'user_id' => $id, 'min_state' => 'partial', 'pageSize' => 1000])['data'] ?? [];
    }

    /** Tracearr's rule breaks since $since, newest first (up to $max): rule.name, user.username, server.type, created_at, severity. */
    public function violations(int $since, int $max = 500): array
    {
        if ($max <= 0) {
            return [];
        }
        $rows = [];
        $seen = [];
        $cursor = null;
        do {
            $page = $this->call('get', '/api/v2/public/violations', array_filter(['pageSize' => 100, 'since' => gmdate('Y-m-d\TH:i:s\Z', $since), 'cursor' => $cursor], static fn ($value) => $value !== null));
            foreach ($page['data'] ?? [] as $row) {
                $rows[] = $row;
            }
            if (count($rows) >= $max) {
                return array_slice($rows, 0, $max);
            }
            $cursor = self::nextCursor($page, $seen);
        } while ($cursor !== null);

        return $rows;
    }

    /** Movies and shows added since $since, newest first (up to $max): title, year, media_type, added_at, server_type. */
    public function recentlyAdded(int $since, int $max = 300): array
    {
        if ($max <= 0) {
            return [];
        }
        $rows = [];
        $seen = [];
        $cursor = null;
        do {
            $page = $this->call('get', '/api/v2/public/recently-added', array_filter(['pageSize' => 100, 'cursor' => $cursor], static fn ($value) => $value !== null));
            foreach ($page['data'] ?? [] as $row) {
                if ((strtotime((string) ($row['added_at'] ?? '')) ?: 0) < $since) {
                    return $rows; // newest first: the rest is older
                }
                if (empty($row['removed_at']) && in_array($row['media_type'] ?? '', ['movie', 'show'], true)) {
                    $rows[] = $row;
                }
            }
            if (count($rows) >= $max) {
                return array_slice($rows, 0, $max);
            }
            $cursor = self::nextCursor($page, $seen);
        } while ($cursor !== null);

        return $rows;
    }

    /**
     * A poster through Tracearr's image proxy (/api/v1/images/proxy, which
     * needs no key). Only that path is fetched, so this cannot reach anything
     * else on Tracearr's network.
     *
     * @return array{body: string, type: string}|null  null when it is not an image
     */
    public function poster(string $path): ?array
    {
        if (!self::isPosterPath($path)) {
            return null;
        }
        try {
            $response = Http::withHeaders(['Accept' => 'image/*'])->timeout($this->timeout)->withoutRedirecting()->get(rtrim($this->baseUrl, '/') . $path);
        } catch (Throwable $e) {
            return null;
        }
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        return $response->status() === 200 && str_starts_with($type, 'image/') && $type !== 'image/svg+xml'
            ? ['body' => $response->body(), 'type' => $type] : null;
    }

    /** Episodes added since $since (newest first, up to $max): title, server_type, grandparent_rating_key (the show), added_at. */
    public function recentlyAddedEpisodes(int $since, int $max = 1000): array
    {
        if ($max <= 0) {
            return [];
        }
        $rows = [];
        $seen = [];
        $cursor = null;
        do {
            $page = $this->call('get', '/api/v2/public/recently-added', array_filter(['pageSize' => 100, 'cursor' => $cursor], static fn ($value) => $value !== null));
            foreach ($page['data'] ?? [] as $row) {
                if ((strtotime((string) ($row['added_at'] ?? '')) ?: 0) < $since) {
                    return $rows;
                }
                if (empty($row['removed_at']) && ($row['media_type'] ?? '') === 'episode') {
                    $rows[] = $row;
                }
            }
            if (count($rows) >= $max) {
                return array_slice($rows, 0, $max);
            }
            $cursor = self::nextCursor($page, $seen);
        } while ($cursor !== null);

        return $rows;
    }

    /** Per library: server_type, item/movie/show/episode counts, total_file_size, resolutions (titles per resolution). */
    public function libraries(): array
    {
        return $this->call('get', '/api/v2/public/libraries')['data'] ?? [];
    }

    private static function nextCursor(array $page, array &$seen): ?string
    {
        $cursor = $page['meta']['nextCursor'] ?? null;
        if ($cursor === null) {
            return null;
        }
        if (!is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 199) {
            throw new WizarrException('Could not complete Tracearr pagination.');
        }
        $seen[$cursor] = true;

        return $cursor;
    }

    private function call(string $method, string $path, array $data = [], bool $rows = true): array
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        try {
            $request = Http::withHeaders(['Authorization' => 'Bearer ' . $this->apiKey, 'Accept' => 'application/json'])->timeout($this->timeout)->connectTimeout(min(5, $this->timeout))->withoutRedirecting();
            $response = $method === 'post' ? $request->post($url, $data) : $request->get($url . ($data ? '?' . http_build_query($data) : ''));
        } catch (Throwable $e) {
            throw new WizarrException('Could not reach Tracearr (' . $path . '). Check the Tracearr URL.');
        }
        $status = $response->status();
        if ($status === 401 || $status === 403) {
            throw new WizarrException('Tracearr rejected the API key (' . $status . '). Make one in Tracearr under Settings -> Data & API; it starts with "trr_pub_".', $status);
        }
        if ($status < 200 || $status >= 300) {
            throw new WizarrException('Tracearr answered ' . $status . ' for ' . strtoupper($method) . ' ' . $path . '.', $status);
        }
        $body = $response->json();
        if ($method === 'get' && $rows && !is_array($body['data'] ?? null)) {
            throw new WizarrException('Invalid Tracearr response.');
        }

        return is_array($body) ? $body : [];
    }
}
