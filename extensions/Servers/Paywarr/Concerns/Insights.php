<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\DailyFigures;
use Paymenter\Extensions\Servers\Paywarr\MediaFlow;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\Shared;
use Throwable;

/** Counts the day's totals for Insights. Each figure on its own: one service that is down leaves a gap in its own figure only. */
trait Insights
{
    private const INSIGHT_PLAYS = 20000;

    /** Hourly. What stands now is kept once a day; whole days are counted when they are over, and up to 30 missed ones later. */
    public function collectDaily(?int $now = null): void
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $attempt = function (string $what, callable $work): void {
            try {
                $work();
            } catch (Throwable $e) {
                Log::info("Paywarr: the daily total \"$what\" could not be counted: " . $e->getMessage());
            }
        };
        $attempt('needs', fn () => $this->countFlow());
        if (!DailyFigures::settings()['on'] || !DailyFigures::ready()) {
            return;
        }
        $money = function (string $figure, array $sums): array {
            $codes = array_unique([Figures::currency(), ...array_keys($sums), ...array_keys(DailyFigures::known($figure))]);

            return array_combine($codes, array_map(fn ($code) => [$code, (float) ($sums[$code] ?? 0)], $codes));
        };
        foreach ([
            'monthly' => fn () => $money('monthly', Figures::monthly()),
            'active' => fn () => ['shop' => ['', (float) Figures::subscriptions()]],
            'unpaid' => fn () => $money('unpaid', Figures::outstanding()['total']),
        ] as $figure => $count) {
            if (DailyFigures::collects($figure) && !DailyFigures::has($figure, $today)) {
                $attempt($figure, fn () => DailyFigures::keep($figure, $today, $count()));
            }
        }
        $attempt('customers', fn () => $this->collectMonth($now));
        $attempt('hours', fn () => $this->collectPlays($now));
        $attempt('asked', fn () => $this->collectAsked($now));
        DailyFigures::prune($now);
    }

    /**
     * On the first of the month: how many of the customers of the last first are still here. Without both firsts there is no number.
     * Who they were is kept until the next first and then replaced.
     */
    private function collectMonth(int $now): void
    {
        $month = date('Y-m', $now);
        $kept = (array) self::storeGet('insights_month', []);
        if (!DailyFigures::collects('active') || date('j', $now) !== '1' || ($kept['month'] ?? '') === $month) {
            return;
        }
        $people = Figures::customers();
        if (($kept['month'] ?? '') === date('Y-m', strtotime('-1 day', $now))) {
            $before = json_decode((string) gzuncompress((string) base64_decode((string) $kept['people'])), true, 8, JSON_THROW_ON_ERROR);
            foreach (DailyFigures::month($before, $people) as $figure => $value) {
                DailyFigures::keep($figure, $kept['month'] . '-01', ['shop' => ['', $value]]);
            }
        }
        // shortcut: one row of at most 64 KB, enough for some 20,000 customers; a table of its own beyond that.
        self::storePut('insights_month', ['month' => $month, 'people' => base64_encode((string) gzcompress(json_encode($people, JSON_THROW_ON_ERROR)))]);
    }

    private function collectPlays(int $now): void
    {
        $figures = array_filter(['hours', 'plays'], DailyFigures::collects(...));
        $missing = $figures ? $this->missingDays(end($figures), $now) : [];
        $source = $missing ? $this->playSource() : null;
        // Every three hours at most: a list this long is not read again each hour for a day that can't be completed.
        if ($source === null || !Cache::add('paywarr:insights:plays', 1, 3 * 3600)) {
            return;
        }
        $plays = $source->history((int) strtotime($missing[0]), self::INSIGHT_PLAYS);
        foreach (DailyFigures::fromPlays($plays, $source->servers(), $missing[0], end($missing), PlaySources::reach($plays, self::INSIGHT_PLAYS) !== null) as $day => $counted) {
            foreach (in_array($day, $missing, true) ? $figures : [] as $figure) {
                DailyFigures::keep($figure, $day, $counted[$figure]);
            }
        }
    }

    private function collectAsked(int $now): void
    {
        $missing = DailyFigures::collects('asked') ? $this->missingDays('asked', $now) : [];
        if ($missing === []) {
            return;
        }
        $names = array_column(Connections::all('seerr'), 'name', 'n');
        $all = [];
        foreach ($this->seerrInstances() as $n) {
            // All or none: a day without one Seerr would never be looked at again.
            $all[substr(hash('sha256', (string) $this->config($this->seerrPrefix($n) . 'url')), 0, 32)] = [$names[(int) $n] ?? 'Seerr', $this->seerr($n)->askedSince((int) strtotime($missing[0]))];
        }
        foreach ($missing as $day) {
            $counted = [];
            foreach ($all as $source => [$name, $times]) {
                $counted[$source] = [$name, (float) count(array_filter($times, fn ($at) => date('Y-m-d', $at) === $day))];
            }
            DailyFigures::keep('asked', $day, $counted);
        }
    }

    /** Whole days of the last 30 that have no total yet, oldest first. */
    private function missingDays(string $figure, int $now): array
    {
        $yesterday = date('Y-m-d', strtotime('-1 day', $now));
        $from = date('Y-m-d', strtotime('-30 days', $now));
        $have = [];
        foreach (DailyFigures::read($figure, $from, $yesterday) as $source) {
            $have += $source['days'];
        }

        return array_values(array_diff(DailyFigures::days($from, $yesterday), array_keys($have)));
    }

    /** Every minute; looks as often as the shop chose. */
    public function sampleScreens(?int $now = null): void
    {
        $now ??= time();
        if ((int) date('i', $now) % DailyFigures::settings()['every'] !== 0 || !DailyFigures::collects('peak') || ($source = $this->playSource()) === null) {
            return;
        }
        try {
            DailyFigures::keepHighest('peak', date('Y-m-d', $now), 'all', $source->name(), (float) count($source->streams()));
        } catch (Throwable $e) {
            Log::info('Paywarr: the screens in use could not be counted: ' . $e->getMessage());
        }
    }

    /** How many requests are at each stage, for pages that must not wait for the services. */
    private function countFlow(): void
    {
        if ($this->seerrInstances() === [] && $this->arrConnections() === []) {
            Cache::forget('paywarr:flow:counts');

            return;
        }
        $rows = $this->mediaPipeline()['rows'];
        Cache::put('paywarr:flow:counts', ['person' => count(array_filter($rows, MediaFlow::needsPerson(...))), 'at' => time()] + array_count_values(array_column($rows, 'stage')), 7500);
    }

    /**
     * A figure for the last $days days and for as many before them. $source is a currency, or a media server for what is
     * watched ('' is all of them together).
     *
     * @return array{days: array<string, ?float>, before: array<string, ?float>, value: ?float, change: ?int}
     */
    public function insight(string $figure, int $days, string $source, ?int $now = null): array
    {
        $now ??= time();
        [, , $how, $kind] = DailyFigures::FIGURES[$figure];
        $day = fn (int $back) => date('Y-m-d', strtotime("-$back days", $now));
        // What is counted when a day is over ends yesterday.
        $end = in_array($figure, ['hours', 'plays', 'asked'], true) ? 1 : 0;
        [$start, $to] = [$day($end + $days * 2 - 1), $day($end)];
        if ($figure === 'received') {
            $paid = Figures::received(CarbonImmutable::parse($start), CarbonImmutable::parse($to)->endOfDay())[$source] ?? [];
            $all = array_map('floatval', array_replace(array_fill_keys(DailyFigures::days($start, $to), 0), $paid));
        } else {
            $sources = DailyFigures::read($figure, $start, $to);
            if ($kind === 'money' || ($source !== '' && in_array($figure, ['hours', 'plays'], true))) {
                $sources = array_intersect_key($sources, [$source => true]);
            }
            $all = DailyFigures::together($sources, $start, $to);
        }
        $period = array_slice($all, $days, null, true);
        $before = array_slice($all, 0, $days, true);

        return ['days' => $period, 'before' => $before, 'value' => DailyFigures::whole($how, $period), 'change' => DailyFigures::change($how, $period, $before)];
    }

    public function countsRequests(): bool
    {
        return $this->seerrInstances() !== [];
    }

    /** When the servers are busy, from the plays already read; null when none have been. @return array{grid: array, since: ?int, whole: bool, at: ?int}|null */
    public function busyHours(): ?array
    {
        $state = Shared::state(Shared::PLAYS, 300);
        if (!in_array($state['state'], ['ready', 'old'], true)) {
            return null;
        }
        $plays = $this->recentPlays();
        $starts = array_filter(array_map(fn ($play) => (int) strtotime((string) ($play['started_at'] ?? '')), $plays));

        return ['grid' => DailyFigures::busy($plays), 'since' => $starts ? min($starts) : null, 'whole' => count($plays) < 3000, 'at' => $state['at']];
    }
}
