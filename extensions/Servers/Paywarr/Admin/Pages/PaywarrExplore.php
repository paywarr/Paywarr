<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use Carbon\CarbonImmutable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
use Paymenter\Extensions\Servers\Paywarr\Chart;
use Paymenter\Extensions\Servers\Paywarr\DailyFigures;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/** Every figure of Insights at once, read on the same day: what happened together. The same figures, asking for the same permissions. */
class PaywarrExplore extends PaywarrInsights
{
    protected static string|\BackedEnum|null $navigationIcon = 'ri-compass-3-line';

    protected static ?string $navigationLabel = 'Explore';

    protected static ?string $title = 'Explore';

    protected static ?string $slug = 'paywarr-explore';

    public function getHeading(): string
    {
        return __('Explore');
    }

    public function getSubheading(): ?string
    {
        return __('Every figure on one timeline. Point at a day to read all of them.');
    }

    protected function getHeaderActions(): array
    {
        // The CSV file. What is counted is set on Insights.
        return array_slice(parent::getHeaderActions(), 0, 1);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => Report::page(__DIR__ . '/../../resources/views/admin/explore.blade.php', $this->data()))]);
    }

    protected function data(): array
    {
        if ($this->shown !== null) {
            return $this->shown;
        }
        $chosen = $this->chosen();
        $paywarr = new Paywarr([]);
        $charts = [];
        foreach ($chosen['figures'] as $key => [$label, , $how, $kind]) {
            $read = $paywarr->insight($key, $chosen['days'], $kind === 'money' ? $chosen['currency'] : $chosen['server']);
            $change = $read['change'];
            $charts[$key] = ['chart' => self::plot($chosen, $key, $read, $this->compare), 'lead' => ['label' => __($label), 'value' => self::text($read['value'], $kind, $chosen['currency']),
                'change' => $change === null ? (($how === 'last' ? null : self::part($read['days'])) ?? __('Not compared')) : ($change === 0 ? __('The same as before') : __($change < 0 ? ':count% less' : ':count% more', ['count' => number_format(abs($change))])),
                'url' => PaywarrInsights::getUrl(['figure' => $key] + array_filter(['days' => $chosen['days'], 'currency' => $kind === 'money' ? $chosen['currency'] : '', 'server' => $kind === 'money' ? '' : $chosen['server']]))]];
        }

        return $this->shown = $chosen + [
            'charts' => $charts,
            'compare' => $this->compare,
            'income' => self::may('invoices') ? self::income($chosen) : null,
            'everyone' => $this->everyone(),
            'people' => $this->people,
            'busy' => self::may('media') ? $paywarr->busyHours() : null,
            'watches' => self::may('media') && $paywarr->playSource() !== null,
            'on' => DailyFigures::settings()['on'],
        ];
    }

    /** What was received, each bar stacked of its products: four colors at most, the rest together. */
    private static function income(array $chosen): array
    {
        [$from, $to] = self::span($chosen['days']);
        $products = Figures::productDays($from, $to, $chosen['currency']);
        uasort($products, fn ($a, $b) => array_sum($b['days']) <=> array_sum($a['days']));
        $colored = count($products) > 4 ? 3 : 4;
        $legend = $stack = [];
        $none = array_fill_keys(DailyFigures::days($from->toDateString(), $to->toDateString()), 0.0);
        foreach ($products as $id => $part) {
            $place = count($stack) < $colored ? count($stack) + 1 : 'rest';
            $legend[$place] ??= $place === 'rest' ? __('Other') : self::product($id, $part['name']);
            foreach (array_replace($none, $part['days']) as $day => $sum) {
                $stack[$place][$day] = ($stack[$place][$day] ?? 0) + $sum;
            }
        }
        $size = self::size('sum', $chosen['days']);
        $bars = array_map(fn (array $days) => Chart::group('sum', $days, $size), $stack);
        $say = fn (?float $sum) => Figures::money((float) $sum, $chosen['currency']);
        $points = [];
        foreach (Chart::group('sum', $none, $size) as $i => $group) {
            $parts = array_filter(array_map(fn (array $bar) => $bar[$i]['value'], $bars), fn ($sum) => $sum > 0);
            $all = array_sum($parts);
            $points[] = ['at' => self::between($group['from'], $group['to']), 'tick' => CarbonImmutable::parse($group['from'])->translatedFormat('j M'), 'value' => $all,
                'parts' => array_map(fn ($place, float $sum) => [$place, $legend[$place], 100 * $sum / $all, $say($sum)], array_keys($parts), $parts)];
        }

        return ['legend' => $legend, 'chart' => $products ? Chart::plot($points, $say) : null];
    }

    /** Customers by how their viewing moved, those who lost most first. Null: not for this person, or Paywarr Stats is not on. */
    private function everyone(): ?array
    {
        $page = self::PEOPLE;
        try {
            return class_exists($page) && $page::canAccess() ? ['rows' => $this->people ? $page::everyone() : null, 'url' => $page::everyoneUrl()] : null;
        } catch (Throwable $e) {
            report($e);

            return ['rows' => [], 'failed' => true, 'url' => null];
        }
    }
}
