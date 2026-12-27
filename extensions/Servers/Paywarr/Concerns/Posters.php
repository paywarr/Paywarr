<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use App\Helpers\ExtensionHelper;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\Paywarr\CustomerPage;
use Paymenter\Extensions\Servers\Paywarr\OwnClient;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\TautulliClient;
use Paymenter\Extensions\Servers\Paywarr\TracearrClient;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;
use Throwable;

/**
 * Posters: "Continue watching", "New on the server" and "Popular now" on the
 * customer's My page, and for visitors (with "Show the selection to
 * visitors") a wall of posters without titles on the front page and on
 * /catalog. From Tracearr (Plex, Jellyfin, Emby) or Tautulli (Plex), and Silo. The images are
 * served by Paywarr (/paywarr/poster/{key}), only to those it has shown them to, so
 * Tracearr, Tautulli and the media servers are never exposed. Part of Wizarr.
 */
trait Posters
{
    /** A poster path Tracearr or Tautulli gave, which Paywarr may list. */
    public static function isPosterPath(string $path): bool
    {
        return PlaySources::isPosterPath($path);
    }

    /** The poster path for a title from recentlyAdded() (Tracearr's image proxy, or Tautulli's own); null without an ID. */
    public static function addedPosterPath(array $row): ?string
    {
        if (TautulliClient::isPosterPath(preg_replace('/^\d+~/', '', (string) ($row['poster_url'] ?? '')))) {
            return (string) $row['poster_url'];
        }
        $id = (string) ($row['rating_key'] ?? '');
        $server = (string) ($row['server_id'] ?? '');
        if ($id === '' || $server === '') {
            return null;
        }
        $path = match (strtolower((string) ($row['server_type'] ?? ''))) {
            'plex' => '/library/metadata/' . $id . '/thumb',
            'silo' => '/content/' . $id . '/poster',
            default => '/Items/' . $id . '/Images/Primary',
        };

        // A second Tracearr's row carries its number (PlaySources): the path goes back to that one.
        [$from, $server] = preg_match('/^(\d+~)(.*)$/s', $server, $m) ? [$m[1], $m[2]] : ['', $server];

        return $from . '/api/v1/images/proxy?' . http_build_query(['server' => $server, 'url' => $path, 'width' => 300, 'height' => 450, 'fallback' => 'poster']);
    }

    /** The media server's ID of a title: the show for an episode, else the title itself. */
    public static function titleId(array $row): string
    {
        return (string) (($row['media_type'] ?? '') === 'episode' ? ($row['grandparent_rating_key'] ?? '') : ($row['rating_key'] ?? ''));
    }

    /**
     * Where a poster opens: the title itself on Jellyfin and Silo, else the
     * server's start page ($base; Plex and Emby need IDs Paywarr doesn't have).
     */
    public static function titleLink(array $item, string $base): string
    {
        $id = (string) ($item['id'] ?? '');
        $parts = parse_url($base);
        if ($id === '' || empty($parts['host'])) {
            return $base;
        }
        $root = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return match ($item['server_type'] ?? '') {
            'jellyfin' => $root . preg_replace('~/web(/.*)?$~', '', $path) . '/web/index.html#/details?id=' . rawurlencode($id),
            'silo' => $root . '/item/' . rawurlencode($id),
            default => $base,
        };
    }

    public static function posterKey(string $path): string
    {
        return substr(hash('sha256', $path), 0, 16);
    }

    /** The items with the key their picture is asked for by. */
    private static function keyPosters(array $items): array
    {
        return array_map(fn (array $item) => $item + ['key' => self::posterKey($item['path'])], $items);
    }

    /**
     * Lets a customer (their ID), or everyone ("public"), fetch these pictures: key => path. Written when
     * they are shown, and only then: nobody can ask for a picture they were not given (posterImage()).
     */
    private static function givePictures(string $to, array $paths): void
    {
        $had = (array) Cache::get('paywarr:pictures:' . $to, []);
        $all = array_slice(array_diff_key($had, $paths) + $paths, -600, null, true);
        // Written again after half a day also when nothing is new, so a page that stays open keeps its pictures.
        if (array_diff_key($paths, $had) !== [] || Cache::add('paywarr:pictures:kept:' . $to, 1, 43200)) {
            Cache::put('paywarr:pictures:' . $to, $all, 2 * 86400);
        }
    }

    /** Widths a backdrop is made in: a phone's and a computer's. */
    private const BACKDROP_WIDTHS = [720, 1440];

    /**
     * The path of a title's wide picture, without its width: "art:SERVER:ID", from the media server itself (Tracearr
     * passes on posters only), or through Tautulli. Null when it is not certain which server has it, and for Silo,
     * which does not say where its wide pictures are.
     */
    private function backdropPath(array $play): ?string
    {
        $id = self::titleId($play);
        $type = strtolower((string) ($play['server_type'] ?? ''));
        if (!in_array($type, ['plex', 'jellyfin', 'emby'], true) || !preg_match('/^[A-Za-z0-9-]{1,64}$/', $id)) {
            return null;
        }
        if (preg_match('/^((?:\d+~)?tautulli):/', (string) ($play['poster_url'] ?? ''), $m)) {
            return ctype_digit($id) ? "$m[1]-art:$id" : null;
        }
        $identity = array_search((string) ($play['server_id'] ?? ''), array_map(fn ($link) => $link['id'], $this->playServers()), true);
        $record = $identity === false ? null : ($this->shopServers()[$identity]['record'] ?? null);

        return $record === null ? null : 'art:' . $record . ':' . $id;
    }

    /**
     * The most watched titles of the last 7 days (each title once, by how
     * many people watched it), from Tracearr's history.
     */
    public static function popularTitles(array $plays, int $limit = 20): array
    {
        $titles = [];
        foreach ($plays as $p) {
            $poster = (string) ($p['poster_url'] ?? '');
            $title = (string) (($p['media_type'] ?? '') === 'episode' ? ($p['show_title'] ?? '') : ($p['media_title'] ?? ''));
            if ($title === '' || !self::isPosterPath($poster) || ($p['media_type'] ?? '') === 'track') {
                continue;
            }
            $key = strtolower($title . '|' . ($p['server_id'] ?? $p['server_type'] ?? '') . '|' . ($p['library_id'] ?? ''));
            $titles[$key] ??= ['title' => $title, 'year' => ($p['media_type'] ?? '') === 'movie' ? ($p['year'] ?? null) : null, 'type' => ($p['media_type'] ?? '') === 'episode' ? 'show' : 'movie',
                'server_type' => strtolower((string) ($p['server_type'] ?? '')), 'server_id' => $p['server_id'] ?? null,
                'library_id' => $p['library_id'] ?? null, 'path' => $poster, 'id' => self::titleId($p), 'people' => []];
            $titles[$key]['people'][strtolower((string) ($p['user']['username'] ?? ''))] = true;
        }
        uasort($titles, fn ($a, $b) => count($b['people']) <=> count($a['people']));

        return array_values(array_map(fn ($t) => array_diff_key($t, ['people' => 1]) + ['count' => count($t['people'])], array_slice($titles, 0, $limit)));
    }

    /**
     * "Because you watched": the customer's latest title, and what others
     * who watched it (or else anything the customer watched) also watched,
     * most shared first, without what the customer has seen. From Tracearr's
     * plays of everyone. Returns ['seed' => title|null, 'items' => [...]].
     */
    public static function recommendFor(array $plays, array $accounts, int $limit = 20): array
    {
        $byUser = [];
        $titles = [];
        $mine = [];
        $latest = null;
        foreach ($plays as $p) {
            $poster = (string) ($p['poster_url'] ?? '');
            $title = (string) (($p['media_type'] ?? '') === 'episode' ? ($p['show_title'] ?? '') : ($p['media_title'] ?? ''));
            if ($title === '' || ($p['media_type'] ?? '') === 'track') {
                continue;
            }
            $key = strtolower($title . '|' . ($p['server_id'] ?? $p['server_type'] ?? '') . '|' . ($p['library_id'] ?? ''));
            $who = strtolower((string) ($p['server_type'] ?? '')) . '|' . strtolower((string) ($p['user']['username'] ?? ''));
            if (self::isPosterPath($poster)) {
                $titles[$key] ??= ['title' => $title, 'type' => ($p['media_type'] ?? '') === 'episode' ? 'show' : 'movie',
                    'server_type' => strtolower((string) ($p['server_type'] ?? '')), 'server_id' => $p['server_id'] ?? null,
                'library_id' => $p['library_id'] ?? null, 'path' => $poster, 'id' => self::titleId($p)];
            }
            if (self::ownsDeviceRow($accounts, $p, (string) ($p['user']['username'] ?? ''))) {
                $mine[$key] = true;
                $at = strtotime((string) ($p['started_at'] ?? '')) ?: 0;
                if ($latest === null || $at > $latest[1]) {
                    $latest = [$key, $at, $title];
                }
            } else {
                $byUser[$who][$key] = true;
            }
        }
        if (!$mine) {
            return ['seed' => null, 'items' => []];
        }
        $score = function (array $seeds) use ($byUser, $mine, $titles) {
            $scores = [];
            foreach ($byUser as $seen) {
                $overlap = count(array_intersect_key($seen, $seeds));
                if ($overlap === 0) {
                    continue;
                }
                foreach (array_diff_key($seen, $mine) as $key => $_) {
                    if (isset($titles[$key])) {
                        $scores[$key] = ($scores[$key] ?? 0) + $overlap;
                    }
                }
            }
            arsort($scores);

            return array_keys($scores);
        };
        $keys = $score([$latest[0] => true]);
        $seed = $latest[2];
        if (count($keys) < 4) {
            $keys = array_values(array_unique([...$keys, ...$score($mine)]));
        }

        return ['seed' => $keys ? $seed : null, 'items' => array_map(fn ($k) => $titles[$k], array_slice($keys, 0, $limit))];
    }

    /** "Because you watched" for a customer (kept an hour; everyone's plays of 90 days, kept 6 hours). */
    public function recommendations($user): array
    {
        return Cache::remember('paywarr:recs:v4:' . $user->id, 3600, function () use ($user) {
            $source = $this->playSource();
            if ($source === null) {
                return ['seed' => null, 'items' => []];
            }
            $accounts = $this->deviceAccounts($this->dashboardServices($user));
            if (!$accounts) {
                return ['seed' => null, 'items' => []];
            }
            try {
                $plays = Shared::get(Shared::PLAYS_90, 6 * 3600, fn () => $source->history(time() - 90 * 86400, 20000));
            } catch (Throwable $e) {
                return ['seed' => null, 'items' => []];
            }
            $recs = self::recommendFor($plays, $accounts);
            $recs['items'] = self::keyPosters($recs['items']);

            return $recs;
        });
    }

    /** Half-watched titles of the customer's plays: the latest per title, between 3% and 90%. */
    public static function continueTitles(array $plays, int $limit = 12): array
    {
        $titles = [];
        foreach ($plays as $p) {
            $percent = (float) ($p['percent'] ?? 0);
            $key = strtolower(($p['show'] ?? '') . '|' . $p['title']);
            if (isset($titles[$key])) {
                continue;
            }
            $titles[$key] = $percent >= 3 && $percent <= 90 && empty($p['watched']) ? $p : false;
        }

        return array_slice(array_values(array_filter($titles)), 0, $limit);
    }

    /** What was played lately, also to the end: each title once a day, the latest first. */
    public static function seenTitles(array $plays, int $since, int $limit = 24): array
    {
        $seen = [];
        foreach ($plays as $p) {
            if ($p['at'] >= $since && $p['path'] !== '' && $p['percent'] >= 3) {
                $seen[strtolower(($p['show'] ?? '') . '|' . $p['title']) . date('Ymd', $p['at'])] ??= $p;
            }
        }

        return array_slice(array_values($seen), 0, $limit);
    }

    /** New and popular titles for everyone, kept an hour. */
    public function shelves(): array
    {
        $ask = function () {
            $new = [];
            $popular = [];
            $failed = [];
            $source = $this->playSource();
            if ($source !== null) {
                try {
                    foreach ($source->recentlyAdded(time() - 45 * 86400, 120) as $row) {
                        if (($path = self::addedPosterPath($row)) !== null) {
                            $new[] = ['title' => (string) ($row['title'] ?? ''), 'year' => $row['year'] ?? null, 'type' => (string) $row['media_type'],
                                'server_type' => strtolower((string) ($row['server_type'] ?? '')), 'server_id' => $row['server_id'] ?? null,
                                'library_id' => $row['library_id'] ?? null, 'path' => $path, 'id' => self::titleId($row)];
                        }
                    }
                } catch (Throwable $e) {
                    $failed[] = $e; // Without new titles.
                }
                try {
                    $popular = self::popularTitles($source->history(time() - 7 * 86400, 3000));
                } catch (Throwable $e) {
                    $failed[] = $e; // Without popular titles.
                }
                if (count($failed) === 2) {
                    throw $failed[0];
                }
            }

            return ['new' => self::keyPosters($new), 'popular' => self::keyPosters($popular)];
        };
        try {
            return Shared::get(Shared::SHELVES, 3600, $ask);
        } catch (Throwable) {
            return ['new' => [], 'popular' => []];
        }
    }

    /** The customer's half-watched titles. */
    public function continueWatching($user): array
    {
        return $this->myPlays($user)['continue'];
    }

    /** The customer's plays (Tracearr, and Silo itself when Tracearr doesn't watch it): "continue" and "seen", the last week. Kept 10 minutes. */
    private function myPlays($user): array
    {
        $key = 'paywarr:plays:v3:' . $user->id;
        $kept = Cache::remember($key, 600, function () use ($user) {
            $plays = [];
            $unread = false;
            $services = $this->dashboardServices($user);
            if ($this->playSource() !== null) {
                try {
                    $accounts = $this->deviceAccounts($services);
                    foreach ($accounts ? $this->recentPlays() : [] as $p) {
                        if (!self::ownsDeviceRow($accounts, $p, (string) ($p['user']['username'] ?? ''))) {
                            continue;
                        }
                        $poster = (string) ($p['poster_url'] ?? '');
                        $length = (int) ($p['total_duration_ms'] ?? 0);
                        $plays[] = ['server' => (string) ($p['server_name'] ?? ''), 'season' => $p['season_number'] ?? null, 'episode' => $p['episode_number'] ?? null,
                            'left' => $length > 0 && isset($p['progress_ms']) ? max(0, $length - (int) $p['progress_ms']) : null, 'title' => (string) ($p['media_title'] ?? ''), 'show' => (string) ($p['show_title'] ?? ''), 'type' => (string) ($p['media_type'] ?? ''),
                            'server_type' => strtolower((string) ($p['server_type'] ?? '')), 'percent' => (float) ($p['percent_complete'] ?? 0), 'watched' => !empty($p['watched']),
                            'path' => self::isPosterPath($poster) ? $poster : '', 'art' => $this->backdropPath($p), 'id' => (string) ($p['rating_key'] ?? ''), 'at' => strtotime((string) ($p['started_at'] ?? '')) ?: 0];
                    }
                } catch (Throwable $e) {
                    $unread = true;
                }
            }
            foreach ($this->siloUsers($services) as $silo) {
                try {
                    foreach ($silo['client']->watchHistory($silo['id'], 50) as $p) {
                        $duration = (float) ($p['duration_seconds'] ?? 0);
                        $end = min($duration, (float) ($p['end_position_seconds'] ?? 0));
                        $item = (string) ($p['media_item_id'] ?? '');
                        $plays[] = ['server' => $silo['server'], 'season' => $p['season_number'] ?? null, 'episode' => $p['episode_number'] ?? null, 'left' => $duration > 0 ? (int) round(1000 * ($duration - $end)) : null,
                            'title' => (string) ($p['media_title'] ?? ''), 'show' => (string) ($p['series_title'] ?? ''), 'type' => (string) ($p['media_type'] ?? ''), 'server_type' => 'silo',
                            'percent' => $duration > 0 ? 100 * $end / $duration : 0, 'watched' => !empty($p['completed']),
                            'path' => $item !== '' ? 'silo:' . $silo['record'] . ':' . $item : '', 'id' => $item, 'at' => strtotime((string) ($p['started_at'] ?? '')) ?: 0];
                    }
                } catch (Throwable $e) {
                    $unread = true;
                    Log::info('Paywarr: what a user has started was not read from server ' . $silo['record'] . ': ' . $e->getMessage());
                }
            }
            $own = $this->ownWatching($services);
            array_push($plays, ...$own['resume']);
            usort($plays, fn ($a, $b) => $b['at'] <=> $a['at']);

            return ['unread' => $unread || $own['unread'], 'next' => self::keyPosters($own['next']), 'continue' => self::keyPosters(self::continueTitles($plays)), 'seen' => self::keyPosters(self::seenTitles($plays, time() - 8 * 86400))];
        });
        if ($kept['unread'] && Cache::add($key . ':unread', 1, 60)) {
            Cache::put($key, $kept, 60); // Asked again soon.
        }

        return $kept;
    }

    /**
     * The customer's users on Silo that Silo itself is asked about: every one whose server the play source does not watch, or
     * not right now. By Silo's own number and the server, never the name.
     *
     * @return array<int, array{client: SiloClient, connection: string, record: int, id: int, server: string}>
     */
    private function siloUsers(iterable $services): array
    {
        $found = [];
        foreach ($services as $service) {
            $properties = ExtensionHelper::getServiceProperties($service);
            foreach ($properties as $key => $value) {
                if ($key !== self::PROP_USERS && !str_starts_with((string) $key, self::PROP_USERS . ':')) {
                    continue;
                }
                $users = array_filter($this->parseUsers((string) $value), fn ($u) => strtolower($u['type']) === 'silo');
                $suffix = substr((string) $key, strlen(self::PROP_USERS));
                if (!$users || $this->siloIsWatched($service, $suffix, $properties)) {
                    continue;
                }
                $ext = $this->forServiceServer($service);
                $record = (int) ($service->product->server_id ?? 0);
                if ((int) ltrim($suffix, ':') > self::ADDITIONAL_SERVER_OFFSET) {
                    $record = (int) ltrim($suffix, ':') - self::ADDITIONAL_SERVER_OFFSET;
                    $ext = $this->grantServer($service, $suffix, $properties)[0] !== '' ? $ext->additionalConnections()[$record]['ext'] : null;
                }
                $client = $ext?->isSilo() ? $ext->primaryClient() : null;
                if (!$client instanceof SiloClient) {
                    continue; // its server is another kind by now, or gone
                }
                foreach ($users as $user) {
                    $found[$ext->connectionIdentity() . '|' . $user['id']] = ['client' => $client, 'connection' => $ext->connectionIdentity(), 'record' => $record, 'id' => (int) $user['id'],
                        'server' => trim((string) ($properties[self::PROP_SERVER_LABEL . $suffix] ?? '')) ?: 'Silo'];
                }
            }
        }

        return array_values($found);
    }

    /** Whether the play source answers and watches the Silo of this grant. */
    private function siloIsWatched(Service $service, string $suffix, array $properties): bool
    {
        $watched = array_filter($this->playSourceServers() ?? [], fn ($row) => empty($row['historical']) && strtolower((string) ($row['server_type'] ?? '')) === 'silo');

        return $watched && array_intersect($this->serverMarks($service, $suffix, $properties), array_merge(...array_map(self::rowMarks(...), array_values($watched)))) !== [];
    }

    /**
     * What the shop's own Jellyfin servers keep for the customer's users: "resume" as plays (the latest of a title wins,
     * whoever reported it) and "next", one episode for each series. The user is Jellyfin's own ID, never the name.
     */
    private function ownWatching(iterable $services): array
    {
        $found = ['resume' => [], 'next' => [], 'unread' => false];
        foreach ($services as $service) {
            if (($service->status ?? '') !== 'active') {
                continue;
            }
            $properties = ExtensionHelper::getServiceProperties($service);
            foreach ($properties as $key => $value) {
                if ($key !== self::PROP_USERS && !str_starts_with((string) $key, self::PROP_USERS . ':')) {
                    continue;
                }
                $users = array_filter($this->parseUsers((string) $value), fn ($u) => strtolower($u['type']) === 'jellyfin');
                $suffix = substr((string) $key, strlen(self::PROP_USERS));
                $identity = $users ? $this->grantServer($service, $suffix, $properties)[0] : '';
                $label = trim((string) ($properties[self::PROP_SERVER_LABEL . $suffix] ?? ''));
                $record = $identity !== '' ? ($this->shopServers()[$identity]['record'] ?? null) : null;
                $client = $record !== null ? $this->instanceForServer($record)->ownClient() : null;
                foreach ($client ? $users : [] as $user) {
                    try {
                        $watching = $client->watching((int) $user['id']);
                        foreach (['resume', 'next'] as $kind) {
                            array_push($found[$kind], ...array_map(fn ($item) => self::jellyfinItem($item, $record, $label), $watching[$kind]));
                        }
                        if ($watching['unread']) {
                            $found['unread'] = true;
                            Log::info('Paywarr: a Jellyfin watch list was unavailable on server ' . $record . '.');
                        }
                    } catch (Throwable $e) {
                        // 404: a user it does not know, or a Jellyfin from before 10.9. That is an answer.
                        $found['unread'] = $found['unread'] || !($e instanceof WizarrException) || !$e->isNotFound();
                        Log::info('Paywarr: what a user has started was not read from server ' . $record . ': ' . $e->getMessage());
                    }
                }
            }
        }

        return $found;
    }

    /** An item of Jellyfin's as a play. Its times are in ticks of 100 nanoseconds. */
    public static function jellyfinItem(array $item, int $record, string $server): array
    {
        $episode = ($item['Type'] ?? '') === 'Episode';
        $id = (string) $item['Id'];
        $title = $episode && preg_match('/^[A-Za-z0-9-]{1,64}$/', (string) ($item['SeriesId'] ?? '')) ? (string) $item['SeriesId'] : $id;
        $length = intdiv((int) ($item['RunTimeTicks'] ?? 0), 10000);
        $at = intdiv((int) ($item['UserData']['PlaybackPositionTicks'] ?? 0), 10000);

        return ['server' => $server !== '' ? $server : 'Jellyfin', 'server_type' => 'jellyfin', 'type' => $episode ? 'episode' : 'movie',
            'title' => (string) ($item['Name'] ?? ''), 'show' => $episode ? (string) ($item['SeriesName'] ?? '') : '', 'year' => $item['ProductionYear'] ?? null,
            'season' => $episode ? ($item['ParentIndexNumber'] ?? null) : null, 'episode' => $episode ? ($item['IndexNumber'] ?? null) : null,
            'left' => $length > 0 ? max(0, $length - $at) : null, 'percent' => $length > 0 ? 100 * min(1, $at / $length) : 0.0, 'watched' => !empty($item['UserData']['Played']),
            'path' => 'cover:' . $record . ':' . $title, 'art' => 'art:' . $record . ':' . $title, 'id' => $id, 'at' => strtotime((string) ($item['UserData']['LastPlayedDate'] ?? '')) ?: 0];
    }

    /** The media server Paywarr itself keeps the users on, when that is what this server is. */
    private function ownClient(): ?OwnClient
    {
        $client = $this->isOwn() ? $this->primaryClient() : null;

        return $client instanceof OwnClient ? $client : null;
    }

    /**
     * GET /paywarr/poster/{key}: a picture the signed-in customer was shown, or one of the selection for visitors.
     * Who asks is checked before what is kept. The bytes are kept a day, for everyone who may see them.
     */
    public function posterImage($key)
    {
        $public = $this->showcaseOn() ? (Cache::get('paywarr:pictures:public', [])[(string) $key] ?? null) : null;
        $path = $public ?? (Auth::check() ? (Cache::get('paywarr:pictures:' . Auth::id(), [])[(string) $key] ?? null) : null);
        if (!is_string($path)) {
            abort(404);
        }
        $image = Cache::remember('paywarr:poster:' . $key, 86400, function () use ($path) {
            $found = $this->fetchPicture($path);

            return $found && strlen($found['body']) <= 4 * 1048576 ? ['type' => $found['type'], 'body' => base64_encode($found['body'])] : false;
        });
        if (!$image) {
            // Tracearr had no image (it answers with a placeholder): left out from now on.
            Cache::put('paywarr:posters:bad', [(string) $key => true] + Cache::get('paywarr:posters:bad', []), 86400);
            abort(404);
        }

        return response(base64_decode($image['body']), 200, ['Content-Type' => $image['type'], 'Cache-Control' => ($public !== null ? 'public' : 'private') . ', max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array{body: string, type: string}|null */
    private function fetchPicture(string $path): ?array
    {
        if (str_starts_with($path, 'art:')) {
            [, $server, $item, $width] = explode(':', $path, 4);

            return $this->instanceForServer((int) $server)->backdropOf($item, (int) $width);
        }
        if (str_starts_with($path, 'cover:')) {
            [, $server, $item] = explode(':', $path, 3);

            return $this->instanceForServer((int) $server)->ownClient()?->cover($item);
        }
        if (str_starts_with($path, 'silo:')) {
            [, $server, $item] = explode(':', $path, 3);

            return $this->instanceForServer((int) $server)->client()->poster($item);
        }

        return $this->playSource()?->poster($path);
    }

    private function backdropOf(string $id, int $width): ?array
    {
        return $this->ownClient()?->backdrop($id, $width);
    }

    private function posterSrc(string $key): string
    {
        try {
            return route('extensions.wizarr.poster', ['key' => $key]);
        } catch (Throwable $e) {
            return url('/paywarr/poster/' . $key);
        }
    }

    /**
     * A row of posters that scrolls sideways. $titles: show the title (and a
     * progress bar for "Continue watching").
     */
    private function posterRow(string $title, array $items, bool $titles = true): string
    {
        if (!$items) {
            return '';
        }
        $e = fn ($v) => e((string) $v);
        $html = '<section style="grid-column:1/-1"><h2 style="font-size:1.15rem;font-weight:700;margin:.4rem 0 .7rem">' . $e($title) . '</h2>'
            . '<div style="display:flex;gap:.8rem;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:.5rem;-webkit-overflow-scrolling:touch">';
        foreach ($items as $item) {
            $url = (string) ($item['url'] ?? '');
            $label = $item['type'] === 'episode' && ($item['show'] ?? '') !== '' ? $item['show'] : $item['title'];
            $card = (empty($item['src']) ? '' : '<img src="' . $e($item['src']) . '" alt="' . ($titles ? $e($label) : '') . '" loading="lazy" onerror="this.remove()" style="width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:.7rem;background:rgba(127,127,127,.18);display:block">')
                . (isset($item['percent']) ? '<div style="height:4px;border-radius:4px;background:rgba(127,127,127,.3);margin-top:.35rem;overflow:hidden"><div style="height:100%;width:' . (int) $item['percent'] . '%;background:#0891b2"></div></div>' : '')
                . ($titles ? '<div style="font-size:.85rem;font-weight:600;margin-top:.35rem;line-height:1.25;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">' . $e($label) . '</div>' : '')
                . ($titles && ($item['count'] ?? 0) > 1 ? '<div style="font-size:.78rem;opacity:.7">👀 ' . $e(self::t(':n watched it this week', ['n' => (int) $item['count']])) . '</div>' : '');
            $html .= '<' . ($url !== '' ? 'a href="' . $e($url) . '" target="_blank"' : 'div') . ' style="flex:0 0 8.5rem;scroll-snap-align:start">' . $card . '</' . ($url !== '' ? 'a' : 'div') . '>';
        }

        return $html . '</div></section>';
    }

    /**
     * The customer's shelves, only titles from their own libraries: "continue",
     * "next" (the next episode of a series, from Jellyfin), "seen" (the last week, "at"), "because" (title, items), "new" and "popular". Every item has its
     * picture ("src") and, where the customer can open it, "url";
     * "direct": it opens at the title, else at the server's start page.
     */
    private function posterShelves($user, array $openLinks, array $catalog, array $connectionTypes): array
    {
        $links = [];
        foreach ($openLinks as $link) {
            foreach (['plex', 'jellyfin', 'emby', 'silo'] as $type) {
                if (stripos($link['label'], $type) !== false) {
                    $links[$type] ??= $link['url'];
                }
            }
        }
        $types = array_count_values($connectionTypes);
        if (count($openLinks) === 1 && count($connectionTypes) === 1) {
            $links += [(string) reset($connectionTypes) => $openLinks[0]['url']];
        }
        foreach ($types as $type => $count) {
            if ($count > 1) {
                unset($links[$type]);
            }
        }

        $allowed = [];
        foreach ($catalog as $library) {
            $allowed[(string) $library['server_id']][(string) $library['library_id']] = true;
        }
        $inCatalog = fn (array $items) => array_values(array_filter($items, fn ($item) => isset(
            $allowed[(string) ($item['server_id'] ?? '')][(string) ($item['library_id'] ?? '')],
        )));
        $all = $allowed && ($this->showsMedia('new') || $this->showsMedia('popular')) ? $this->shelves() : ['new' => [], 'popular' => []];
        $recs = $allowed && $this->showsMedia('because') ? $this->recommendations($user) : ['seed' => null, 'items' => []];
        $bad = Cache::get('paywarr:posters:bad', []);
        $shelf = fn (array $items, int $limit, bool $requireArtwork = true) => array_map(function (array $item) use ($links, $bad) {
            $base = $links[$item['server_type'] ?? ''] ?? '';
            $url = $base === '' ? '' : self::titleLink($item, $base);
            $src = $item['path'] !== '' && !isset($bad[$item['key']]) ? $this->posterSrc($item['key']) : null;

            return $item + ['src' => $src, 'url' => $url, 'direct' => $url !== $base];
        }, self::usablePosters($items, $requireArtwork ? $bad : [], $limit));
        $on = fn (string $part, callable $items) => $this->showsMedia($part) ? $items() : [];

        $shelves = [
            'continue' => $on('continue', fn () => array_map(fn (array $item) => $this->withBackdrop($item, $bad), $shelf($this->continueWatching($user), 12, requireArtwork: false))),
            // A server of the shop's own did not say what the customer started.
            'unread' => $this->showsMedia('continue') && $this->myPlays($user)['unread'],
            'next' => $on('continue', fn () => $shelf($this->myPlays($user)['next'], 12)),
            'seen' => $on('continue', fn () => $shelf($this->myPlays($user)['seen'], 24)),
            'because' => ['title' => (string) $recs['seed'], 'items' => $recs['seed'] !== null ? $shelf($inCatalog($recs['items']), 20) : []],
            'new' => $on('new', fn () => $shelf($inCatalog($all['new']), 20)),
            'popular' => $on('popular', fn () => $shelf($inCatalog($all['popular']), 20)),
        ];
        $shown = array_merge($shelves['continue'], $shelves['next'], $shelves['seen'], $shelves['because']['items'], $shelves['new'], $shelves['popular']);
        self::givePictures((string) $user->id, array_merge(array_column(array_filter($shown, fn ($item) => !empty($item['src'])), 'path', 'key'), ...array_column($shown, 'arts')));

        return $shelves;
    }

    /** "backdrop" (address) and "backdropSet" (for srcset); null when the title has no wide picture. */
    private function withBackdrop(array $item, array $bad): array
    {
        $arts = [];
        foreach (isset($item['art']) ? self::BACKDROP_WIDTHS : [] as $width) {
            $arts[self::posterKey($item['art'] . ':' . $width)] = $item['art'] . ':' . $width;
        }
        $src = array_map(fn ($key) => $this->posterSrc((string) $key), array_keys($arts));
        $has = $arts !== [] && !array_intersect_key($bad, $arts);

        return ['backdrop' => $has ? $src[0] : null, 'backdropSet' => $has ? implode(', ', array_map(fn ($at, $width) => "$at {$width}w", $src, self::BACKDROP_WIDTHS)) : null, 'arts' => $has ? $arts : []] + $item;
    }

    /** The shelves on the classic dashboard. */
    private function hubPosterRows(array $shelves): string
    {
        if (!$shelves) {
            return '';
        }

        return $this->posterRow(self::t('Continue watching'), $shelves['continue'])
            . $this->posterRow(self::t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items'])
            . $this->posterRow(self::t('New on the server'), $shelves['new'])
            . $this->posterRow(self::t('Popular now'), $shelves['popular']);
    }

    public function showcaseOn(): bool
    {
        return $this->truthy($this->anyServer('showcase')->config('showcase') ?? false);
    }

    /** Posters for visitors: new and popular together, each once, without titles. */
    private function showcasePosters(int $limit): array
    {
        $shelves = $this->shelves();
        $posters = self::usablePosters(array_merge($shelves['popular'], $shelves['new']), Cache::get('paywarr:posters:bad', []), $limit);
        self::givePictures('public', array_column($posters, 'path', 'key'));

        return $posters;
    }

    /** The addresses of a few of them, for a design; none when the selection is not for visitors. */
    public function showcaseImages(int $limit): array
    {
        try {
            return $this->showcaseOn() ? array_map(fn ($i) => $this->posterSrc($i['key']), $this->showcasePosters($limit)) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Each title once (the same movie on Jellyfin and Emby is one poster),
     * leaving out posters that had no image; another server's copy of the
     * title takes its place.
     */
    public static function usablePosters(array $items, array $bad, int $limit): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            $title = strtolower(($item['type'] === 'episode' ? ($item['show'] ?? '') : '') . '|' . $item['title'] . '|' . ($item['year'] ?? ''));
            if (isset($bad[$item['key']]) || isset($seen[$title])) {
                continue;
            }
            $seen[$title] = true;
            $out[] = $item;
        }

        return array_slice($out, 0, $limit);
    }

    private function posterGrid(array $items, string $min = '6rem'): string
    {
        return '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(' . $min . ',1fr));gap:.7rem">'
            . implode('', array_map(fn ($i) => '<img src="' . e($this->posterSrc($i['key'])) . '" alt="" loading="lazy" onerror="this.remove()" style="width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:.7rem;background:rgba(127,127,127,.18)">', $items)) . '</div>';
    }

    private function catalogUrl(): string
    {
        try {
            return route('extensions.wizarr.catalog');
        } catch (Throwable $e) {
            return url('/catalog');
        }
    }

    /** The front page section (the "pages.home" hook). */
    public function renderShowcase(): array
    {
        try {
            if (!$this->showcaseOn() || !($posters = $this->showcasePosters(24))) {
                return [];
            }
        } catch (Throwable $e) {
            return [];
        }

        return ['view' => new HtmlString('<section class="container" style="margin:3rem auto">'
            . '<div style="display:flex;justify-content:space-between;align-items:flex-end;gap:1rem;flex-wrap:wrap;margin-bottom:1rem"><div><h2 style="font-size:1.8rem;font-weight:800">' . e(self::t('Something for everyone')) . '</h2>'
            . '<p style="opacity:.75">' . e(self::t('New movies and shows every week. Here is a taste of what\'s on.')) . '</p></div>'
            . '<a href="' . e($this->catalogUrl()) . '" class="border border-neutral rounded-lg px-4 py-2 font-semibold">' . e(self::t('See the whole selection')) . '</a></div>'
            . '<div style="display:flex;gap:.8rem;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:.6rem;-webkit-overflow-scrolling:touch">'
            . implode('', array_map(fn ($i) => '<img src="' . e($this->posterSrc($i['key'])) . '" alt="" loading="lazy" onerror="this.remove()" style="flex:0 0 9rem;width:9rem;aspect-ratio:2/3;object-fit:cover;border-radius:.8rem;scroll-snap-align:start;background:rgba(127,127,127,.18)">', $posters))
            . '</div></section>')];
    }

    /** GET /catalog: walls of posters for visitors, movies and shows apart. */
    public function catalogPage()
    {
        if (!$this->showcaseOn()) {
            abort(404);
        }
        $all = $this->showcasePosters(200);
        $pictures = fn (bool $movies) => array_map(fn ($i) => $this->posterSrc($i['key']), array_values(array_filter($all, fn ($i) => ($i['type'] === 'movie') === $movies)));

        return CustomerPage::show('catalog', self::t('The selection'), ['groups' => [self::t('Movies') => $pictures(true), self::t('Shows') => $pictures(false)], 'shop' => $this->shopUrl()]);
    }
}
