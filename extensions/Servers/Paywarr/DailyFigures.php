<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Totals for each day, for Insights: what they mean, what was kept, and how days are put together. A day nobody could
 * count has no row. It is a gap, never a zero, and never a part of a sum shown as the whole.
 */
final class DailyFigures
{
    /** name, what it means, how a period is read (last: as it stood, sum, max), what it is, and what it needs a person to be allowed. */
    public const FIGURES = [
        'monthly' => ['Monthly recurring', 'What active recurring subscriptions bring in a month, as they stood at the first count of the day. A yearly price counts as a twelfth.', 'last', 'money', 'services'],
        'active' => ['Active subscriptions', 'Active recurring subscriptions at the first count of the day.', 'last', 'number', 'services'],
        'received' => ['Received', 'Successful payments less refunds, by the day of the payment. Paying with credit is not counted twice.', 'sum', 'money', 'invoices'],
        'unpaid' => ['Outstanding', 'What remained on unpaid invoices at the first count of the day.', 'last', 'money', 'invoices'],
        'hours' => ['Hours watched', 'Time played that day by everyone, from the servers that report it.', 'sum', 'hours', 'media'],
        'plays' => ['Plays', 'Plays of at least two minutes, or marked as watched.', 'sum', 'number', 'media'],
        'peak' => ['Screens at once, highest', 'The most screens in use at the same time that day, of the times it was looked at.', 'max', 'number', 'media'],
        'asked' => ['Requests made', 'Titles asked for in Seerr that day, whether or not they were approved.', 'sum', 'number', 'media'],
    ];

    /** A price per billing period as a price per month: a year is 12 months and 365 days. Every monthly figure is made here. */
    public static function perMonth(float $amount, ?string $unit, int $period): float
    {
        return $amount / (max(1, $period) * match ($unit) { 'hour' => 12 / 8760, 'day' => 12 / 365, 'week' => 84 / 365, 'year' => 12, default => 1 });
    }

    /** Not kept: the shop's payments go back to its first day. */
    public const LIVE = ['received'];

    /** Counted when the day is over, so a period of them ends yesterday. */
    public const WHOLE = ['hours', 'plays', 'asked'];

    public const YEARS = [1, 2, 5];

    /** Minutes between two looks at the screens in use. */
    public const EVERY = [5, 15, 60];

    public const DEFAULTS = ['on' => true, 'off' => [], 'years' => 2, 'every' => 5];

    public static function settings(): array
    {
        return self::clean((array) Paywarr::storeGet('insights', []));
    }

    public static function clean(array $saved): array
    {
        return [
            'on' => (bool) ($saved['on'] ?? self::DEFAULTS['on']),
            'off' => array_values(array_intersect(array_keys(self::FIGURES), (array) ($saved['off'] ?? []))),
            'years' => in_array((int) ($saved['years'] ?? 0), self::YEARS, true) ? (int) $saved['years'] : self::DEFAULTS['years'],
            'every' => in_array((int) ($saved['every'] ?? 0), self::EVERY, true) ? (int) $saved['every'] : self::DEFAULTS['every'],
        ];
    }

    public static function collects(string $figure): bool
    {
        $settings = self::settings();

        return $settings['on'] && !in_array($figure, $settings['off'], true) && !in_array($figure, self::LIVE, true) && self::ready();
    }

    public static function ready(): bool
    {
        static $ready = false;

        try {
            return $ready = $ready || Schema::hasTable('paywarr_daily');
        } catch (Throwable) {
            return false;
        }
    }

    /** @param array<string, array{0: string, 1: float}> $sources source => [name, value] */
    public static function keep(string $figure, string $day, array $sources): void
    {
        foreach ($sources as $source => [$name, $value]) {
            DB::table('paywarr_daily')->updateOrInsert(['figure' => $figure, 'source' => (string) $source, 'day' => $day], ['name' => mb_substr($name, 0, 120), 'value' => round($value, 4)]);
        }
    }

    /** Only ever up: two looks at the same minute can't lower the day's highest. */
    public static function keepHighest(string $figure, string $day, string $source, string $name, float $value): void
    {
        DB::table('paywarr_daily')->insertOrIgnore(['figure' => $figure, 'source' => $source, 'day' => $day, 'name' => $name, 'value' => $value]);
        DB::table('paywarr_daily')->where(['figure' => $figure, 'source' => $source, 'day' => $day])->where('value', '<', $value)->update(['value' => $value]);
    }

    /** The currencies or servers a figure has had, so that one that ends goes to zero and not to a gap. @return array<string, string> source => name */
    public static function known(string $figure): array
    {
        return self::ready() ? DB::table('paywarr_daily')->where('figure', $figure)->distinct()->pluck('name', 'source')->all() : [];
    }

    /** First and last day counted. @return array<string, array{0: string, 1: string}> by figure */
    public static function span(): array
    {
        return self::ready() ? DB::table('paywarr_daily')->groupBy('figure')->selectRaw('figure, min(day) as first, max(day) as last')->get()
            ->mapWithKeys(fn ($row) => [$row->figure => [substr((string) $row->first, 0, 10), substr((string) $row->last, 0, 10)]])->all() : [];
    }

    public static function has(string $figure, string $day): bool
    {
        return DB::table('paywarr_daily')->where('figure', $figure)->where('day', $day)->exists();
    }

    /** Deletes what is older than the shop keeps. */
    public static function prune(int $now): int
    {
        return self::ready() ? DB::table('paywarr_daily')->where('day', '<', self::oldest(self::settings()['years'], $now))->delete() : 0;
    }

    public static function oldest(int $years, int $now): string
    {
        return date('Y-m-d', strtotime("-$years years", $now));
    }

    /** @return array<string, array{name: string, days: array<string, float>}> by source */
    public static function read(string $figure, string $from, string $to): array
    {
        $sources = [];
        foreach (self::ready() ? DB::table('paywarr_daily')->where('figure', $figure)->whereBetween('day', [$from, $to])->orderBy('day')->get() : [] as $row) {
            $sources[$row->source]['name'] = (string) $row->name;
            $sources[$row->source]['days'][substr((string) $row->day, 0, 10)] = (float) $row->value;
        }

        return $sources;
    }

    /**
     * Sources added up for each day. Null where nobody counted, or where one that counted both before and after did not:
     * a sum without it would look like a fall.
     *
     * @return array<string, ?float> by day
     */
    public static function together(array $sources, string $from, string $to): array
    {
        $days = [];
        foreach (self::days($from, $to) as $day) {
            $sum = null;
            foreach ($sources as $source) {
                $value = $source['days'][$day] ?? null;
                if ($value !== null) {
                    $sum = ($sum ?? 0) + $value;
                } elseif ($source['days'] !== [] && array_key_first($source['days']) < $day && array_key_last($source['days']) > $day) {
                    $sum = null;
                    break;
                }
            }
            $days[$day] = $sum;
        }

        return $days;
    }

    /** @return list<string> */
    public static function days(string $from, string $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' 12:00 +1 day'))) {
            $days[] = $day;
        }

        return $days;
    }

    /** One number for a period, from the days that were counted; null when none was. */
    public static function whole(string $how, array $days): ?float
    {
        $known = array_filter($days, fn ($value) => $value !== null);

        return $known === [] ? null : match ($how) { 'sum' => array_sum($known), 'max' => max($known), default => end($known) };
    }

    /**
     * Who came and who left between the first of one month and the first of the next. Customers, not subscriptions, and
     * only their number is kept.
     *
     * @return array{start: float, left: float, came: float}
     */
    public static function month(array $before, array $after): array
    {
        return ['start' => (float) count($before), 'left' => (float) count(array_diff($before, $after)), 'came' => (float) count(array_diff($after, $before))];
    }

    /** Percent up or down against the period before. Null when either has a gap, or there is nothing to compare with. */
    public static function change(string $how, array $now, array $before): ?int
    {
        $whole = fn (array $days) => $how === 'last' ? end($days) : (in_array(null, $days, true) ? null : self::whole($how, $days));
        [$new, $old] = [$whole($now), $whole($before)];

        return $new === null || $new === false || !$old ? null : (int) round(100 * ($new - $old) / $old);
    }

    /**
     * Hours and plays of whole days by media server. A server the source watches and nobody used counts as zero; the days
     * before the oldest play of a list that was cut are left out.
     *
     * @param  array<int, array>  $servers  PlaySource::servers()
     * @return array<string, array{hours: array<string, array>, plays: array<string, array>}> by day, for keep()
     */
    public static function fromPlays(array $plays, array $servers, string $from, string $to, bool $cut): array
    {
        $key = fn (string $id, string $type, string $name) => substr(hash('sha256', $type . '|' . ($id !== '' ? $id : $name)), 0, 32);
        if ($cut) {
            $oldest = min([PHP_INT_MAX, ...array_filter(array_map(fn ($play) => (int) strtotime((string) ($play['started_at'] ?? '')), $plays))]);
            $from = max($from, date('Y-m-d', strtotime('+1 day', $oldest)));
        }
        $none = [];
        foreach ($servers as $server) {
            if (empty($server['historical']) && ($server['server_name'] ?? '') !== '') {
                $none[$key((string) ($server['server_id'] ?? ''), strtolower((string) ($server['server_type'] ?? '')), (string) $server['server_name'])] = [(string) $server['server_name'], 0.0];
            }
        }
        $days = array_fill_keys(self::days($from, $to), ['hours' => $none, 'plays' => $none]);
        foreach ($plays as $play) {
            $day = ($at = strtotime((string) ($play['started_at'] ?? ''))) ? date('Y-m-d', $at) : '';
            $name = (string) ($play['server_name'] ?? '');
            if (!isset($days[$day]) || $name === '') {
                continue;
            }
            $id = $key((string) ($play['server_id'] ?? ''), strtolower((string) ($play['server_type'] ?? '')), $name);
            // A source that names a server without its number in one of its lists: the same server by its name.
            if (!isset($none[$id])) {
                $same = array_keys(array_filter($none, fn ($known) => $known[0] === $name));
                $id = count($same) === 1 ? $same[0] : $id;
            }
            $ms = max(0, (int) ($play['duration_ms'] ?? 0));
            $days[$day]['hours'][$id] = [$name, ($days[$day]['hours'][$id][1] ?? 0) + $ms / 3600000];
            $days[$day]['plays'][$id] = [$name, ($days[$day]['plays'][$id][1] ?? 0) + ($ms >= 120000 || !empty($play['watched']) ? 1 : 0)];
        }

        return $days;
    }

    /**
     * When the servers are busy: hours watched by weekday (1 = Monday) and part of the day (three hours each). Null where
     * fewer than five people watched, so that no one can be picked out.
     *
     * @return array<int, array<int, ?float>>
     */
    public static function busy(array $plays): array
    {
        $hours = $people = [];
        foreach ($plays as $play) {
            $at = strtotime((string) ($play['started_at'] ?? ''));
            $who = (string) ($play['user']['username'] ?? '');
            if ($at === false || $who === '') {
                continue;
            }
            [$weekday, $part] = [(int) date('N', $at), intdiv((int) date('G', $at), 3)];
            $hours[$weekday][$part] = ($hours[$weekday][$part] ?? 0.0) + max(0, (int) ($play['duration_ms'] ?? 0)) / 3600000;
            $people[$weekday][$part][strtolower(($play['server_id'] ?? $play['server_name'] ?? '') . '|' . $who)] = true;
        }
        $grid = [];
        foreach (range(1, 7) as $weekday) {
            foreach (range(0, 7) as $part) {
                $grid[$weekday][$part] = count($people[$weekday][$part] ?? []) >= 5 ? $hours[$weekday][$part] : null;
            }
        }

        return $grid;
    }
}
