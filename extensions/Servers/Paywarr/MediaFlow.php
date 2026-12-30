<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * Where every request is, for staff: what the request service said, joined with the queue, the history and the titles of
 * Sonarr and Radarr by TMDB or TVDB ID, never by name. A step nobody reported stays unknown; a later one does not prove it.
 */
final class MediaFlow
{
    /** Days after which "asked for, and nothing is downloading" needs a person. */
    public const LONG = 7;

    public const STAGES = ['waiting' => 'Waiting for approval', 'sent' => 'Sent on', 'downloading' => 'Downloading', 'adding' => 'Being added', 'added' => 'Added to the library', 'ready' => 'Ready',
        'stopped' => 'Failed', 'declined' => 'Declined or given up', 'removed' => 'Removed again', 'unknown' => 'Not reported'];

    /**
     * $arrs: arrOperations(), each with "known": a title's key (key()) => ArrClient::known(), null when it is not there; no key when not asked.
     *
     * @param  array<int, array>  $requests  rows of everyonesRequests(), or an own request with "provider" and "episode"
     * @return array<int, array> the rows, with stage, steps, percent, notes, problems and places (the servers that have the title)
     */
    public static function rows(array $requests, array $arrs, int $now): array
    {
        return array_map(fn (array $request) => self::row($request, $arrs, $now), $requests);
    }

    public static function key(array $request): string
    {
        return $request['type'] === 'movie' ? 'movie:' . $request['tmdb'] : 'tv:' . $request['tvdb'];
    }

    private static function row(array $request, array $arrs, int $now): array
    {
        $status = $request['status'];
        if (in_array($status, ['imported', 'returned'], true)) {
            // A request without a request service: the shop's own record is all there is, and nobody says when it can be watched.
            $done = $status === 'imported';
            $steps = RequestSteps::of(['status' => 'processing']);
            $steps = $done ? self::with(self::with($steps, 'import', 'done'), 'ready', 'unknown', 'Not reported') : self::with($steps, 'download', 'failed', 'Not found in time');

            return $request + ['places' => [], 'steps' => $steps, 'percent' => null, 'notes' => $done ? [] : ['Not found in time. The customer got the request back.'], 'problems' => [], 'stage' => $done ? 'added' : 'declined'];
        }
        $type = $request['type'] === 'movie' ? 'radarr' : 'sonarr';
        $arrs = array_filter($arrs, fn ($arr) => $arr['type'] === $type && (!isset($request['provider']) || $arr['provider'] === $request['provider']));
        $open = in_array($status, ['approved', 'processing', 'partial'], true);
        $places = $downloads = $notes = $problems = $files = [];
        $searched = false;
        $asked = $request['asked'] ?? null;

        foreach ($open ? $arrs : [] as $arr) {
            $mine = fn ($row) => is_array($row) && self::about($row, $request);
            $rows = array_values(array_filter($arr['records'], $mine));
            foreach ($rows as $row) {
                $state = strtolower((string) ($row['trackedDownloadState'] ?? ''));
                $downloads[] = [
                    'status' => match (true) {
                        in_array($state, ['failed', 'failedpending'], true) => 'failed',
                        in_array($state, ['importpending', 'importing', 'importblocked', 'imported'], true) => 'completed',
                        default => (string) ($row['status'] ?? ''),
                    },
                    'size' => $row['size'] ?? 0, 'left' => $row['sizeleft'] ?? $row['sizeLeft'] ?? 0,
                ];
            }
            foreach (Paywarr::arrQueueIssues($rows, $arr['observations'] ?? [], $now) as $issue) {
                $problems[] = $arr['name'] . ': ' . $issue['reason'] . ($issue['detail'] !== '' ? ' (' . $issue['detail'] . ')' : '');
            }

            $title = $arr['known'][self::key($request)] ?? null;
            if ($title !== null) {
                $wanted = $request['type'] === 'movie' ? [] : array_intersect_key($title['seasons'], $request['seasons'] === [] ? $title['seasons'] : array_flip($request['seasons']));
                $has = array_sum(array_column($wanted, 'files'));
                $of = array_sum(array_column($wanted, 'aired'));
                $complete = $request['type'] === 'movie' ? $title['file'] : $of > 0 && $has >= $of;
                $looked = $title['monitored'] && ($wanted === [] || array_filter(array_column($wanted, 'monitored')) !== []);
                $places[$arr['provider']] = ['name' => $arr['name'], 'id' => $title['id'], 'slug' => $title['slug'], 'title' => $title['title'], 'looked' => $looked, 'complete' => $complete];
                $files[] = $complete;
                if ($request['type'] === 'tv' && $of > 0) {
                    $notes[] = "$has of $of episodes that have aired are in {$arr['name']}.";
                }
                if (!$complete && !$looked) {
                    $problems[] = "{$arr['name']} has it but does not look for it: it is not monitored.";
                } elseif (!$complete && $title['released'] === false) {
                    $notes[] = "{$arr['name']} waits for its release.";
                } elseif (!$complete) {
                    $searched = true;
                }
            }

            foreach ($arr['history'] ?? [] as $row) {
                if (!$mine($row) || ($at = strtotime((string) ($row['date'] ?? ''))) === false || ($asked !== null && $at < $asked)) {
                    continue;
                }
                if (($row['eventType'] ?? '') === 'downloadFailed' && $rows === []) {
                    $problems[] = "{$arr['name']}: the last download failed.";
                }
                // The newest one that says something decides.
                if (in_array($row['eventType'] ?? '', ['downloadFailed', 'downloadFolderImported', 'grabbed'], true)) {
                    break;
                }
            }
        }

        // In several servers (one for 4K, say) it is there only when every one of them has it.
        $there = $files !== [] && !in_array(false, $files, true);

        // Sonarr's and Radarr's own queue is fresher and says more; what the request service saw is next best.
        $steps = RequestSteps::of(['downloads' => $downloads ?: ($request['downloads'] ?? null)] + $request);
        if ($open && $downloads === [] && $there) {
            $steps = self::with($steps, 'handled', 'done');
            $steps = self::with($steps, 'import', 'done');
            $notes[] = isset($request['provider']) ? 'The file is there.' : 'The files are there; the request service has not seen it yet.';
        } elseif ($open && $places !== []) {
            $steps = self::with($steps, 'handled', 'done');
        }
        $at = array_column($steps, null, 'key');

        $quiet = $open && ($at['download']['state'] ?? '') === 'unknown' && !$there;
        if ($quiet && $places === [] && $arrs !== [] && !array_filter($arrs, fn ($arr) => !array_key_exists(self::key($request), $arr['known'] ?? []))) {
            $notes[] = 'In none of the connected ' . ucfirst($type) . ' servers.';
        }
        // Said only when every queue it could be in was read to the end.
        $read = $places !== [] && !array_filter($arrs, fn ($arr) => isset($places[$arr['provider']]) && (in_array('Download queue unavailable.', $arr['errors'], true) || $arr['total'] > count($arr['records'])));
        if ($quiet && $read) {
            $steps = self::with($steps, 'download', 'todo', 'Nothing in the queue');
            $days = $asked === null ? 0 : intdiv($now - $asked, 86400);
            if ($searched && $days >= self::LONG) {
                $problems[] = "Asked for $days days ago, and nothing is downloading.";
            }
        }
        if ($status === 'failed') {
            $problems[] = 'The request service could not send it to Sonarr or Radarr.';
        }

        return $request + ['places' => $places, 'steps' => $steps, 'percent' => $at['download']['percent'] ?? null, 'notes' => array_values(array_unique($notes)), 'problems' => array_values(array_unique($problems)),
            'stage' => match (true) {
                $status === 'pending' => 'waiting',
                $status === 'removed' => 'removed',
                in_array($status, ['declined', 'cancelled'], true) => 'declined',
                $status === 'failed', ($at['download']['state'] ?? '') === 'failed' => 'stopped',
                $status === 'available' => 'ready',
                ($at['import']['state'] ?? '') === 'done' => 'added',
                ($at['import']['state'] ?? '') === 'now' => 'adding',
                ($at['download']['state'] ?? '') === 'now' => 'downloading',
                ($at['handled']['state'] ?? '') === 'done' => 'sent',
                default => 'unknown',
            }];
    }

    /** Whether a row of a queue or a history is about this request. */
    private static function about(array $row, array $request): bool
    {
        if (isset($request['episode_id'])) {
            return (int) ($row['episodeId'] ?? 0) === $request['episode_id'];
        }
        if ($request['type'] === 'movie') {
            return $request['tmdb'] > 0 && (int) ($row['movie']['tmdbId'] ?? 0) === $request['tmdb'];
        }
        $same = $request['tvdb'] > 0 ? (int) ($row['series']['tvdbId'] ?? 0) === $request['tvdb'] : (int) ($row['series']['tmdbId'] ?? 0) === $request['tmdb'];
        $season = $row['episode']['seasonNumber'] ?? $row['seasonNumber'] ?? null;

        return $same && ($request['seasons'] === [] || $season === null || in_array((int) $season, $request['seasons'], true));
    }

    private static function with(array $steps, string $key, string $state, string $text = ''): array
    {
        return array_map(fn ($step) => $step['key'] === $key ? ['state' => $state, 'text' => $text] + $step : $step, $steps);
    }

    /** What a person should look at: a request that waits for an answer, or one with a problem. */
    public static function needsPerson(array $row): bool
    {
        return $row['stage'] === 'waiting' || $row['stage'] === 'stopped' || $row['problems'] !== [];
    }
}
