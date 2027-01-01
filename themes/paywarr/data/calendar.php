<?php

use App\Classes\Price;
use App\Models\Invoice;
use App\Models\Service;

require __DIR__ . '/texts.php';

// The member's subscriptions on one calendar: how far each is paid, when it is to be paid again and what happens then.
// Read from Paymenter only; it promises nothing Paymenter's own schedule does not do. One question for the services and one for their unpaid invoices.
// In a view: @php($calendar = (require base_path('themes/paywarr/data/calendar.php'))()), or with one service for its own page.
return function (?Service $one = null): array {
    $t = fn (string $key, array $replace = []): string => __('paywarr-theme::overview.calendar.' . $key, $replace);
    $user = auth()->user();
    $record = (require __DIR__ . '/records.php')['service'];
    $limit = 24;
    $services = $one ? $one->newCollection([$one]) : $user->services()->with(['product', 'plan', 'cancellation', 'currency'])->whereIn('status', ['active', 'suspended'])
        ->orderByRaw('expires_at is null')->orderBy('expires_at')->limit($limit + 1)->get();
    $more = $services->count() > $limit;
    $services = $services->take($limit);
    $unpaid = [];
    foreach ($services->isEmpty() ? [] : Invoice::where('user_id', $user->id)->where('status', 'pending')->whereHas('items', fn ($items) => $items->where('reference_type', Service::class)->whereIn('reference_id', $services->modelKeys()))->with(['items', 'currency'])->orderBy('due_at')->get() as $invoice) {
        foreach ($invoice->items as $item) {
            if ($item->reference_type === Service::class) {
                $unpaid[$item->reference_id] ??= $invoice;
            }
        }
    }
    $today = now()->startOfDay();
    $until = fn ($date): ?int => $date ? (int) $today->diffInDays($date->copy()->startOfDay(), false) : null;
    $day = fn (int $days): string => $days === 0 ? $t('today') : ($days === 1 ? $t('tomorrow') : $today->copy()->addDays($days)->isoFormat($days > 300 || $days < -300 ? 'D MMMM YYYY' : 'D MMMM'));
    $grace = max(0, (int) config('settings.cronjob_order_suspend', 2));
    $money = fn (float $amount, $currency): string => (string) new Price(['price' => $amount, 'currency' => $currency]);

    $rows = [];
    foreach ($services as $service) {
        $row = $record($service);
        $end = $until($service->expires_at);
        $invoice = $unpaid[$service->id] ?? null;
        $stopped = $service->status === 'suspended';
        $repeats = $service->plan?->type === 'recurring';
        $cancelled = $service->cancellation !== null;
        // As CronJob does it: so many days after the end, or later when staff has given more time.
        $stops = $end === null || $cancelled || $stopped ? null : max($end + $grace, $until($service->suspend_hold_until) ?? PHP_INT_MIN);
        $late = $end !== null && ($end < 0 || $stopped);
        $price = (float) $service->price * (int) $service->quantity;
        $rows[] = $row + [
            'id' => $service->id, 'name' => $row['title'], 'end' => $end, 'len' => $repeats ? (int) $row['length'] : 0,
            'start' => $end !== null && $row['length'] ? $end - $row['length'] : null,
            'stops' => $stops, 'late' => $late, 'ends' => $cancelled, 'stopped' => $stopped, 'amount' => $repeats && !$cancelled ? $price : 0.0, 'currency' => $service->currency,
            'pay' => $invoice ? ['url' => route('invoices.show', $invoice), 'amount' => $money((float) $invoice->remaining, $invoice->currency), 'value' => (float) $invoice->remaining, 'due' => $until($invoice->due_at), 'invoice' => $invoice->id] : null,
            // What it is now, and what happens next. Never "renews by itself": that depends on how the customer pays.
            'state' => match (true) {
                $stopped => $t('stopped'),
                $end === null => $service->plan?->type === 'free' ? $t('free') : $t('once'),
                $late => $t('late'),
                $cancelled => $t('ends', ['day' => $day($end)]),
                default => $t('until', ['day' => $day($end)]),
            },
            'then' => match (true) {
                $stopped => $invoice ? $t('stopped_then') : '',
                $end === null || $cancelled => '',
                $late => $t($stops <= 0 ? 'late_now' : 'late_then', ['day' => $day(max(0, $stops))]),
                $price > 0 => $t('then', ['price' => $row['price'], 'day' => $day($end), 'stops' => $day($stops)]),
                default => $t('then_free'),
            },
        ];
    }

    $line = (require __DIR__ . '/timeline.php')($rows, $one ? 400 : 92);
    // What each day says, in words: the same for the pointer, the keyboard and a screen reader.
    $says = [];
    for ($at = $line['from']; $at <= $line['to']; $at++) {
        $events = $owed = [];
        foreach ($line['rows'] as $row) {
            if ($at >= 0 && $row['pay']) {
                $owed[$row['pay']['invoice']] = [$row['pay']['value'], $row['currency']];
            }
            if ($row['end'] === null) {
                continue;
            }
            // An unpaid invoice is this period's payment already; only the ones after it are added.
            for ($due = $row['end'], $first = true; $row['len'] && $row['amount'] > 0 && !$row['late'] && $due <= $at; $due += $row['len'], $first = false) {
                if ($due >= 0 && !($first && $row['pay'])) {
                    $owed["$row[id]:$due"] = [$row['amount'], $row['currency']];
                }
            }
            if ($row['late'] ? $at === $row['stops'] && $at >= 0 : $at === $row['end'] || ($row['len'] && !$row['ends'] && $at > $row['end'] && ($at - $row['end']) % $row['len'] === 0)) {
                $events[] = $t($row['late'] ? 'on_stops' : ($row['ends'] || !$row['len'] ? 'on_ends' : ($row['amount'] > 0 ? 'on_pays' : 'on_goes')), ['name' => $row['name'], 'price' => $row['price']]);
            }
        }
        $sums = [];
        foreach ($owed as [$amount, $currency]) {
            $sums[$currency->code] = [($sums[$currency->code][0] ?? 0) + $amount, $currency];
        }
        $says[] = ['day' => mb_strtoupper(mb_substr($day($at), 0, 1)) . mb_substr($day($at), 1), 'text' => $events ? implode(' ', $events) : ($at === 0 ? $t('move') : ($at < 0 ? $t('behind') : $t('nothing'))),
            'due' => $at > 0 && $sums ? $t('sum', ['sum' => implode(', ', array_map(fn (array $sum): string => $money(...$sum), $sums))]) : ''];
    }
    $ticks = [];
    for ($at = $line['from'] + 1, $last = -99; $at < $line['to'] - 3; $at++) {
        $date = $today->copy()->addDays($at);
        if (($line['days'] > 90 ? $date->day === 1 : $date->dayOfWeekIso === 1) && $line['x']($at) - $last > 9) {
            $ticks[] = [$last = $line['x']($at), $date->isoFormat($line['days'] > 90 ? 'MMMM' : 'D MMM')];
        }
    }

    return ['rows' => $line['rows'], 'says' => $says, 'today' => -$line['from'], 'days' => $line['days'], 'now' => $line['now'], 'ticks' => $ticks, 'more' => $more,
        // The first one with an end that is not late, and the ones that are.
        'next' => collect($line['rows'])->first(fn (array $row): bool => $row['end'] !== null && !$row['late']),
        'late' => array_values(array_filter($line['rows'], fn (array $row): bool => $row['late'])), 'grace' => $grace,
        // Of a page of services, the ones that are not on the calendar.
        'rest' => fn (iterable $services) => collect($services)->whereNotIn('id', array_column($rows, 'id'))];
};
