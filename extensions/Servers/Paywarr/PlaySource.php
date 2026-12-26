<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * Where Paywarr learns what is watched: Tracearr (Plex, Jellyfin, Emby,
 * Silo) or Tautulli (Plex only). Rows use Tracearr's field names; Tautulli's
 * are translated (see TautulliClient). Chosen in Settings → Connections.
 */
interface PlaySource
{
    /** "Tracearr" or "Tautulli", for messages. */
    public function name(): string;

    /** The media servers it watches: server_id, server_name, server_type, status ("up", "down", "unknown"), historical. */
    public function servers(): array;

    /** Every stream now: id, server_type, server_name, username, media_title, show_title, started_at, device, product, player. */
    public function streams(): array;

    /** Stops a stream; $reason is shown on the screen where the server can. */
    public function terminate(string $sessionId, string $reason): void;

    /** Plays since $since, newest first: server_type, user.username, media_type, media_title, show_title, duration_ms, watched, started_at, ... */
    public function history(int $since, int $max = 3000): array;

    /** Rule breaks (e.g. sharing) since $since; [] where the source has none. */
    public function violations(int $since, int $max = 500): array;

    /** Movies and shows added since $since, newest first: title, year, media_type, added_at, server_type, ... */
    public function recentlyAdded(int $since, int $max = 300): array;

    /** Episodes added since $since: title, server_type, grandparent_rating_key (the show), added_at. */
    public function recentlyAddedEpisodes(int $since, int $max = 1000): array;

    /** Per library: library_id, server_id, server_type, movie/show/episode counts, total_file_size, resolutions. */
    public function libraries(): array;

    /** Identities with their accounts: id, accounts[server_id, server_type, username, removed_at]. */
    public function users(): array;

    /** windows (last_7, last_30, all_time: plays, watch_time_ms) and top_genres. */
    public function userStats(string $id): array;

    /** One identity's latest plays, newest first. */
    public function userHistory(string $id, int $max = 200): array;

    /**
     * Plays per day (Y-m-d => count) of one identity over the last $days days,
     * from the source's own daily totals; null when it has none.
     */
    public function dailyPlays(string $id, int $days): ?array;

    /** Movies or shows one identity watched: title, plays, episodes_watched, episode_count, last_watched_day, watched_state. */
    public function watchedMedia(string $id, string $type): array;

    /** @return array{body: string, type: string}|null a poster by a path this source gave; null when it is not one */
    public function poster(string $path): ?array;

    /** Whether $path is a poster path of this kind (checked before it is listed). */
    public static function isPosterPath(string $path): bool;
}
