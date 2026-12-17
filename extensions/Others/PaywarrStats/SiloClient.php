<?php

namespace Paymenter\Extensions\Others\PaywarrStats;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The calls Paywarr Stats makes to Silo's native API v2, for customers whose
 * access comes from a Silo server in Paywarr. Silo records every play
 * itself, so Tracearr is not needed for them.
 *
 * Written against Silo's API contract (contracts/api/v2/openapi.json and
 * its fixtures, November 2026); Silo is not at 1.0 yet. Authentication:
 * "Authorization: Bearer sa_...", a key of an admin account.
 *
 * - Numbers and history: /admin/users/{id}/watch-summary and
 *   /admin/playback-history, both inside the admin:monitor:read scope.
 * - Posters and genres: /catalog/items/{id}, which acts as the key owner's
 *   primary profile (/profiles). Outside that scope; with a scoped key the
 *   page simply has no posters or genres.
 */
class SiloClient
{
    private ?string $profileId = null;

    /** Item details asked for in this request, by content ID (null: unavailable). */
    private array $items = [];

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 10,
    ) {}

    /** Plays and seconds watched over the last $days days (1 to 365). */
    public function watchSummary(string $accountId, int $days): array
    {
        return $this->call('/api/v2/admin/users/' . rawurlencode($accountId) . '/watch-summary', ['days' => max(1, min(365, $days))]);
    }

    /**
     * The account's latest plays, newest first, up to $max, in pages of up to
     * 200; with $since, no further pages once one reaches back before it.
     */
    public function history(string $accountId, int $max = 200, ?int $since = null): array
    {
        if ($max <= 0) {
            return [];
        }
        $plays = [];
        $sessions = [];
        $pages = [];
        $cursor = null;
        do {
            $page = $this->call('/api/v2/admin/playback-history', array_filter([
                'user_id' => $accountId,
                'limit' => min(200, $max - count($plays)),
                'cursor' => $cursor,
            ]));
            if (!is_array($page['items'] ?? null) || (!empty($page['page']['has_more']) && !isset($page['page']['next_cursor']))) {
                throw new TracearrException('Invalid Silo history page.');
            }
            foreach ($page['items'] ?? [] as $play) {
                // Only this account's plays, whatever the filter did.
                if ((string) ($play['user_id'] ?? '') === $accountId) {
                    $id = $play['session_id'] ?? null;
                    if (is_string($id) && $id !== '') {
                        if (isset($sessions[$id])) {
                            continue;
                        }
                        $sessions[$id] = true;
                    }
                    $plays[] = $play;
                    if (count($plays) >= $max) {
                        return $plays;
                    }
                }
            }
            $cursor = !empty($page['page']['has_more']) ? ($page['page']['next_cursor'] ?? null) : null;
            if ($cursor !== null) {
                if (!is_string($cursor) || $cursor === '' || isset($pages[$cursor]) || count($pages) >= ceil($max / 200) + 10) {
                    throw new TracearrException('Could not complete Silo history pagination.');
                }
                $pages[$cursor] = true;
            }
            $last = end($page['items']) ?: [];
            if ($since !== null && ($ts = strtotime((string) ($last['started_at'] ?? ''))) !== false && $ts < $since) {
                break;
            }
        } while ($cursor !== null && count($plays) < $max);

        return $plays;
    }

    /** Every account on Silo (id, username, role, enabled), in pages of up to 200. */
    public function accounts(int $max = 10000): array
    {
        if ($max <= 0) {
            return [];
        }
        $accounts = [];
        $seen = [];
        $cursor = null;
        do {
            $page = $this->call('/api/v2/admin/users', array_filter(['limit' => 200, 'cursor' => $cursor], static fn ($value) => $value !== null));
            if (!is_array($page['items'] ?? null) || !is_bool($page['page']['has_more'] ?? null)) {
                throw new TracearrException('Invalid Silo account page.');
            }
            foreach ($page['items'] as $account) {
                $accounts[] = $account;
                if (count($accounts) >= $max) {
                    return $accounts;
                }
            }
            if (!$page['page']['has_more']) {
                break;
            }
            $cursor = $page['page']['next_cursor'] ?? null;
            if (!is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= ceil($max / 200) + 10) {
                throw new TracearrException('Could not complete Silo directory pagination.');
            }
            $seen[$cursor] = true;
        } while (count($accounts) < $max);

        return $accounts;
    }

    /** Every playback going on right now, all accounts (admin:monitor:read). */
    public function sessions(): array
    {
        $sessions = [];
        $seen = [];
        $query = ['limit' => 200];
        do {
            $page = $this->call('/api/v2/admin/sessions', $query);
            if (!is_array($page['items'] ?? null) || !array_is_list($page['items'])
                || (array_key_exists('page', $page) && !is_bool($page['page']['has_more'] ?? null))) {
                throw new TracearrException('Invalid Silo session page.');
            }
            foreach ($page['items'] as $session) {
                $id = $session['session_id'] ?? null;
                if (!is_string($id) || $id === '') {
                    throw new TracearrException('Missing Silo session ID.');
                }
                $sessions[$id] ??= $session;
            }
            if (empty($page['page']['has_more'])) {
                return array_values($sessions);
            }
            $cursor = $page['page']['next_cursor'] ?? null;
            if (!is_string($cursor) || $cursor === '' || isset($seen[$cursor]) || count($seen) >= 49) {
                throw new TracearrException('Could not complete Silo session pagination.');
            }
            $seen[$cursor] = true;
            $query['cursor'] = $cursor;
        } while (true);
    }

    /** The most played titles and the most active profiles over the last $days days (1 to 30). */
    public function topActivity(int $days, int $limit = 25): array
    {
        return $this->call('/api/v2/admin/stats/top-activity', ['days' => max(1, min(30, $days)), 'limit' => max(1, min(25, $limit))]);
    }

    /** Plays started per hour over the last $hours hours (up to 744), as buckets of hour and counts. */
    public function playsPerHour(int $hours): array
    {
        return $this->call('/api/v2/admin/stats/playback-activity', ['hours' => max(1, min(744, $hours))])['buckets'] ?? [];
    }

    /**
     * A catalog item (title, type, genres, poster, series_id, episode_count),
     * or null when it can't be read: a key without catalog access, a
     * PIN-locked owner profile, or an item that is gone.
     */
    public function item(string $contentId): ?array
    {
        if ($contentId === '') {
            return null;
        }
        if (array_key_exists($contentId, $this->items)) {
            return $this->items[$contentId];
        }
        try {
            $profile = $this->profileId();
            $item = $profile === '' ? null : $this->call('/api/v2/catalog/items/' . rawurlencode($contentId), ['image_size' => 'small'], ['X-Profile-Id' => $profile]);
        } catch (Throwable $e) {
            $item = null;
        }

        return $this->items[$contentId] = is_array($item) ? $item : null;
    }

    /**
     * The poster of an item (a series' poster for an episode), as image bytes
     * and type; null when there is none or it is not a plain image.
     *
     * @return array{body: string, type: string}|null
     */
    public function poster(string $contentId): ?array
    {
        $item = $this->item($contentId);
        $url = (string) ($item['series_poster_url'] ?? '') ?: (string) ($item['poster_url'] ?? '');
        if ($url === '') {
            return null;
        }
        // A signed Silo route is relative; object storage is a full address.
        if (str_starts_with($url, '/')) {
            $url = rtrim($this->baseUrl, '/') . $url;
        } elseif (!preg_match('~^https?://~i', $url)) {
            return null;
        }
        try {
            $response = Http::withHeaders(['Accept' => 'image/*'] + (str_starts_with($url, rtrim($this->baseUrl, '/') . '/') ? ['Authorization' => 'Bearer ' . $this->apiKey] : []))
                ->timeout($this->timeout)->get($url);
        } catch (Throwable $e) {
            return null;
        }
        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
        if ($response->status() !== 200 || !str_starts_with($type, 'image/') || $type === 'image/svg+xml') {
            return null;
        }

        return ['body' => $response->body(), 'type' => $type];
    }

    /** The key owner's primary profile, which catalog reads act as. "" when there is none to use. */
    private function profileId(): string
    {
        if ($this->profileId === null) {
            $this->profileId = '';
            foreach ($this->call('/api/v2/profiles')['items'] ?? [] as $profile) {
                if (!empty($profile['is_primary']) && empty($profile['has_pin'])) {
                    $this->profileId = (string) $profile['id'];
                }
            }
        }

        return $this->profileId;
    }

    private function call(string $path, array $query = [], array $headers = []): array
    {
        $url = rtrim($this->baseUrl, '/') . $path . ($query ? '?' . http_build_query($query) : '');
        try {
            $response = Http::withHeaders(['Authorization' => 'Bearer ' . $this->apiKey, 'Accept' => 'application/json'] + $headers)
                ->timeout($this->timeout)->connectTimeout(min(5, $this->timeout))->withoutRedirecting()
                ->get($url);
        } catch (Throwable $e) {
            throw new TracearrException('Could not reach Silo at ' . rtrim($this->baseUrl, '/') . ': ' . $e->getMessage());
        }

        $status = $response->status();
        if ($status === 401) {
            throw new TracearrException('Silo rejected the API key (401). Make one in Silo under Admin -> API Keys; it starts with "sa_".');
        }
        if ($status === 403) {
            throw new TracearrException('Silo refused GET ' . $path . ' (403). The key must belong to an admin account, with full access or the admin:monitor:read scope.');
        }
        if ($status < 200 || $status >= 300) {
            throw new TracearrException('Silo answered ' . $status . ' for GET ' . $path . '.');
        }
        $body = $response->json();

        return is_array($body) ? $body : [];
    }
}
