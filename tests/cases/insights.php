<?php

/**
 * Insights: what a day's total means, and that a gap is never a zero.
 */

declare(strict_types=1);

use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
use Paymenter\Extensions\Servers\Paywarr\Chart;
use Paymenter\Extensions\Servers\Paywarr\DailyFigures;
use Paymenter\Extensions\Servers\Paywarr\PlaySources;
use Paymenter\Extensions\Servers\Paywarr\SeerrClient;
use Paymenter\Extensions\Servers\Paywarr\SeerrException;

function dayPlay(string $at, string $server, int $minutes, array $more = []): array
{
    return $more + ['started_at' => $at, 'server_id' => $server, 'server_name' => 'Server ' . $server, 'server_type' => 'plex', 'duration_ms' => $minutes * 60000, 'watched' => false, 'user' => ['username' => 'anna']];
}

const DAY_SERVERS = [['server_id' => 'a', 'server_name' => 'Server a', 'server_type' => 'plex'], ['server_id' => 'b', 'server_name' => 'Server b', 'server_type' => 'plex'],
    ['server_id' => 'old', 'server_name' => 'Server old', 'server_type' => 'plex', 'historical' => true]];

test('insights: a server that answered and was not used is zero, and short plays only count as time', function () {
    $days = DailyFigures::fromPlays([dayPlay('2026-12-01T10:00:00', 'a', 90), dayPlay('2026-12-01T11:00:00', 'a', 1), dayPlay('2026-12-01T12:00:00', 'a', 1, ['watched' => true]), dayPlay('2026-11-30T12:00:00', 'a', 60)],
        DAY_SERVERS, '2026-12-01', '2026-12-02', false);
    same(['2026-12-01', '2026-12-02'], array_keys($days), 'only the days asked for');
    $of = fn (string $day, string $figure) => array_map(fn ($row) => round($row[1], 2), array_column($days[$day][$figure], null, 0));
    same(['Server a' => 1.53, 'Server b' => 0.0], $of('2026-12-01', 'hours'), 'hours; imported history is not a server in use');
    same(['Server a' => 2.0, 'Server b' => 0.0], $of('2026-12-01', 'plays'), 'two minutes, or watched');
    same(['Server a' => 0.0, 'Server b' => 0.0], $of('2026-12-02', 'hours'), 'a quiet day');
});

test('insights: two servers with one name stay two, and one server named without its number is still one', function () {
    $twins = [['server_id' => '1', 'server_name' => 'Home', 'server_type' => 'plex'], ['server_id' => '2', 'server_name' => 'Home', 'server_type' => 'plex']];
    $day = DailyFigures::fromPlays([dayPlay('2026-12-01T10:00:00', '1', 60, ['server_name' => 'Home']), dayPlay('2026-12-01T10:00:00', '2', 120, ['server_name' => 'Home'])], $twins, '2026-12-01', '2026-12-01', false)['2026-12-01'];
    same([1.0, 2.0], array_column(array_values($day['hours']), 1), 'not added together');
    $day = DailyFigures::fromPlays([dayPlay('2026-12-01T10:00:00', '', 60, ['server_name' => 'Server a'])], DAY_SERVERS, '2026-12-01', '2026-12-01', false)['2026-12-01'];
    same([1.0, 0.0], array_column(array_values($day['hours']), 1), 'found by its name');
});

test('insights: a list that was cut counts only the days it covers', function () {
    $days = DailyFigures::fromPlays([dayPlay('2026-12-03T10:00:00', 'a', 60), dayPlay('2026-12-02T20:00:00', 'a', 60)], DAY_SERVERS, '2026-12-01', '2026-12-03', true);
    same(['2026-12-03'], array_keys($days), 'the day it was cut on is not whole');
    same([], DailyFigures::fromPlays([dayPlay('2026-12-03T10:00:00', 'a', 60)], DAY_SERVERS, '2026-12-01', '2026-12-03', true), 'no day is whole');
});

test('insights: a gap in one server is a gap in the sum, a server that came later is not', function () {
    $sources = ['a' => ['name' => 'A', 'days' => ['2026-12-01' => 1.0, '2026-12-02' => 0.0, '2026-12-03' => 3.0, '2026-12-04' => 4.0]], 'b' => ['name' => 'B', 'days' => ['2026-12-02' => 5.0, '2026-12-04' => 5.0]]];
    same(['2026-11-30' => null, '2026-12-01' => 1.0, '2026-12-02' => 5.0, '2026-12-03' => null, '2026-12-04' => 9.0], DailyFigures::together($sources, '2026-11-30', '2026-12-04'), 'day by day');
    same(['2026-12-01' => null], DailyFigures::together([], '2026-12-01', '2026-12-01'), 'nothing counted is not zero');
});

test('insights: a period is only compared when both are whole', function () {
    same([6.0, 3.0, 3.0, null], [DailyFigures::whole('sum', [1.0, null, 2.0, 3.0]), DailyFigures::whole('max', [1.0, 3.0, null]), DailyFigures::whole('last', [1.0, 3.0, null]), DailyFigures::whole('sum', [null, null])], 'what is known');
    same([50, null, null, null], [DailyFigures::change('sum', [1.0, 2.0], [1.0, 1.0]), DailyFigures::change('sum', [1.0, null], [1.0, 1.0]), DailyFigures::change('sum', [1.0, 2.0], [null, 1.0]), DailyFigures::change('sum', [1.0], [0.0])], 'sums');
    same([-25, null], [DailyFigures::change('last', [null, 3.0], [1.0, 4.0]), DailyFigures::change('last', [3.0, null], [1.0, 4.0])], 'as it stood on the last day');
});

test('insights: who stayed is counted by customer, and busy hours never point at a few people', function () {
    same(['start' => 4.0, 'left' => 1.0, 'came' => 2.0], DailyFigures::month([1, 2, 3, 4], [2, 3, 4, 8, 9]), 'one left, two came');
    $plays = array_map(fn ($name) => dayPlay('2026-12-07T19:00:00', 'a', 60, ['user' => ['username' => $name]]), ['a', 'b', 'c', 'd']);
    $grid = DailyFigures::busy([...$plays, $plays[0]]);
    same([7, 8, null], [count($grid), count($grid[1]), $grid[1][6]], 'four people are too few');
    same(5.0, DailyFigures::busy([...$plays, dayPlay('2026-12-07T18:30:00', 'b', 60, ['user' => ['username' => 'a']])])[1][6], 'five are enough: the same name on another server is another person');
});

test('insights: settings only take what they know', function () {
    same(DailyFigures::DEFAULTS, DailyFigures::clean([]), 'as delivered');
    same(['on' => false, 'off' => ['hours'], 'years' => 2, 'every' => 5], DailyFigures::clean(['on' => 0, 'off' => ['hours', 'nobody'], 'years' => 99, 'every' => 1]), 'cleaned');
    same(['2025-12-26', '2021-12-26'], [DailyFigures::oldest(1, strtotime('2026-12-26 12:00')), DailyFigures::oldest(5, strtotime('2026-12-26 12:00'))], 'how long it is kept');
});

test('insights: requests are counted to the last page or not at all', function () {
    $row = fn (int $id, int $at) => ['id' => $id, 'createdAt' => gmdate('c', $at)];
    $seerr = new SeerrClient($GLOBALS['STUB'] . '/seerr', 'seerr-key');
    stub('/_test/set', ['seerr' => ['history_response' => ['results' => [$row(3, 3000), $row(2, 2000), $row(1, 1000)]]]]);
    same([2, 3], [count($seerr->askedSince(2000)), count($seerr->askedSince(0))], 'since then');
    foreach ([['results' => [['id' => 1]]], ['nothing' => 1]] as $answer) {
        stub('/_test/set', ['seerr' => ['history_response' => $answer]]);
        $said = '';
        try {
            $seerr->askedSince(0);
        } catch (SeerrException $e) {
            $said = $e->getMessage();
        }
        ok($said !== '', 'an answer that is not whole is not counted');
    }
});

test('insights: one rule for whether a list of plays was cut, and one for a price per month', function () {
    $plays = [dayPlay('2026-12-03T10:00:00', 'a', 60), dayPlay('2026-12-02T10:00:00', 'a', 60)];
    same([null, strtotime('2026-12-02T10:00:00'), null], [PlaySources::reach($plays, 3), PlaySources::reach($plays, 2), PlaySources::reach([], 0)], 'fewer than asked for is all of them; else back to the oldest');
    same([10.0, 10.0, 52.14, 30.42, 5.0], array_map(fn ($p) => round(DailyFigures::perMonth(...$p), 2),
        [[10.0, 'month', 1], [120.0, 'year', 1], [12.0, 'week', 1], [1.0, 'day', 1], [15.0, 'month', 3]]), 'a month, a year, a week, a day, a quarter');
});

test('charts: lines are straight, and broken where a day was not counted', function () {
    same('M0.5 100L1.5 50M3.5 0h.01', Chart::line([0, 5, null, 10], 10), 'a gap, and a day alone is a dot');
    same('M0.5 100L0.5 100L1.5 50L1.5 100Z', Chart::line([0, 5], 10, true), 'filled down to zero');
    same('', Chart::line([null, null], 10), 'nothing counted, nothing drawn');
    same([1.0, 1.0, 2.5, 50.0, 1000.0], array_map(Chart::top(...), [[], [0, null], [2.1], [42], [501]]), 'a round number above');
});

test('charts: a line that stands high is not drawn from zero, bars always are', function () {
    same([0.0, 5000.0], array_map(floatval(...), Chart::range([900, 2600])), 'near zero: from zero');
    [$bottom, $top] = Chart::range([2580, 2630, null]);
    ok($bottom > 2000 && $bottom <= 2580 && $top >= 2630 && $top < 3200, "around the values: $bottom to $top");
    [$bottom, $top] = Chart::range([200, 200]);
    ok($bottom <= 200 && $top > 200, "nothing moved: $bottom to $top");
    same([0, 1.0], Chart::range([null]), 'nothing counted');
    $bars = Chart::plot([['at' => 'a', 'value' => 2580.0], ['at' => 'b', 'value' => 2630.0]], fn ($value) => (string) $value);
    same('0', $bars['scale'][2], 'bars begin at zero');
});

test('charts: a year in weeks leaves no day out, and a week that lacks days says so', function () {
    $days = [];
    for ($i = 0; $i < 365; $i++) {
        $days[date('Y-m-d', strtotime("2026-01-01 12:00 +$i days"))] = 1.0;
    }
    $days['2026-12-31'] = null;
    $weeks = Chart::group('sum', $days, 7);
    same([52, 8, 7, 364.0], [count($weeks), $weeks[0]['days'], $weeks[1]['days'], array_sum(array_column($weeks, 'value'))], 'the day left over is in the first');
    same([6, 7, '2026-12-31'], [$weeks[51]['counted'], $weeks[51]['days'], $weeks[51]['to']], 'the last one');
    same([null, 2.0], array_column(Chart::group('sum', ['2026-01-01' => null, '2026-01-02' => 2.0], 1), 'value'), 'day by day, a gap stays one');
    $plot = Chart::plot([['at' => 'a', 'value' => null], ['at' => 'b', 'value' => 5.0, 'down' => 10.0]], fn ($value) => $value === null ? 'Not counted' : (string) $value);
    same([[[0, 0]], null, 50.0, 100.0, true], [$plot['gaps'], $plot['points'][0]['y'], $plot['points'][1]['y'], $plot['points'][1]['low'], $plot['below']], 'a gap is no bar; below zero has the same scale');
});

test('explore: a stacked bar is its parts, whole from the first to the last', function () {
    same('linear-gradient(to top,var(--i-chart) 0 100%)', Chart::stack([[1, 'A', 100, '$1']]), 'one product fills it');
    $fill = Chart::stack([[1, 'A', 50, '$5'], [2, 'B', 30, '$3'], ['rest', 'Other', 20, '$2']]);
    ok(str_contains($fill, 'var(--i-chart) 0 calc(50% - 1px)') && str_contains($fill, 'var(--i-2) calc(50% + 1px) calc(80% - 1px)') && str_ends_with($fill, 'var(--i-soft) calc(80% + 1px) 100%)'), $fill);
    $third = 100 / 3;
    ok(str_ends_with(Chart::stack([[1, 'A', $third, ''], [2, 'B', $third, ''], [3, 'C', $third, '']]), ' 100%)'), 'thirds end at the top too');
});

test('insights: the heading says the figure and how it moved, never why', function () {
    same(['Income down 5%', '$95 in the last 30 days, $100 in the 30 days before.'], Report::conclusion('Income', '$95', -5, '$100', 30), 'down');
    same(['Active subscriptions up 2%', '51 now, 50 30 days ago.'], Report::conclusion('Active subscriptions', '51', 2, '50', 30, '', true), 'as it stands');
    same(['Plays: 12', '27 of 30'], Report::conclusion('Plays', '12', null, '10', 30, '27 of 30'), 'not compared, and why not');
    same('Plays unchanged', Report::conclusion('Plays', '12', 0, '12', 30)[0], 'the same');
});

test('insights: the page links to a page of Paywarr Console only when it is there', function () {
    $view = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/resources/views/admin/insights.blade.php');
    ok(!str_contains($view, 'PaywarrConsole\\'), 'the classic admin has none of its pages');
    $page = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/Servers/Paywarr/Admin/Pages/PaywarrInsights.php');
    same(substr_count($view, "route('filament.admin.pages.waiting')"), substr_count($view, "@if (\$waiting)<a "), 'only with a number');
    ok(str_contains($page, "'waiting' => Route::has('filament.admin.pages.waiting') ? Queue::count() : 0"), 'and that is none without the page');
    ok(str_contains($page, "'needs' => Route::has('filament.admin.pages.waiting') ? [] : Queue::items()"), 'the classic admin has the list itself');
});
