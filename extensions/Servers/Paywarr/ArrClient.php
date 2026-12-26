<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ArrClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 15,
        private readonly string $version = 'v3', // Lidarr and Prowlarr have v1.
    ) {}

    /** appName ("Sonarr") and version. */
    public function status(): array
    {
        return $this->call('get', 'system/status');
    }

    /** Where Radarr or Sonarr keeps its titles: path => path. @return array<string, string> */
    public function rootFolders(): array
    {
        $paths = array_values(array_filter(array_column($this->call('get', 'rootfolder'), 'path'), 'is_string'));

        return array_combine($paths, $paths);
    }

    /** GET /api/v3/calendar between two times; Sonarr with the series. */
    public function calendar(int $from, int $to): array
    {
        return $this->call('get', 'calendar', ['start' => gmdate('Y-m-d\TH:i:s\Z', $from), 'end' => gmdate('Y-m-d\TH:i:s\Z', $to), 'includeSeries' => 'true', 'unmonitored' => 'false']);
    }

    public function queue(): array
    {
        return $this->records('queue', 'queue', 500);
    }

    /** What was found, added or failed, newest first. */
    public function history(): array
    {
        return $this->records('history', 'history', 250, ['sortKey' => 'date', 'sortDirection' => 'descending']);
    }

    /** One page of a list, with only the IDs of the title each row is about. */
    private function records(string $path, string $what, int $size, array $query = []): array
    {
        $about = ['includeMovie' => 'true', 'includeSeries' => 'true', 'includeEpisode' => 'true'];
        $response = $this->call('get', $path, ['page' => 1, 'pageSize' => $size] + $query + $about);
        if (!is_array($response['records'] ?? null)) {
            throw new RuntimeException("Arr returned an invalid download $what.");
        }
        $keep = array_flip(['id', 'title', 'tmdbId', 'tvdbId', 'seasonNumber', 'episodeNumber']);
        $records = array_map(function ($row) use ($keep) {
            foreach (is_array($row) ? ['movie', 'series', 'episode'] : [] as $part) {
                if (is_array($row[$part] ?? null)) {
                    $row[$part] = array_intersect_key($row[$part], $keep);
                }
            }

            return $row;
        }, $response['records']);

        return ['records' => $records, 'total' => (int) ($response['totalRecords'] ?? count($records))];
    }

    /** The film or series as this server has it, by its public ID; null when it is not there. */
    public function known(string $type, int $id): ?array
    {
        $movie = $type === 'movie';
        $key = $movie ? 'tmdbId' : 'tvdbId';
        foreach ($this->call('get', $movie ? 'movie' : 'series', [$key => $id]) as $item) {
            if (is_array($item) && (int) ($item[$key] ?? 0) === $id && (int) ($item['id'] ?? 0) > 0) {
                $seasons = [];
                foreach ($movie ? [] : (array) ($item['seasons'] ?? []) as $season) {
                    $seasons[(int) ($season['seasonNumber'] ?? 0)] = [
                        'monitored' => (bool) ($season['monitored'] ?? false),
                        'files' => (int) ($season['statistics']['episodeFileCount'] ?? 0), 'aired' => (int) ($season['statistics']['episodeCount'] ?? 0),
                    ];
                }

                return ['id' => (int) $item['id'], 'title' => (string) ($item['title'] ?? ''), 'slug' => (string) ($item['titleSlug'] ?? ''), 'monitored' => (bool) ($item['monitored'] ?? false),
                    'file' => $movie ? (bool) ($item['hasFile'] ?? false) : null, 'released' => $movie && is_bool($item['isAvailable'] ?? null) ? $item['isAvailable'] : null, 'seasons' => $seasons];
            }
        }

        return null;
    }

    /** Looks for a title again: the film, the seasons asked for, or the whole series. */
    public function searchAgain(string $type, int $id, array $seasons = []): void
    {
        $commands = match (true) {
            $type === 'movie' => [['name' => 'MoviesSearch', 'movieIds' => [$id]]],
            $seasons === [] => [['name' => 'SeriesSearch', 'seriesId' => $id]],
            default => array_map(fn ($season) => ['name' => 'SeasonSearch', 'seriesId' => $id, 'seasonNumber' => $season], $seasons),
        };
        foreach ($commands as $command) {
            $this->call('post', 'command', $command);
        }
    }

    public function diskSpace(): array
    {
        $disks = $this->call('get', 'diskspace');
        if (!array_is_list($disks)) {
            throw new RuntimeException('Arr returned invalid disk space information.');
        }

        return $disks;
    }

    public function configuration(string $type): array
    {
        return $this->list(self::configurationPath($type));
    }

    /** Everything at a path that answers with a list, such as Prowlarr's indexers and health. */
    public function list(string $path): array
    {
        $items = $this->call('get', $path);
        if (!array_is_list($items)) {
            throw new RuntimeException('Arr returned an invalid list.');
        }

        return $items;
    }

    /** Read the complete current resource and keep every field outside the editor's changes. */
    public function updateConfiguration(string $type, int $id, array $fields): array
    {
        $path = self::configurationPath($type) . '/' . $id;
        $current = $this->call('get', $path);
        if (($current['id'] ?? null) !== $id || !is_string($current['name'] ?? null)) {
            throw new RuntimeException('The selected Arr configuration is unavailable.');
        }

        $allowed = $type === 'profile' ? ['name', 'minFormatScore'] : ['name', 'includeCustomFormatWhenRenaming'];
        $fields = array_intersect_key($fields, array_flip($allowed));
        $changed = array_filter($fields, fn ($value, $key) => $value !== ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH);
        if (!$changed) {
            return [];
        }

        $this->call('put', $path, array_replace($current, $changed));

        return ['before' => array_intersect_key($current, $changed), 'after' => $changed];
    }

    private static function configurationPath(string $type): string
    {
        return match ($type) {
            'profile' => 'qualityprofile',
            'format' => 'customformat',
            default => throw new RuntimeException('Unsupported Arr configuration.'),
        };
    }

    public function movies(string $term): array
    {
        return $this->call('get', 'movie/lookup', ['term' => $term]);
    }

    public function movie(int $tmdb): ?array
    {
        $movies = $this->call('get', 'movie', ['tmdbId' => $tmdb]);
        if (!array_is_list($movies)) {
            throw new RuntimeException('Radarr returned an invalid movie list.');
        }
        foreach ($movies as $movie) {
            if ((int) ($movie['tmdbId'] ?? 0) === $tmdb && is_bool($movie['hasFile'] ?? null)) {
                return $movie;
            }
            if ((int) ($movie['tmdbId'] ?? 0) === $tmdb) {
                throw new RuntimeException('Radarr did not report file availability.');
            }
        }

        return null;
    }

    public function requestMovie(int $tmdb, ?array $movie, string $root, int $profile): void
    {
        if ($movie !== null) {
            $id = (int) $movie['id'];
            if (empty($movie['monitored'])) {
                $movie['monitored'] = true;
                $this->call('put', 'movie/' . $id, $movie);
            }
            $this->call('post', 'command', ['name' => 'MoviesSearch', 'movieIds' => [$id]]);

            return;
        }

        $this->call('post', 'movie', [
            'tmdbId' => $tmdb, 'rootFolderPath' => $root, 'qualityProfileId' => $profile, 'monitored' => true,
            'minimumAvailability' => 'released', 'addOptions' => ['searchForMovie' => true],
        ]);
    }

    /** The poster of a title as Radarr or Sonarr names it, in the size of a card; only from the two sites they use. */
    public static function poster(array $title): ?string
    {
        foreach ((array) ($title['images'] ?? []) as $image) {
            $url = is_array($image) && ($image['coverType'] ?? '') === 'poster' ? (string) ($image['remoteUrl'] ?? '') : '';
            if (preg_match('~^https://(?:image\.tmdb\.org|artworks\.thetvdb\.com)/[A-Za-z0-9/._-]+$~D', $url)) {
                return str_replace('image.tmdb.org/t/p/original/', 'image.tmdb.org/t/p/w342/', $url);
            }
        }

        return null;
    }

    public function series(string $term): array
    {
        return array_values(array_filter($this->call('get', 'series'),
            fn (array $series) => !empty($series['monitored']) && mb_stripos((string) ($series['title'] ?? ''), $term) !== false));
    }

    public function monitoredSeries(int $id): ?array
    {
        $series = $this->call('get', 'series/' . $id, missingAllowed: true);

        return empty($series['monitored']) ? null : $series;
    }

    public function episodes(int $series): array
    {
        return $this->call('get', 'episode', ['seriesId' => $series]);
    }

    public function episode(int $id): ?array
    {
        $item = $this->call('get', 'episode/' . $id, missingAllowed: true);
        if ($item !== [] && ((int) ($item['id'] ?? 0) !== $id || !is_bool($item['hasFile'] ?? null))) {
            throw new RuntimeException('Sonarr did not report episode availability.');
        }

        return $item ?: null;
    }

    public function requestEpisode(array $episode): void
    {
        $id = (int) $episode['id'];
        if (empty($episode['monitored'])) {
            $this->call('put', 'episode/monitor', ['episodeIds' => [$id], 'monitored' => true]);
        }
        $this->call('post', 'command', ['name' => 'EpisodeSearch', 'episodeIds' => [$id]]);
    }

    private function call(string $method, string $path, array $data = [], bool $missingAllowed = false): array
    {
        $url = rtrim($this->baseUrl, '/') . '/api/' . $this->version . '/' . $path;
        try {
            $response = Http::withHeaders(['X-Api-Key' => $this->apiKey, 'Accept' => 'application/json'])->timeout($this->timeout)->withoutRedirecting()
                ->{$method}($url, $data);
        } catch (Throwable) {
            throw new RuntimeException('Could not reach the Arr server.');
        }
        if ($missingAllowed && $response->status() === 404) {
            return [];
        }
        if (!$response->successful()) {
            throw new RuntimeException('Arr ' . $method . ' ' . $path . ' answered ' . $response->status() . '.', $response->status());
        }

        $result = $response->json();
        if (!is_array($result)) {
            throw new RuntimeException('Arr returned an invalid response.');
        }

        return $result;
    }
}
