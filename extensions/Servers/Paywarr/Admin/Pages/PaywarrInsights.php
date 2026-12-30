<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\InvoiceTransactions\InvoiceTransactionResource;
use App\Admin\Resources\ServiceResource;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Servers\Paywarr\Admin\Csv;
use Paymenter\Extensions\Servers\Paywarr\DailyFigures;
use Paymenter\Extensions\Servers\Paywarr\MediaFlow;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/** The shop and its media servers over time (docs/insights.md). Each figure asks for the permission of the page its rows are on. */
class PaywarrInsights extends Page
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    /** Paywarr Stats' page. By name: that extension may not be there. */
    private const SERVERS = 'Paymenter\\Extensions\\Others\\PaywarrStats\\Admin\\Pages\\StatsServers';

    private const PERIODS = [30, 90, 365];

    /** Any one of them opens the page; each part then asks for its own. */
    private const PERMISSIONS = ['services' => 'admin.services.viewAny', 'invoices' => 'admin.invoice_transactions.viewAny', 'media' => 'admin.servers.viewAny'];

    protected static string|\BackedEnum|null $navigationIcon = 'ri-line-chart-line';

    protected static ?string $navigationLabel = 'Insights';

    protected static ?string $title = 'Insights';

    protected static ?string $slug = 'paywarr-insights';

    #[Url]
    public string $figure = '';

    #[Url]
    public string $days = '30';

    #[Url]
    public string $currency = '';

    #[Url]
    public string $server = '';

    #[Url]
    public bool $compare = true;

    public static function canAccess(): bool
    {
        return array_filter(array_keys(self::PERMISSIONS), self::may(...)) !== [];
    }

    private static function may(string $what): bool
    {
        return (bool) Auth::user()?->hasPermission(self::PERMISSIONS[$what]);
    }

    /** The figures this person may see and the shop has a use for. */
    private static function figures(): array
    {
        $settings = DailyFigures::settings();
        $span = DailyFigures::span();
        $sources = ['asked' => fn () => (new Paywarr([]))->countsRequests(), 'hours' => $plays = fn () => (new Paywarr([]))->playSource() !== null, 'plays' => $plays, 'peak' => $plays];

        return array_filter(DailyFigures::FIGURES, fn (array $figure, string $key) => self::may($figure[4]) && !in_array($key, $settings['off'], true)
            && (isset($span[$key]) || !isset($sources[$key]) || $sources[$key]()), ARRAY_FILTER_USE_BOTH);
    }

    public function show(string $figure): void
    {
        $this->figure = $figure;
    }

    public function period(int $days): void
    {
        $this->days = (string) $days;
    }

    /** What the address says, or the first that is allowed. @return array{figures: array, figure: string, days: int, currency: string, currencies: list<string>, server: string, servers: array<string, string>} */
    private function chosen(): array
    {
        $figures = self::figures();
        $currencies = array_values(array_unique([Figures::currency(), ...(self::may('services') ? array_keys(Figures::monthly()) : []),
            ...array_keys(DailyFigures::known('monthly') + DailyFigures::known('unpaid'))]));
        $servers = self::may('media') ? DailyFigures::known('hours') + DailyFigures::known('plays') : [];

        return [
            'figures' => $figures,
            'figure' => isset($figures[$this->figure]) ? $this->figure : (string) array_key_first($figures),
            'days' => in_array((int) $this->days, self::PERIODS, true) ? (int) $this->days : self::PERIODS[0],
            'currency' => in_array($this->currency, $currencies, true) ? $this->currency : Figures::currency(), 'currencies' => $currencies,
            'server' => isset($servers[$this->server]) ? $this->server : '', 'servers' => $servers,
        ];
    }

    private static function text(?float $value, string $kind, string $currency): string
    {
        return $value === null ? __('Not counted') : match ($kind) {
            'money' => Figures::money($value, $currency),
            'hours' => __(':count h', ['count' => number_format($value, $value < 100 ? 1 : 0)]),
            default => number_format($value),
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Csv::action('insights', function (): array {
                $chosen = $this->chosen();
                $rows = [];
                foreach ($chosen['figures'] as $key => $figure) {
                    foreach ($figure[3] === 'money' ? $chosen['currencies'] : [$chosen['server']] as $source) {
                        $where = $figure[3] === 'money' ? $source : (in_array($key, ['hours', 'plays'], true) && $source !== '' ? $chosen['servers'][$source] : __('All'));
                        foreach ((new Paywarr([]))->insight($key, $chosen['days'], $source)['days'] as $day => $value) {
                            // An empty cell is a day that was not counted.
                            $rows[] = [$day, __($figure[0]), $where, $value === null ? '' : round($value, 2)];
                        }
                    }
                }

                return [[__('Day'), __('Figure'), __('Currency or server'), __('Value')], $rows];
            }),
            Action::make('collect')->label('What is counted')->modalSubmitActionLabel('Save')->icon('ri-settings-3-line')->color('gray')
                ->visible(fn () => self::maySet())
                ->modalDescription('Totals for each day only: no names, no titles and nothing about who watched what.')
                ->fillForm(function (): array {
                    $settings = DailyFigures::settings();

                    return ['figures' => array_values(array_diff(array_keys(self::counted()), $settings['off']))] + $settings;
                })
                ->schema([
                    Toggle::make('on')->label('Count each day')->helperText('Off: nothing new is counted. What is kept stays until it is too old.'),
                    CheckboxList::make('figures')->label('Figures')->options(array_map(fn (array $figure) => __($figure[0]), self::counted()))
                        ->descriptions(array_map(fn (array $figure) => __($figure[1]), self::counted())),
                    Select::make('every')->label('Look at the screens in use')->options([5 => 'Every 5 minutes', 15 => 'Every 15 minutes', 60 => 'Once an hour'])->selectablePlaceholder(false)->required(),
                    Select::make('years')->label('Keep for')->options([1 => '1 year', 2 => '2 years', 5 => '5 years'])->selectablePlaceholder(false)->required()->live()
                        ->helperText(function (Get $get): string {
                            $before = DailyFigures::oldest((int) ($get('years') ?: DailyFigures::DEFAULTS['years']), time());
                            $days = DailyFigures::ready() ? DB::table('paywarr_daily')->where('day', '<', $before)->distinct()->count('day') : 0;

                            return $days ? __('Saving this removes the totals of :count days before :day. They can\'t be brought back.', ['count' => $days, 'day' => $before]) : __('Nothing kept now is older than that.');
                        }),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::maySet(), 403);
                    Paywarr::storePut('insights', DailyFigures::clean(['off' => array_diff(array_keys(self::counted()), $data['figures'] ?? [])] + $data));
                    Notification::make()->title('Saved')->success()->send();
                }),
        ];
    }

    private static function maySet(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.settings.update');
    }

    private static function counted(): array
    {
        return array_diff_key(DailyFigures::FIGURES, array_flip(DailyFigures::LIVE));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => new HtmlString(view()->file(__DIR__ . '/../../resources/views/admin/insights.blade.php', $this->data())->render()))]);
    }

    private function data(): array
    {
        $chosen = $this->chosen();
        $paywarr = new Paywarr([]);
        $read = $cards = [];
        foreach ($chosen['figures'] as $key => [$label, , $how, $kind]) {
            $read[$key] = $paywarr->insight($key, $chosen['days'], $kind === 'money' ? $chosen['currency'] : $chosen['server']);
            $values = array_values($read[$key]['days']);
            $cards[$key] = ['label' => $label, 'value' => self::text($read[$key]['value'], $kind, $chosen['currency']), 'change' => $read[$key]['change'],
                'counted' => $how === 'last' ? null : self::part($values)] + self::small($values);
        }

        return $chosen + [
            'cards' => $cards,
            'chart' => $chosen['figure'] === '' ? null : $this->chart($chosen, $read[$chosen['figure']]),
            'needs' => array_slice(Queue::items(), 0, 5),
            'waiting' => Queue::count(),
            'expected' => self::may('services') ? self::expected($chosen['currency']) : null,
            'months' => self::may('services') ? self::months() : null,
            'steps' => self::may('media') ? Cache::get('paywarr:flow:counts') : null,
            'stages' => MediaFlow::STAGES,
            'busy' => self::may('media') ? $paywarr->busyHours() : null,
            'watches' => self::may('media') && $paywarr->playSource() !== null,
            'record' => $this->record($chosen['figures']),
            'on' => DailyFigures::settings()['on'],
            'years' => DailyFigures::settings()['years'],
        ];
    }

    private function chart(array $chosen, array $read): array
    {
        [$label, $means, $how, $kind] = $chosen['figures'][$chosen['figure']];
        $values = array_values($read['days']);
        $before = $this->compare ? array_values($read['before']) : [];
        $top = self::top([...$values, ...$before]);
        $points = $gaps = [];
        foreach (array_keys($read['days']) as $i => $day) {
            $points[] = [CarbonImmutable::parse($day)->translatedFormat('D j M Y'), self::text($values[$i], $kind, $chosen['currency']),
                $before ? self::text($before[$i], $kind, $chosen['currency']) : null, $values[$i] === null ? null : round(100 * (1 - max(0, $values[$i]) / $top), 2)];
            if ($values[$i] === null) {
                $last = array_key_last($gaps);
                if ($last !== null && $gaps[$last][1] === $i - 1) {
                    $gaps[$last][1] = $i;
                } else {
                    $gaps[] = [$i, $i];
                }
            }
        }
        $days = array_keys($read['days']);
        $marks = array_unique([0, intdiv(count($days), 3), intdiv(2 * count($days), 3), count($days) - 1]);

        return ['label' => $label, 'means' => $means, 'how' => $how, 'points' => $points, 'gaps' => $gaps, 'n' => count($points),
            'line' => self::line($values, $top), 'area' => self::line($values, $top, true), 'before' => $before ? self::line($before, $top) : '',
            'counted' => count(array_filter($values, fn ($value) => $value !== null)),
            'scale' => [self::text($top, $kind, $chosen['currency']), self::text($top / 2, $kind, $chosen['currency']), self::text(0, $kind, $chosen['currency'])],
            'axis' => array_map(fn (int $i) => [$i, CarbonImmutable::parse($days[$i])->translatedFormat('j M')], $marks),
            'more' => self::behind($chosen['figure'])];
    }

    /** The page with the rows behind a figure, for those who may open it. @return array{0: string, 1: string}|null */
    private static function behind(string $figure): ?array
    {
        [$page, $label] = match ($figure) {
            'monthly', 'active' => [ServiceResource::class, 'See the subscriptions'],
            'received' => [InvoiceTransactionResource::class, 'See the payments'],
            'unpaid' => [InvoiceResource::class, 'See the invoices'],
            'asked' => [PaywarrMediaOperations::class, 'See the requests'],
            default => [self::SERVERS, 'See each server'],
        };
        try {
            return class_exists($page) && $page::canAccess() ? [$page::getUrl(), $label] : null;
        } catch (Throwable) {
            return null; // Paywarr Stats is not switched on.
        }
    }

    /** What active subscriptions renew for in the next 30 days. */
    private static function expected(string $currency): array
    {
        $from = CarbonImmutable::today();
        $sums = Figures::renewals($from, $from->addDays(29)->endOfDay())[$currency] ?? [];
        $days = array_map('floatval', array_replace(array_fill_keys(DailyFigures::days($from->toDateString(), $from->addDays(29)->toDateString()), 0), $sums));
        $top = max(0.01, ...array_values($days));

        return ['total' => Figures::money(array_sum($days), $currency), 'bars' => array_map(fn (string $day, float $sum) => [CarbonImmutable::parse($day)->translatedFormat('D j M'), Figures::money($sum, $currency), round($sum / $top, 4)], array_keys($days), $days)];
    }

    /** Customers month by month, newest first. */
    private static function months(): array
    {
        $rows = [];
        foreach (['start', 'left', 'came'] as $figure) {
            foreach (DailyFigures::read($figure, '2000-01-01', date('Y-m-d'))['shop']['days'] ?? [] as $day => $value) {
                $rows[$day][$figure] = (int) $value;
            }
        }
        krsort($rows);

        return array_map(fn (string $day, array $row) => $row + ['month' => CarbonImmutable::parse($day)->translatedFormat('F Y'), 'stayed' => $row['start'] ? (int) round(100 * ($row['start'] - $row['left']) / $row['start']) : null],
            array_slice(array_keys($rows), 0, 12), array_slice($rows, 0, 12));
    }

    /** Where each figure comes from and how far back it goes. */
    private function record(array $figures): array
    {
        $span = DailyFigures::span();
        $names = ['hours' => DailyFigures::known('hours'), 'plays' => DailyFigures::known('plays'), 'peak' => DailyFigures::known('peak'), 'asked' => DailyFigures::known('asked')];
        $rows = [];
        foreach ($figures as $key => [$label]) {
            $live = in_array($key, DailyFigures::LIVE, true);
            $rows[] = [$label, $live || !isset($names[$key]) ? __('The shop') : (implode(', ', array_unique($names[$key])) ?: '—'),
                $live ? __('The first payment') : (isset($span[$key]) ? CarbonImmutable::parse($span[$key][0])->translatedFormat('j M Y') : __('Nothing yet')),
                $live ? __('Now') : (isset($span[$key]) ? CarbonImmutable::parse($span[$key][1])->translatedFormat('j M Y') : '—')];
        }

        return $rows;
    }

    /** A round number at or above the highest. */
    private static function top(array $values): float
    {
        $max = max([0, ...array_filter($values, fn ($value) => $value !== null)]);
        if ($max <= 0) {
            return 1;
        }
        $step = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $times) {
            if ($max <= $times * $step) {
                return $times * $step;
            }
        }

        return 10 * $step;
    }

    /** "27 of 30 days" when some were not counted, so that a sum is never read as the whole. */
    private static function part(array $values): ?string
    {
        $counted = count(array_filter($values, fn ($value) => $value !== null));

        return $counted === 0 || $counted === count($values) ? null : __(':counted of :all days', ['counted' => $counted, 'all' => count($values)]);
    }

    /** The small line beside a figure; by week when a line of days would be a smear. */
    private static function small(array $values): array
    {
        if (count($values) > 90) {
            $values = array_map(fn (array $week) => in_array(null, $week, true) ? null : array_sum($week) / count($week), array_chunk($values, 7));
        }

        return ['line' => self::line($values, self::top($values)), 'n' => count($values)];
    }

    /** An SVG path over a box as wide as there are days and 100 high; broken where a day was not counted. */
    private static function line(array $values, float $top, bool $area = false): string
    {
        $path = '';
        $part = [];
        foreach ([...$values, null] as $i => $value) {
            if ($value !== null) {
                $part[] = [$i + .5, round(100 * (1 - max(0, $value) / $top), 2)];

                continue;
            }
            if ($part) {
                $points = implode('L', array_map(fn (array $at) => "$at[0] $at[1]", $part));
                $path .= $area ? 'M' . $part[0][0] . ' 100L' . $points . 'L' . end($part)[0] . ' 100Z' : "M$points" . (count($part) === 1 ? 'h.01' : '');
            }
            $part = [];
        }

        return $path;
    }
}
