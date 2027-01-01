<?php

namespace Paymenter\Extensions\Others\PaywarrStats\Admin;

use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Enums\SubNavigationPosition;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Others\PaywarrStats\PaywarrStats;
use Paymenter\Extensions\Others\PaywarrStats\PeopleStats;
use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
use Paymenter\Extensions\Servers\Paywarr\Chart;
use Throwable;

/**
 * Shared by the Paywarr Stats admin pages: their place in the menu, the numbers (kept 10 minutes) with a Refresh
 * button, and small bars, durations and money as HTML.
 */
trait StatsPage
{
    private ?PeopleStats $stats = null;

    private ?array $data = null;

    public static function canAccess(): bool
    {
        return PaywarrStats::isAdmin(Auth::user());
    }

    /** In Paywarr's menu (Paywarr 2.22+: "Paywarr: Viewing"), else in "Paywarr Stats". Once. */
    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return self::paywarrMenu('groupOf') ?? parent::getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return self::paywarrMenu('sortOf') ?? parent::getNavigationSort();
    }

    /** With Paywarr 2.23+: one sidebar item ("Viewing") for the three pages, and them as tabs. */
    public static function getNavigationItems(): array
    {
        $menu = self::MENU;

        return method_exists($menu, 'navigationItems')
            ? $menu::navigationItems(static::class, fn (): array => parent::getNavigationItems())
            : parent::getNavigationItems();
    }

    public function getSubNavigation(): array
    {
        $menu = self::MENU;

        return (method_exists($menu, 'subNavigation') ? $menu::subNavigation(static::class) : []) ?: parent::getSubNavigation();
    }

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Top;
    }

    /** A bar's color: Paywarr Console's first chart color, in the classic admin the panel's own. */
    private const BAR = 'var(--pw-chart-1, var(--primary-500, #8b5cf6))';

    private const MENU = 'Paymenter\\Extensions\\Servers\\Paywarr\\Admin\\PaywarrMenu';

    private static function paywarrMenu(string $method): string|int|null
    {
        $menu = self::MENU;

        return class_exists($menu) && method_exists($menu, $method) ? $menu::$method(static::class) : null;
    }

    /** "Stats overview": the page with everyone's plays, in the client area. */
    protected function overviewAction(): Action
    {
        try {
            $url = route('extensions.paywarr-stats.admin');
        } catch (Throwable $e) {
            $url = null;
        }

        return Action::make('overview')->label('Stats overview')->icon('ri-dashboard-3-line')->color('gray')
            ->visible($url !== null)->url($url);
    }

    protected function people(): array
    {
        return $this->data ??= $this->extension()->people();
    }

    protected function stats(): PeopleStats
    {
        if ($this->stats === null) {
            $data = $this->people();
            $this->stats = new PeopleStats($data['plays'], $data['customers'], time(), $data['from'] ?? null);
        }

        return $this->stats;
    }

    protected function extension(): PaywarrStats
    {
        return new PaywarrStats([]);
    }

    protected function refreshAction(): Action
    {
        return Action::make('refresh')->label('Refresh')->icon('ri-refresh-line')->color('gray')
            ->action(function () {
                PaywarrStats::forgetPeople();
                $this->data = null;
                $this->stats = null;
                Notification::make()->title('Fetched again')->success()->send();
            });
    }

    /** "Export CSV": a semicolon-separated file Excel opens as it is (UTF-8 with BOM). */
    protected function csvAction(string $name, callable $make): Action
    {
        return Action::make('csv')->label('Export CSV')->icon('ri-download-2-line')->color('gray')
            ->action(function () use ($name, $make) {
                [$header, $rows] = $make();
                $text = self::csvText($header, $rows);

                return response()->streamDownload(function () use ($text) {
                    echo $text;
                }, $name . '-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
            });
    }

    public static function csvText(array $header, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ';');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($cell) => is_array($cell) ? implode(', ', $cell) : (string) $cell, $row), ';');
        }
        rewind($out);
        $text = stream_get_contents($out);
        fclose($out);

        return $text;
    }

    /** "As of 14:05 · Tracearr: …": under the heading, or where the page puts it when its heading has a sentence of its own. */
    public function getSubheading(): ?string
    {
        return $this->readFrom();
    }

    protected function readFrom(): string
    {
        try {
            $data = $this->people();
        } catch (Throwable $e) {
            report($e);

            return __('Could not be read:') . ' ' . $e->getMessage();
        }
        $line = __('The last 60 days of plays from Tracearr and Silo, as of :time. A play counts after 2 minutes.', ['time' => date('H:i', (int) $data['at'])]);
        foreach ($data['cut'] ?? [] as $source => $back) {
            $line .= ' ' . self::cutText($source, (int) $back);
        }

        return $data['errors'] ? $line . ' ' . __('Not all could be read:') . ' ' . implode(' ', $data['errors']) : $line;
    }

    /** "Incomplete: …" for a source with more plays than could be read. */
    public static function cutText(string $source, int $back): string
    {
        return 'Incomplete: ' . $source . ' had more than ' . number_format(PaywarrStats::PEOPLE_MAX_PLAYS) . ($source === 'Silo' ? ' plays on an account' : ' plays')
            . ', so its plays are only complete from ' . date('M j', $back) . ', and nobody is compared with the 30 days before.';
    }

    public static function duration(int $ms): string
    {
        $minutes = intdiv($ms, 60000);
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        $hours = intdiv($minutes, 60);

        return $hours < 48 ? $hours . ' h ' . ($minutes % 60 > 0 ? ($minutes % 60) . ' min' : '') : $hours . ' h';
    }

    public static function money(float $amount, string $currency): string
    {
        return trim(number_format($amount, 2) . ' ' . $currency);
    }

    public static function ago(?int $at): string
    {
        if ($at === null) {
            return __('Never');
        }
        $days = intdiv(max(0, time() - $at), 86400);

        return match (true) {
            $days === 0 => __('Today'),
            $days === 1 => __('Yesterday'),
            $days < 60 => __(':count days ago', ['count' => $days]),
            default => date('M j, Y', $at),
        };
    }

    public static function trendText(?int $trend): string
    {
        return $trend === null ? __('New') : ($trend > 0 ? '+' : '') . $trend . '%';
    }

    /** The periods these pages can show: 60 days of plays are read. */
    private static function periods(): array
    {
        return ['30' => __('30 days'), '56' => __('8 weeks')];
    }

    /** One figure of PeopleStats::series() as a chart: a bar for each 24 hours, or each week. */
    private static function seriesChart(array $series, string $figure): array
    {
        $size = (int) round((($series['bars'][1]['start'] ?? 0) - $series['bars'][0]['start']) / 86400);
        $at = fn (int $time) => CarbonImmutable::createFromTimestamp($time, date_default_timezone_get());

        // In hours, so that the scale stands on whole ones.
        $of = fn (?array $sums) => $sums === null ? null : ($figure === 'ms' ? $sums['ms'] / 3600000 : $sums[$figure]);

        return Chart::plot(array_map(fn (array $bar) => [
            'at' => $size === 1 ? __(':time, and the 24 hours after', ['time' => $at($bar['start'])->translatedFormat('D j M H:i')]) : __('The week from :day', ['day' => $at($bar['start'])->translatedFormat('j M')]),
            'tick' => $at($bar['start'])->translatedFormat('j M'), 'value' => $of($bar['now']), 'before' => $of($bar['before']), 'note' => $bar['partial'] ? __('incomplete') : null,
        ], $series['bars']), fn (?float $value) => self::figure($figure, $figure === 'ms' && $value !== null ? round($value * 3600000) : $value));
    }

    private static function figure(string $figure, ?float $value): string
    {
        return $value === null ? __('Not read') : ($figure === 'ms' ? self::duration((int) $value) : number_format($value));
    }

    /** The heading and the sentence under it, from the watch time. @return array{0: string, 1: string} */
    private static function said(array $series, string $label = ''): array
    {
        return Report::conclusion($label ?: __('Watch time'), self::duration($series['now']['ms']), $series['before'] ? PeopleStats::trend($series['before']['ms'], $series['now']['ms']) : null,
            $series['before'] ? self::duration($series['before']['ms']) : null, 30, $series['before'] ? __('There was nothing in the :days days before to compare with.', ['days' => 30]) : __('The period before was not read in full, so it is not compared.'));
    }

    /** Bars for a short series, e.g. plays per hour, in the same look as the large chart. */
    public static function bars(array $values, array $labels, string $unit = 'plays'): HtmlString
    {
        if (!array_filter($values)) {
            return new HtmlString('<p>' . e(__('Nothing in this period')) . '</p>');
        }
        $points = [];
        foreach (array_values($values) as $i => $value) {
            $label = ($labels[$i] ?? '') === '' ? '' : (string) __($labels[$i]);
            $points[] = ['at' => count($values) === 24 ? sprintf('%02d:00–%02d:00', $i, $i + 1) : $label, 'tick' => $label, 'value' => $value];
        }

        return new HtmlString('<div class="pw-in">' . Report::part('chart', ['chart' => Chart::plot($points, fn (?float $value) => number_format((float) $value, fmod((float) $value, 1) ? 1 : 0) . ' ' . __($unit)),
            'label' => __(ucfirst($unit)), 'head' => [__('When'), __(ucfirst($unit))], 'small' => true]) . '</div>');
    }

    /** Watch time in each of the last 8 weeks, small enough for a row. The tallest bar is this customer's own best week. */
    public static function weekBars(array $weeks): HtmlString|string
    {
        $most = max(0, ...array_column($weeks, 'ms'));
        if ($most === 0) {
            return '—';
        }
        $bars = '';
        $said = [];
        foreach ($weeks as $start => $week) {
            $said[] = date('M j', $start) . ': ' . self::duration($week['ms']) . ($week['partial'] ? ' (' . __('incomplete') . ')' : '');
            $bars .= '<i style="width:7px;border-radius:2px 2px 0 0;height:' . ($week['ms'] > 0 ? max(3, (int) round($week['ms'] / $most * 28)) : 2) . 'px;background:' . self::BAR . ';opacity:'
                . ($week['ms'] > 0 ? ($week['partial'] ? '.45' : '1') : '.3') . '"></i>';
        }
        $said = e(__('Watch time per week') . '. ' . implode(', ', $said));

        return new HtmlString('<span role="img" aria-label="' . $said . '" title="' . $said . '" style="display:inline-flex;align-items:flex-end;gap:3px;height:28px">' . $bars . '</span>');
    }

    public static function hourLabels(): array
    {
        return array_map(fn ($h) => sprintf('%02d', $h), range(0, 23));
    }

    /** A list of rows as a small table: $columns label => fn(row) => string (escaped). */
    public static function list(array $rows, array $columns, string $empty = 'Nothing yet'): HtmlString
    {
        if (!$rows) {
            return new HtmlString('<p style="opacity:.6;font-size:14px">' . e(__($empty)) . '</p>');
        }
        $head = '';
        foreach (array_keys($columns) as $i => $label) {
            $head .= '<th style="text-align:' . ($i === 0 ? 'left' : 'right') . ';font-weight:600;opacity:.75;padding:6px 8px;font-size:13.5px">' . e(__($label)) . '</th>';
        }
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr style="border-top:1px solid rgba(127,127,127,.15)">';
            $i = 0;
            foreach ($columns as $render) {
                $cell = $render($row);
                $body .= '<td style="padding:8px;font-size:15px;text-align:' . ($i++ === 0 ? 'left' : 'right') . '">' . ($cell instanceof HtmlString ? $cell->toHtml() : e((string) $cell)) . '</td>';
            }
            $body .= '</tr>';
        }

        return new HtmlString('<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>');
    }
}
