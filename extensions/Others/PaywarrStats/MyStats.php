<?php

namespace Paymenter\Extensions\Others\PaywarrStats;

/**
 * One customer's plays in a period, and in the period before it: counted from
 * the history that was read (Concerns/History), without asking anything.
 *
 * What the history cannot answer is null, never zero: 'since' says how far
 * back it is whole, and 'missing' which sources did not answer.
 */
final class MyStats
{
    /** The periods offered, in days. */
    public const PERIODS = [7, 30, 90, 365];

    public const TOP = 8;

    /**
     * @param  array{plays: array, missing: string[], since: ?int}  $history
     * @param  array<string, mixed>  $query  days and server; anything not offered counts as not given
     */
    public static function of(array $history, array $query, ?int $now = null): array
    {
        $now ??= time();
        $servers = array_values(array_unique(array_filter(array_column($history['plays'], 'server'), fn ($server) => $server !== '')));
        sort($servers, SORT_NATURAL | SORT_FLAG_CASE);
        $days = is_scalar($query['days'] ?? null) && in_array((int) $query['days'], self::PERIODS, true) ? (int) $query['days'] : 30;
        $server = is_string($query['server'] ?? null) && in_array($query['server'], $servers, true) ? $query['server'] : '';
        $plays = array_values(array_filter($history['plays'], fn ($play) => $play['at'] > 0 && $play['at'] <= $now && ($server === '' || $play['server'] === $server)));

        // Whole days in the shop's time zone; the last one is today, so far.
        $day = fn (int $back): int => (int) strtotime(date('Y-m-d', $now) . " -$back days");
        $from = $day($days - 1);
        $earlier = $day(2 * $days - 1);
        $since = $history['since'] ?? null;
        $whole = $since === null || $since <= $from;
        // The period before is compared only when all of it was read.
        $compared = $history['missing'] === [] && ($since === null || $since <= $earlier);

        $in = array_values(array_filter($plays, fn ($play) => $play['at'] >= $from));
        $before = array_values(array_filter($plays, fn ($play) => $play['at'] >= $earlier && $play['at'] < $from));

        return [
            'days' => $days, 'server' => $server, 'servers' => $servers,
            'from' => $from, 'to' => $now, 'since' => $since, 'further' => ($history['max'] ?? PaywarrStats::HISTORY_ALL_PLAYS) < PaywarrStats::HISTORY_ALL_PLAYS, 'whole' => $whole, 'missing' => $history['missing'], 'at' => $history['at'] ?? $now,
            'total' => self::sum($in), 'before' => $compared ? self::sum($before) : null,
            'chart' => self::chart($in, $compared ? $before : null, $days, $day, $since),
            'kinds' => self::kinds($in), 'best' => self::best($in), 'top' => self::top($in),
            // More than a quarter of a year has no room for each day: the chart has the weeks.
            'reel' => $days > 90 ? null : self::reel($in, $days, $day, $since),
            'months' => self::months($plays, $now, $since), 'posters' => $history['posters'] ?? [],
            'movies' => self::titles($in, 'movie'), 'series' => self::titles($in, 'episode'),
            'genres' => self::genres($in),
            'devices' => self::count($in, fn ($play) => $play['device'] !== '' ? [$play['device']] : []),
            'quality' => self::quality($in),
            'hours' => self::hours($in),
            'year' => self::year($plays, $day, $now, $since),
        ];
    }

    /** @return array{plays: int, ms: int, titles: int, days: int} */
    private static function sum(array $plays): array
    {
        return ['plays' => count($plays), 'ms' => (int) array_sum(array_column($plays, 'ms')),
            'titles' => count(array_unique(array_map(self::title(...), $plays))), 'days' => count(array_unique(array_map(fn ($play) => date('Y-m-d', $play['at']), $plays)))];
    }

    /** The movie or show a play is of: its ID where there is one. */
    public static function title(array $play): string
    {
        return ($play['key'] ?? '') !== '' ? $play['key'] : $play['type'] . '|' . mb_strtolower($play['show'] !== '' ? $play['show'] : $play['title']) . '|' . $play['year'];
    }

    /** Time by what it was. @return array{episode: int, movie: int, other: int} */
    private static function kinds(array $plays): array
    {
        $kinds = ['episode' => 0, 'movie' => 0, 'other' => 0];
        foreach ($plays as $play) {
            $kinds[$play['type']] += $play['ms'];
        }

        return $kinds;
    }

    /** The day with the most watched. @return array{at: int, ms: int}|null */
    private static function best(array $plays): ?array
    {
        $days = [];
        foreach ($plays as $play) {
            $days[date('Y-m-d', $play['at'])] = ($days[date('Y-m-d', $play['at'])] ?? 0) + $play['ms'];
        }
        $most = $days ? max($days) : 0;

        return $most > 0 ? ['at' => (int) strtotime((string) array_search($most, $days, true)), 'ms' => $most] : null;
    }

    /** The title with the most time, and on how many days. @return array{id: string, title: string, days: int, ms: int}|null */
    private static function top(array $plays): ?array
    {
        $list = [];
        foreach ($plays as $play) {
            $id = self::title($play);
            $list[$id] ??= ['id' => $id, 'title' => $play['show'] !== '' ? $play['show'] : $play['title'], 'days' => [], 'ms' => 0];
            $list[$id]['days'][date('Y-m-d', $play['at'])] = true;
            $list[$id]['ms'] += $play['ms'];
        }
        usort($list, fn ($a, $b) => [$b['ms'], $a['title']] <=> [$a['ms'], $b['title']]);

        return $list && $list[0]['ms'] > 0 ? ['days' => count($list[0]['days'])] + $list[0] : null;
    }

    /**
     * Each day with its plays at the time they began. 'from' is the first hour drawn: noon or later
     * when nothing began before. ms is null for a day before what was read.
     *
     * @return array{from: int, days: array<int, array{at: int, ms: ?int, plays: array}>}
     */
    private static function reel(array $plays, int $days, callable $day, ?int $since): array
    {
        $byDay = [];
        $first = 15;
        foreach ($plays as $play) {
            $byDay[date('Y-m-d', $play['at'])][] = ['id' => self::title($play)] + $play;
            $first = min($first, (int) date('G', $play['at']));
        }
        $list = [];
        for ($back = $days - 1; $back >= 0; $back--) {
            $own = $byDay[date('Y-m-d', $day($back))] ?? [];
            usort($own, fn ($a, $b) => $a['at'] <=> $b['at']);
            $list[] = ['at' => $day($back), 'ms' => $since !== null && $day($back - 1) <= $since ? null : (int) array_sum(array_column($own, 'ms')), 'plays' => $own];
        }

        return ['from' => intdiv($first, 3) * 3, 'days' => $list];
    }

    /**
     * The last twelve months, this one so far: time, and the title with the most of it. ms is null for a month not read whole.
     *
     * @return array<int, array{at: int, ms: ?int, top: ?array}>
     */
    private static function months(array $plays, int $now, ?int $since): array
    {
        $months = [];
        for ($back = 11; $back >= 0; $back--) {
            $from = (int) strtotime(date('Y-m-01', $now) . " -$back months");
            $part = self::between($plays, $from, (int) strtotime(date('Y-m-01', $from) . ' +1 month'));
            $known = $since === null || $since <= $from;
            $months[] = ['at' => $from, 'ms' => $known ? (int) array_sum(array_column($part, 'ms')) : null, 'top' => $known ? self::top($part) : null];
        }

        return $months;
    }

    /**
     * Days, or weeks when there are more than 45, counted back from today. ms is null for days before what was read.
     *
     * @return array{each: int, points: array<int, array{from: int, to: int, ms: ?int, plays: int, before: ?int}>}
     */
    private static function chart(array $in, ?array $before, int $days, callable $day, ?int $since): array
    {
        $each = $days > 45 ? 7 : 1;
        $points = [];
        for ($end = 0; $end < $days; $end += $each) {
            $start = min($days, $end + $each) - 1;
            $part = self::between($in, $day($start), $day($end - 1));
            $points[] = ['from' => $day($start), 'to' => $day($end),
                'ms' => $since !== null && $day($end - 1) <= $since ? null : (int) array_sum(array_column($part, 'ms')), 'kinds' => self::kinds($part), 'plays' => count($part),
                'before' => $before === null ? null : (int) array_sum(array_column(self::between($before, $day($start + $days), $day($end + $days - 1)), 'ms'))];
        }

        return ['each' => $each, 'points' => array_reverse($points)];
    }

    private static function between(array $plays, int $from, int $until): array
    {
        return array_filter($plays, fn ($play) => $play['at'] >= $from && $play['at'] < $until);
    }

    /** Movies or series, most time first. */
    private static function titles(array $plays, string $type): array
    {
        $list = [];
        foreach ($plays as $play) {
            if ($play['type'] !== $type) {
                continue;
            }
            $key = self::title($play);
            $list[$key] ??= ['id' => $key, 'title' => $play['show'] !== '' ? $play['show'] : $play['title'], 'year' => $play['show'] !== '' ? null : $play['year'], 'plays' => 0, 'ms' => 0, 'episodes' => [], 'last' => 0];
            $list[$key]['plays']++;
            $list[$key]['ms'] += $play['ms'];
            $list[$key]['last'] = max($list[$key]['last'], $play['at']);
            if ($type === 'episode') {
                $list[$key]['episodes'][$play['season'] . 'x' . $play['episode'] . ($play['episode'] === null ? $play['title'] : '')] = true;
            }
        }
        usort($list, fn ($a, $b) => [$b['ms'], $b['plays'], $a['title']] <=> [$a['ms'], $a['plays'], $b['title']]);

        return ['total' => count($list), 'top' => array_map(fn ($one) => ['episodes' => count($one['episodes'])] + $one, array_slice($list, 0, self::TOP))];
    }

    /** null: no source gives a genre with each play. */
    private static function genres(array $plays): ?array
    {
        $told = array_filter($plays, fn ($play) => is_array($play['genres'] ?? null));

        return $told ? self::count($told, fn ($play) => $play['genres']) : null;
    }

    /** name => plays and time, most time first. A play with two genres counts in both. */
    private static function count(array $plays, callable $names): array
    {
        $list = [];
        foreach ($plays as $play) {
            foreach (array_unique($names($play)) as $name) {
                $list[$name] ??= ['name' => (string) $name, 'plays' => 0, 'ms' => 0];
                $list[$name]['plays']++;
                $list[$name]['ms'] += $play['ms'];
            }
        }
        usort($list, fn ($a, $b) => [$b['ms'], $b['plays'], $a['name']] <=> [$a['ms'], $a['plays'], $b['name']]);

        return array_slice($list, 0, self::TOP);
    }

    /** Plays as they are, and converted by the server. null: no source says; 'unknown': plays it was not said for. */
    private static function quality(array $plays): ?array
    {
        $told = array_filter($plays, fn ($play) => ($play['transcode'] ?? null) !== null);
        $converted = count(array_filter($told, fn ($play) => $play['transcode']));

        return $told ? ['direct' => count($told) - $converted, 'converted' => $converted, 'unknown' => count($plays) - count($told)] : null;
    }

    /** Time by weekday (Monday first) and the hour a play started: 7 rows of 24. */
    private static function hours(array $plays): array
    {
        $hours = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($plays as $play) {
            $hours[(int) date('N', $play['at']) - 1][(int) date('G', $play['at'])] += $play['ms'];
        }

        return $hours;
    }

    /** 53 weeks up to this one, a day each from Monday: ms, or null for a day to come or before what was read. */
    private static function year(array $plays, callable $day, int $now, ?int $since): array
    {
        $first = 52 * 7 + (int) date('N', $now) - 1;
        $byDay = [];
        foreach ($plays as $play) {
            $date = date('Y-m-d', $play['at']);
            $byDay[$date] = ($byDay[$date] ?? 0) + $play['ms'];
        }
        $days = [];
        for ($i = 0; $i < 53 * 7; $i++) {
            $at = $day($first - $i);
            $days[] = ['at' => $at, 'ms' => $at > $now || ($since !== null && $day($first - $i - 1) <= $since) ? null : ($byDay[date('Y-m-d', $at)] ?? 0)];
        }

        return $days;
    }
}
