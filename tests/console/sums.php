<?php

// The console's sums, worked out by the database, against Paymenter's own models one by one.
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Others\PaywarrConsole\Figures;

Filament::setCurrentPanel(Filament::getPanel('admin'));
Auth::setUser(User::where('email', 'smoke@example.com')->firstOrFail());
Cache::flush();
$now = CarbonImmutable::now();
$open = $monthly = $received = [];
foreach (Invoice::where('status', 'pending')->get() as $invoice) {
    $open[$invoice->currency_code] = ($open[$invoice->currency_code] ?? 0) + $invoice->remaining;
}
foreach (Service::where('status', 'active')->with('plan')->get() as $service) {
    if ($service->plan?->type === 'recurring') {
        $monthly[$service->currency_code] = ($monthly[$service->currency_code] ?? 0) + Figures::perMonth($service->price * $service->quantity, $service->plan->billing_unit, $service->plan->billing_period);
    }
}
foreach (InvoiceTransaction::where('status', 'succeeded')->where('is_credit_transaction', false)->where('created_at', '>=', $now->subDays(29)->startOfDay())->with('invoice')->get() as $payment) {
    $received[$payment->invoice->currency_code] = ($received[$payment->invoice->currency_code] ?? 0) + $payment->amount - ($payment->refunded_amount ?? 0);
}
foreach (['open' => [$open, Figures::outstanding()['total']], 'monthly' => [$monthly, Figures::monthly()], 'received' => [$received, Figures::sum(Figures::received($now->subDays(29)->startOfDay(), $now))]] as $what => [$own, $console]) {
    foreach ($own + $console as $code => $_) {
        if (abs(($own[$code] ?? 0) - ($console[$code] ?? 0)) > 0.004) {
            throw new RuntimeException("$what in $code: Paymenter says " . ($own[$code] ?? 0) . ', the console ' . ($console[$code] ?? 0));
        }
    }
    if (array_sum($own) <= 0) {
        throw new RuntimeException("$what: nothing to compare");
    }
}
// What each product and each payment method brought in adds up to what was received.
foreach (Figures::received($now->subDays(29)->startOfDay(), $now->endOfDay()) as $code => $days) {
    foreach (['products', 'methods'] as $split) {
        $parts = $split === 'products' ? Figures::products($now->subDays(29)->startOfDay(), $now->endOfDay(), $code) : Figures::methods($now->subDays(29)->startOfDay(), $now->endOfDay(), $code);
        if (abs(array_sum(array_column($parts, 'total')) - array_sum($days)) > 0.01) {
            throw new RuntimeException("$split in $code: " . array_sum(array_column($parts, 'total')) . ' of ' . array_sum($days));
        }
    }
}
// And day by day, as Explore stacks them.
foreach (Figures::received($now->subDays(29)->startOfDay(), $now->endOfDay()) as $code => $days) {
    $stacked = [];
    foreach (Figures::productDays($now->subDays(29)->startOfDay(), $now->endOfDay(), $code) as $part) {
        foreach ($part['days'] as $day => $sum) {
            $stacked[$day] = ($stacked[$day] ?? 0) + $sum;
        }
    }
    foreach ($days + $stacked as $day => $_) {
        if (abs(($days[$day] ?? 0) - ($stacked[$day] ?? 0)) > 0.01) {
            throw new RuntimeException("products on $day in $code: " . ($stacked[$day] ?? 0) . ' of ' . ($days[$day] ?? 0));
        }
    }
}
echo 'sums-agree';
