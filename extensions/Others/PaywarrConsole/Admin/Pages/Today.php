<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use App\Admin\Resources\InvoiceTransactions\InvoiceTransactionResource;
use App\Admin\Resources\ServiceResource;
use App\Admin\Resources\InvoiceResource;
use App\Models\Audit;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Others\PaywarrConsole\Queue;

/** The day: what waits, what came in and what is on its way. */
class Today extends Page
{
    use InConsole;

    protected static ?string $slug = 'today';

    protected static ?string $title = 'Today';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-sun-line';

    protected string $view = 'paywarr-console::today';

    public int $days = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->role !== null;
    }

    public function span(int $days): void
    {
        $this->days = in_array($days, [14, 30, 90], true) ? $days : 30;
    }

    protected function getViewData(): array
    {
        $now = CarbonImmutable::now();
        // As the pages these sums come from.
        $money = InvoiceTransactionResource::canViewAny();
        $services = ServiceResource::canViewAny();
        $data = ['queue' => Queue::items(), 'money' => $money, 'services' => $services, 'hello' => match (true) {
            $now->hour < 5 => __('Still up'), $now->hour < 12 => __('Good morning'), $now->hour < 18 => __('Good afternoon'), default => __('Good evening') }];
        if ($money) {
            $received = Figures::received($now->subDays($this->days - 1)->startOfDay(), $now);
            $before = Figures::sum($earlier = Figures::received($now->subDays(2 * $this->days - 1)->startOfDay(), $now->subDays($this->days)->endOfDay()));
            $ahead = $services ? Figures::renewals($now, $now->addDays((int) ceil($this->days / 2))->endOfDay()) : [];
            $code = Figures::currency();
            $sum = array_sum($received[$code] ?? []);
            $data += ['received' => Figures::sum($received), 'change' => ($before[$code] ?? 0) > 0 ? ($sum - $before[$code]) / $before[$code] : null,
                'expected' => Figures::sum($ahead), 'line' => self::line($received[$code] ?? [], $ahead[$code] ?? [], $earlier[$code] ?? [], $now, $this->days)];
        }
        if ($services) {
            $data += ['monthly' => Figures::monthly(), 'active' => Service::where('status', Service::STATUS_ACTIVE)->count(),
                'joined' => Service::where('status', Service::STATUS_ACTIVE)->where('created_at', '>=', $now->subDays($this->days))->count(),
                'coming' => self::coming($now)];
        }
        if (InvoiceResource::canViewAny()) {
            $data += ['outstanding' => Figures::outstanding()];
        }
        $data += ['activity' => \App\Admin\Resources\Audits\AuditResource::canViewAny() ? Audit::with('user')->latest('id')->limit(7)->get() : collect()];

        return $data;
    }

    /** The next two weeks: who renews each day and for how much. @return list<array{day: CarbonImmutable, names: list<string>, sums: array}> */
    private static function coming(CarbonImmutable $now): array
    {
        $services = Service::where('status', Service::STATUS_ACTIVE)->whereBetween('expires_at', [$now->startOfDay(), $now->addDays(13)->endOfDay()])->with('user:id,first_name,last_name,email')
            ->orderBy('expires_at')->get(['id', 'user_id', 'price', 'quantity', 'currency_code', 'expires_at'])->groupBy(fn ($service) => $service->expires_at->toDateString());
        $days = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $now->addDays($i);
            $today = $services[$day->toDateString()] ?? collect();
            $days[] = ['day' => $day, 'names' => $today->map(fn ($service) => $service->user?->name ?? '?')->all(),
                'sums' => $today->groupBy('currency_code')->map(fn ($same) => $same->sum(fn ($service) => $service->price * max(1, (int) $service->quantity)))->all()];
        }

        return $days;
    }

    /** Received and expected money on one axis with today between them. @return array{bars: list<array>, top: float} */
    private static function line(array $received, array $ahead, array $earlier, CarbonImmutable $now, int $days): array
    {
        $bars = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $now->subDays($i);
            $bars[] = ['day' => $day, 'sum' => max(0, $received[$day->toDateString()] ?? 0), 'kind' => $i === 0 ? 'today' : 'past'];
        }
        for ($i = 1; $i <= (int) ceil($days / 2); $i++) {
            $day = $now->addDays($i);
            $bars[] = ['day' => $day, 'sum' => $ahead[$day->toDateString()] ?? 0, 'kind' => 'ahead'];
        }

        // The same as running totals, with the period before beside it.
        $run = 0;
        $before = 0;
        foreach ($bars as $i => &$bar) {
            $bar['run'] = $run += $bar['sum'];
            $bar['before'] = $i < $days ? $before += max(0, $earlier[$bar['day']->subDays($days)->toDateString()] ?? 0) : null;
        }
        unset($bar);

        return ['bars' => $bars, 'top' => max(1, ...array_column($bars, 'sum')), 'peak' => max(1, $run, $before), 'now' => $days - 1];
    }
}
