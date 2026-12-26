<?php

use App\Classes\Price;
use App\Enums\InvoiceTransactionStatus;
use App\Models\InvoiceTransaction;

require __DIR__ . '/texts.php';

// The member's days with something on them: what was paid, what renews, ends or stops. The shop's own records only.
// Returns day (from today) => a list of [kind, title, text, address]; kind: paid, pay, goes, ends or stops.
// In a view: @php($days = (require base_path('themes/paywarr/data/days.php'))(-7, 28))
return function (int $from, int $to): array {
    $t = fn (string $key, array $replace = []): string => __('paywarr-theme::overview.calendar.' . $key, $replace);
    $days = [];
    $payments = InvoiceTransaction::with('invoice.currency')->whereHas('invoice', fn ($invoice) => $invoice->where('user_id', auth()->id()))
        ->where('status', InvoiceTransactionStatus::Succeeded)->where('created_at', '>=', now()->startOfDay()->addDays($from))->oldest('created_at')->get();
    foreach ($payments as $payment) {
        $at = (int) now()->startOfDay()->diffInDays($payment->created_at->copy()->startOfDay());
        $days[$at][] = ['paid', (string) new Price(['price' => $payment->amount, 'currency' => $payment->invoice->currency]), __('paywarr-theme::overview.paid'), route('invoices.show', $payment->invoice)];
    }
    foreach ((require __DIR__ . '/calendar.php')()['rows'] as $row) {
        if ($row['end'] === null) {
            continue;
        }
        if ($row['late']) {
            if ($row['stops'] !== null) {
                $days[max(0, $row['stops'])][] = ['stops', $row['name'], $t('on_stops', ['name' => $row['name']]), $row['pay']['url'] ?? $row['url']];
            }
            continue;
        }
        $repeats = $row['len'] && !$row['ends'];
        for ($at = $row['end']; $at <= $to; $at += $row['len']) {
            $kind = !$repeats ? 'ends' : ($row['amount'] > 0 ? 'pay' : 'goes');
            $days[$at][] = [$kind, $kind === 'pay' ? $row['price'] : $row['name'], $kind === 'pay' ? $row['name'] : $t($kind === 'ends' ? 'on_ends' : 'on_goes', ['name' => $row['name']]), $row['url']];
            if (!$repeats) {
                break;
            }
        }
    }

    return array_filter($days, fn (int $at): bool => $at >= $from && $at <= $to, ARRAY_FILTER_USE_KEY);
};
