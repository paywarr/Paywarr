<?php

use App\Classes\Price;
use App\Enums\InvoiceTransactionStatus;
use App\Models\InvoiceTransaction;

// What the member has paid in each of the last 12 months, less refunds: recorded payments only, in the currency of the latest one.
// In a view: $paid = (require base_path('themes/paywarr/data/payments.php'))()
return function (): ?array {
    $from = now()->startOfMonth()->subMonths(11);
    $payments = InvoiceTransaction::with('invoice.currency')
        ->whereHas('invoice', fn ($invoice) => $invoice->where('user_id', auth()->id()))
        ->where('status', InvoiceTransactionStatus::Succeeded)
        // Paid with account credit: that money was counted when the credit was bought.
        ->where('is_credit_transaction', false)->where('created_at', '>=', $from)->latest('created_at')->get();
    // Amounts in different currencies are never added together.
    $code = $payments->first()?->invoice->currency_code;
    $payments = $payments->filter(fn ($payment) => $payment->invoice->currency_code === $code);
    if ($payments->isEmpty()) {
        return null;
    }
    $currency = $payments->first()->invoice->currency;
    $money = fn (float $amount): string => (string) new Price(['price' => $amount, 'currency' => $currency]);
    $sum = fn ($rows): float => round((float) $rows->sum(fn ($payment) => $payment->amount - $payment->refunded_amount), 2);
    $byMonth = $payments->groupBy(fn ($payment) => $payment->created_at->format('Y-m'));
    $months = [];
    for ($at = 0; $at < 12; $at++) {
        $month = $from->copy()->addMonths($at);
        $amount = $sum($byMonth->get($month->format('Y-m'), collect()));
        $months[] = ['name' => $month->isoFormat('MMM'), 'amount' => $amount, 'text' => $money($amount)];
    }

    return ['total' => $money($sum($payments)), 'months' => $months];
};
