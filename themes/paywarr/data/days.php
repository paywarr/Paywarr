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
    foreach ((require __DIR__ . '/due.php')((require __DIR__ . '/calendar.php')()['rows'], $from, $to) as $at => $events) {
        foreach ($events as [$kind, $row]) {
            $days[$at][] = $kind === 'pay' ? [$kind, $row['price'], $row['name'], $row['url']]
                : [$kind, $row['name'], $t("on_$kind", ['name' => $row['name']]), $kind === 'stops' ? $row['pay']['url'] ?? $row['url'] : $row['url']];
        }
    }

    return $days;
};
