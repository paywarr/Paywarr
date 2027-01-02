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
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;
use Paymenter\Extensions\Servers\Paywarr\Admin\Csv;
use Paymenter\Extensions\Servers\Paywarr\Admin\Report;
use Paymenter\Extensions\Servers\Paywarr\Chart;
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

    /** Who watches less, from the same extension. */
    protected const PEOPLE = 'Paymenter\\Extensions\\Others\\PaywarrStats\\Admin\\Pages\\StatsTrends';

    protected const PERIODS = [30, 90, 365];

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

    /** The first day of the bar that was opened. */
    #[Url]
    public string $day = '';

    /** Reading everyone's plays can take a moment, so the page asks for them once it is shown. */
    public bool $people = false;

    protected ?array $shown = null;

    public static function canAccess(): bool
    {
        return array_filter(array_keys(self::PERMISSIONS), self::may(...)) !== [];
    }

    protected static function may(string $what): bool
    {
        return (bool) Auth::user()?->hasPermission(self::PERMISSIONS[$what]);
    }

    /** The figures this person may see and the shop has a use for. */
    private static function figures(): array
    {
        $settings = DailyFigures::settings();
        $span = DailyFigures::span();
        $sources = ['asked' => fn () => (new Paywarr([]))->countsRequests(), 'hours' => $plays = fn () => (new Paywarr([]))->playSource() !== null, 'plays' => $plays, 'peak' => $plays];

        // What came in first: it is the question this page is opened with.
        return array_filter(['received' => DailyFigures::FIGURES['received']] + DailyFigures::FIGURES, fn (array $figure, string $key) => self::may($figure[4]) && !in_array($key, $settings['off'], true)
            && (isset($span[$key]) || !isset($sources[$key]) || $sources[$key]()), ARRAY_FILTER_USE_BOTH);
    }

    public function show(string $figure): void
    {
        $this->figure = $figure;
        $this->day = '';
    }

    public function period(int $days): void
    {
        $this->days = (string) $days;
        $this->day = '';
    }

    public function open(?string $day): void
    {
        $this->day = $this->day === $day ? '' : (string) $day;
    }

    public function readPeople(): void
    {
        $this->people = true;
    }

    public function getHeading(): string
    {
        return $this->data()['said'][0] ?? __('Insights');
    }

    public function getSubheading(): ?string
    {
        return $this->data()['said'][1] ?? null;
    }

    /** What the address says, or the first that is allowed. @return array{figures: array, figure: string, days: int, currency: string, currencies: list<string>, server: string, servers: array<string, string>} */
    protected function chosen(): array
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

    protected static function text(?float $value, string $kind, string $currency): string
    {
        return $value === null ? __('Not counted') : match ($kind) {
            'money' => Figures::money($value, $currency),
            'hours' => __(':count h', ['count' => number_format($value, $value > 0 && $value < 100 ? 1 : 0)]),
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
        return $schema->components([Html::make(fn () => Report::page(__DIR__ . '/../../resources/views/admin/insights.blade.php', $this->data()))]);
    }

    protected function data(): array
    {
        if ($this->shown !== null) {
            return $this->shown;
        }
        $chosen = $this->chosen();
        $paywarr = new Paywarr([]);
        $read = $cards = [];
        foreach ($chosen['figures'] as $key => [$label, , $how, $kind]) {
            $read[$key] = $paywarr->insight($key, $chosen['days'], $kind === 'money' ? $chosen['currency'] : $chosen['server']);
            $cards[$key] = ['label' => __($label), 'value' => self::text($read[$key]['value'], $kind, $chosen['currency']), 'change' => $read[$key]['change'],
                // More that is owed is not good news, and less is not bad.
                'plain' => $key === 'unpaid', 'note' => $how === 'last' ? null : self::part($read[$key]['days'])];
        }
        $products = self::may('invoices') ? $this->products($chosen) : null;

        return $this->shown = $chosen + [
            'cards' => $cards,
            'said' => $chosen['figure'] === '' ? null : self::said($chosen, $read[$chosen['figure']]),
            'chart' => $chosen['figure'] === '' ? null : $this->chart($chosen, $read[$chosen['figure']]),
            'opened' => $this->opened($chosen, $products),
            'products' => $products,
            'methods' => self::may('invoices') ? array_map(fn (array $method) => $method + ['value' => Figures::money($method['total'], $chosen['currency'])], Figures::methods(...[...self::span($chosen['days']), $chosen['currency']])) : null,
            'less' => $this->less(),
            'people' => $this->people,
            // Overview shows them one by one; without Paywarr Console there is no other page that does.
            'needs' => Route::has('filament.admin.pages.waiting') ? [] : Queue::items(),
            'waiting' => Route::has('filament.admin.pages.waiting') ? Queue::count() : 0,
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

    /** The last days, or as many before them; as "Received" counts them. @return array{CarbonImmutable, CarbonImmutable} */
    protected static function span(int $days, bool $before = false): array
    {
        $to = CarbonImmutable::today()->subDays($before ? $days : 0);

        return [$to->subDays($days - 1), $to->endOfDay()];
    }

    /** What the page opens with: the chosen figure and how it moved. */
    private static function said(array $chosen, array $read): array
    {
        [$label, , $how, $kind] = $chosen['figures'][$chosen['figure']];
        $say = fn (?float $value) => self::text($value, $kind, $chosen['currency']);
        $before = DailyFigures::whole($how, $read['before']);
        $counted = count(array_filter($read['days'], fn ($value) => $value !== null));

        return Report::conclusion($chosen['figure'] === 'received' ? __('Income') : __($label), $say($read['value']), $read['change'], $say($before), $chosen['days'], match (true) {
            $counted === 0 => __('No day in this period was counted.'),
            $how !== 'last' && $counted < count($read['days']) => __(':counted of :all days counted, so it is not compared.', ['counted' => $counted, 'all' => count($read['days'])]),
            $before === 0.0 => __('There was nothing in the :days days before to compare with.', ['days' => $chosen['days']]),
            default => __('The period before was not counted in full, so it is not compared.'),
        }, $how === 'last');
    }

    private function chart(array $chosen, array $read): array
    {
        [$label, $means] = $chosen['figures'][$chosen['figure']];

        return self::plot($chosen, $chosen['figure'], $read, $this->compare) + ['label' => __($label), 'means' => $means, 'opens' => in_array($chosen['figure'], self::OPENS, true), 'more' => self::behind($chosen['figure'])];
    }

    /** One figure over the period, beside the period before. */
    protected static function plot(array $chosen, string $figure, array $read, bool $compare): array
    {
        [, , $how, $kind] = $chosen['figures'][$figure];
        $size = self::size($how, $chosen['days']);
        $before = $compare ? Chart::group($how, $read['before'], $size) : [];
        $points = [];
        foreach (Chart::group($how, $read['days'], $size) as $i => $group) {
            $was = $before[$i] ?? null;
            $points[] = ['at' => self::between($group['from'], $group['to']), 'tick' => CarbonImmutable::parse($group['from'])->translatedFormat('j M'), 'value' => $group['value'],
                // A bar that lacks days is not set against a whole one.
                'before' => $was && $was['counted'] === $was['days'] && $group['counted'] === $group['days'] ? $was['value'] : null,
                'note' => $group['counted'] && $group['counted'] < $group['days'] ? __(':counted of :all days counted', ['counted' => $group['counted'], 'all' => $group['days']]) : null, 'key' => $group['from'], 'to' => $group['to']];
        }

        return Chart::plot($points, fn (?float $value) => self::text($value, $kind, $chosen['currency']), $how === 'last');
    }

    /** Figures whose days can be opened: they are made of products or of servers. */
    private const OPENS = ['received', 'hours', 'plays', 'asked'];

    /** Days in one bar: a year of days would be a smear. */
    protected static function size(string $how, int $days): int
    {
        return $how !== 'last' && $days > 90 ? 7 : 1;
    }

    protected static function between(string $from, string $to): string
    {
        [$from, $to] = [CarbonImmutable::parse($from), CarbonImmutable::parse($to)];

        return $from->equalTo($to) ? $from->translatedFormat('l j F Y') : $from->translatedFormat('j M') . '–' . $to->translatedFormat('j M Y');
    }

    /** What one bar is made of. */
    private function opened(array $chosen, ?array $products): ?array
    {
        $how = $chosen['figures'][$chosen['figure']][2] ?? '';
        if ($this->day === '' || !in_array($chosen['figure'], self::OPENS, true)) {
            return null;
        }
        $end = in_array($chosen['figure'], DailyFigures::WHOLE, true) ? 1 : 0;
        $days = array_fill_keys(DailyFigures::days(date('Y-m-d', strtotime('-' . ($end + $chosen['days'] - 1) . ' days')), date('Y-m-d', strtotime("-$end days"))), null);
        $group = array_values(array_filter(Chart::group($how, $days, self::size($how, $chosen['days'])), fn (array $group) => $group['from'] === $this->day))[0] ?? null;
        if ($group === null) {
            return null;
        }
        $rows = [];
        if ($chosen['figure'] === 'received') {
            $places = array_column($products['rows'] ?? [], 'place', 'id');
            foreach (Figures::products(CarbonImmutable::parse($group['from']), CarbonImmutable::parse($group['to'])->endOfDay(), $chosen['currency']) as $id => $part) {
                $rows[] = ['name' => self::product($id, $part['name']), 'value' => Figures::money($part['total'], $chosen['currency']), 'place' => $places[$id] ?? null];
            }
        } else {
            $names = DailyFigures::known($chosen['figure']);
            foreach (DailyFigures::read($chosen['figure'], $group['from'], $group['to']) as $source => $part) {
                $place = array_search($source, array_keys($names), true);
                $rows[] = ['name' => $part['name'], 'value' => self::text(DailyFigures::whole($how, $part['days']), $chosen['figures'][$chosen['figure']][3], ''), 'place' => $place === false || $place > 3 ? null : $place + 1];
            }
        }

        return ['day' => $group['from'], 'title' => self::between($group['from'], $group['to']), 'rows' => $rows];
    }

    protected static function product(int $id, string $name): string
    {
        return $id ? $name : __('Not a product: credit, or a line written by hand');
    }

    /** Where the money comes from. Four colors at most; every product has its row. */
    private function products(array $chosen): array
    {
        $now = Figures::products(...[...self::span($chosen['days']), $chosen['currency']]);
        $before = Figures::products(...[...self::span($chosen['days'], true), $chosen['currency']]);
        // A product that only lost money still has a row.
        $now += array_map(fn (array $part) => ['total' => 0.0] + $part, $before);
        $all = array_sum(array_column($now, 'total'));
        $colored = count($now) > 4 ? 3 : 4;
        $rows = [];
        foreach ($now as $id => $part) {
            $was = $before[$id]['total'] ?? 0;
            $rows[] = ['id' => $id, 'name' => self::product($id, $part['name']), 'total' => $part['total'], 'value' => Figures::money($part['total'], $chosen['currency']),
                'share' => $all > 0 ? (int) round(100 * $part['total'] / $all) : null, 'change' => $was > 0 ? (int) round(100 * ($part['total'] - $was) / $was) : null, 'place' => count($rows) < $colored ? count($rows) + 1 : null];
        }

        return ['rows' => $rows, 'total' => Figures::money($all, $chosen['currency'])];
    }

    /** Paying customers who watch half or less of what they did. Null: not for this person, or Paywarr Stats is not on. */
    private function less(): ?array
    {
        $page = self::PEOPLE;
        try {
            if (!class_exists($page) || !$page::canAccess()) {
                return null;
            }
            $url = $page::getUrl();

            return ['url' => $url] + ($this->people ? $page::watchingLess() : []);
        } catch (Throwable $e) {
            report($e);

            return isset($url) ? ['url' => $url, 'failed' => true] : null;
        }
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

    /** What active subscriptions renew for in the next 90 days, in nine bars of ten days. */
    private static function expected(string $currency): array
    {
        $from = CarbonImmutable::today();
        $sums = Figures::renewals($from, $from->addDays(89)->endOfDay())[$currency] ?? [];
        $days = array_map('floatval', array_replace(array_fill_keys(DailyFigures::days($from->toDateString(), $from->addDays(89)->toDateString()), 0), $sums));
        $say = fn (string $day) => CarbonImmutable::parse($day)->translatedFormat('j M');

        return ['total' => Figures::money(array_sum($days), $currency), 'month' => Figures::money(array_sum(array_slice($days, 0, 30)), $currency), 'chart' => Chart::plot(array_map(fn (array $part) => ['at' => $say($part['from']) . ' – ' . $say($part['to']),
            'tick' => $say($part['from']), 'value' => $part['value']], Chart::group('sum', $days, 10)), fn (?float $sum) => Figures::money((float) $sum, $currency))];
    }

    /** Customers month by month, at most the last twelve that were counted. */
    private static function months(): array
    {
        $rows = [];
        foreach (['start', 'left', 'came'] as $figure) {
            foreach (DailyFigures::read($figure, '2000-01-01', date('Y-m-d'))['shop']['days'] ?? [] as $day => $value) {
                $rows[$day][$figure] = (float) $value;
            }
        }
        ksort($rows);
        $rows = array_slice($rows, -12);
        $net = (int) (array_sum(array_column($rows, 'came')) - array_sum(array_column($rows, 'left')));
        $points = array_map(fn (string $day, array $row) => ['at' => ucfirst(CarbonImmutable::parse($day)->translatedFormat('F Y')), 'tick' => CarbonImmutable::parse($day)->translatedFormat('M'), 'value' => $row['came'], 'down' => $row['left'],
            'note' => $row['start'] ? __(':stayed% of :start stayed', ['stayed' => round(100 * ($row['start'] - $row['left']) / $row['start']), 'start' => (int) $row['start']]) : null], array_keys($rows), $rows);

        return ['chart' => $rows ? Chart::plot($points, fn (?float $value) => number_format((float) $value)) : null, 'said' => match (true) {
            $rows === [] => __('Who stayed, came and left'),
            $net > 0 => __(':count more customers in the months shown', ['count' => number_format($net)]),
            $net < 0 => __(':count fewer customers in the months shown', ['count' => number_format(-$net)]),
            default => __('As many customers came as left'),
        }];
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

    /** "27 of 30 days" when some were not counted, so that a sum is never read as the whole. */
    protected static function part(array $values): ?string
    {
        $counted = count(array_filter($values, fn ($value) => $value !== null));

        return $counted === 0 || $counted === count($values) ? null : __(':counted of :all days', ['counted' => $counted, 'all' => count($values)]);
    }
}
