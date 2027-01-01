<?php

namespace Paymenter\Extensions\Others\PaywarrStats\Admin\Pages;

use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrStats\Admin\StatsPage;
use Paymenter\Extensions\Others\PaywarrStats\PaywarrStats;
use Paymenter\Extensions\Others\PaywarrStats\PeopleStats;
use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
use Paymenter\Extensions\Servers\Paywarr\Chart;

/**
 * Rankings and trends: who watches most, who watches much less than before
 * (they may be about to stop), who watches more, everyone's viewing over time,
 * and new and cancelled subscriptions per month.
 */
class StatsTrends extends Page
{
    use StatsPage;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-line-chart-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr Stats';

    protected static ?int $navigationSort = 403;

    protected static ?string $navigationLabel = 'Rankings and trends';

    protected static ?string $title = 'Rankings and trends';

    protected static ?string $slug = 'paywarr-stats-trends';

    protected function getHeaderActions(): array
    {
        return [$this->overviewAction(), $this->refreshAction()];
    }

    #[Url]
    public string $figure = 'ms';

    #[Url]
    public string $days = '30';

    public function show(string $figure): void
    {
        $this->figure = $figure;
    }

    public function period(int $days): void
    {
        $this->days = (string) $days;
    }

    public function getHeading(): string
    {
        return self::said($this->stats()->series(30, 1))[0];
    }

    public function getSubheading(): ?string
    {
        return self::said($this->stats()->series(30, 1))[1];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => Report::page(__DIR__ . '/../../resources/views/admin/trends.blade.php', $this->shown()))]);
    }

    private function shown(): array
    {
        $t = $this->stats()->trends($this->people()['subscriptions']);
        $weeks = $this->days === '56';
        $series = $weeks ? $this->stats()->series(8, 7) : $this->stats()->series(30, 1);
        $names = ['ms' => __('Watch time'), 'plays' => __('Plays'), 'viewers' => __('Viewers')];
        $figure = isset($names[$this->figure]) ? $this->figure : 'ms';
        $tabs = [];
        foreach ($names as $key => $name) {
            $tabs[$key] = ['label' => $name, 'value' => self::figure($key, $series['now'][$key]), 'change' => $series['before'] ? PeopleStats::trend($series['before'][$key], $series['now'][$key]) : null];
        }
        $net = array_sum(array_column($t['months'], 'new')) - array_sum(array_column($t['months'], 'cancelled'));

        return ['t' => $t, 'days' => $weeks ? '56' : '30', 'periods' => self::periods(), 'figure' => $figure, 'tabs' => $tabs, 'chart' => self::seriesChart($series, $figure), 'name' => $names[$figure], 'from' => $this->readFrom(),
            'means' => match ($figure) { 'ms' => __('Time played by everyone together.'), 'plays' => __('Plays of at least two minutes, or marked as watched.'), default => __('People who watched something. One person on several servers counts once when they are a customer.') },
            'net' => match (true) { $net > 0 => __(':count more subscriptions in 12 months', ['count' => $net]), $net < 0 => __(':count fewer subscriptions in 12 months', ['count' => -$net]), default => __('As many subscriptions began as were cancelled') },
            'months' => Chart::plot(array_map(fn (string $month, array $row) => ['at' => ucfirst(CarbonImmutable::parse($month . '-01')->translatedFormat('F Y')), 'tick' => CarbonImmutable::parse($month . '-01')->translatedFormat('M'), 'value' => $row['new'], 'down' => $row['cancelled']],
                array_keys($t['months']), $t['months']), fn (?float $value) => number_format((float) $value))];
    }

    /** Who watches half or less, for Insights. @return array{compared: bool, count: int, rows: list<array>} */
    public static function watchingLess(): array
    {
        $t = (new PaywarrStats([]))->peopleStats()->trends([]);

        return ['compared' => $t['compared'], 'count' => $t['less_count'], 'rows' => array_map(self::lessRow(...), $t['less'])];
    }

    /** Customers by how their viewing moved, the largest fall first, for Explore. Ten of 'count'. @return array{compared: bool, count: int, rows: list<array>} */
    public static function everyone(): array
    {
        $all = (new PaywarrStats([]))->peopleStats()->customerRows();
        $rows = array_filter($all, fn (array $row) => $row['ms_before'] > 0 || $row['ms_30'] > 0);
        // Nothing before to compare with comes last.
        usort($rows, fn (array $a, array $b) => [$a['trend'] ?? PHP_INT_MAX, $b['ms_before'], $a['name']] <=> [$b['trend'] ?? PHP_INT_MAX, $a['ms_before'], $b['name']]);

        return ['compared' => (bool) (reset($all)['compared'] ?? true), 'count' => count($all), 'rows' => array_map(self::lessRow(...), array_slice($rows, 0, 10))];
    }

    public static function everyoneUrl(): string
    {
        return StatsCustomers::getUrl();
    }

    public static function lessRow(array $row): array
    {
        $weeks = array_column($row['weeks'], 'ms');

        return ['name' => $row['name'], 'url' => StatsCustomers::getUrl(['customer' => $row['id']]), 'before' => self::duration($row['ms_before']), 'now' => self::duration($row['ms_30']), 'trend' => $row['trend'], 'last' => self::ago($row['last']),
            'line' => Chart::line($weeks, Chart::top($weeks)), 'n' => count($weeks)];
    }
}
