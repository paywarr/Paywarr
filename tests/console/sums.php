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
// Renewals, as often as each falls due: worked out one by one with Paymenter's own step.
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $one = Service::where('status', 'active')->with('plan')->whereHas('plan', fn ($q) => $q->where('type', 'recurring'))->firstOrFail();
    foreach ([['week', 1, 3], ['month', 1, -2], ['month', 1, 31], ['year', 1, 20], ['day', 10, 0]] as $i => [$unit, $period, $in]) {
        $plan = $one->plan->replicate()->forceFill(['billing_unit' => $unit, 'billing_period' => $period]);
        $plan->saveQuietly();
        $one->replicate()->forceFill(['plan_id' => $plan->id, 'price' => 10 + $i, 'expires_at' => $now->addDays($in)])->saveQuietly();
    }
    $left = $one->replicate()->forceFill(['price' => 1000, 'expires_at' => $now->addDays(4)]);
    $left->saveQuietly();
    App\Models\ServiceCancellation::withoutEvents(fn () => App\Models\ServiceCancellation::create(['service_id' => $left->id, 'reason' => 'x', 'type' => 'end_of_period']));
    $to = $now->addDays(89)->endOfDay();
    $own = [];
    foreach (Service::where('status', 'active')->whereNotNull('expires_at')->whereDoesntHave('cancellation')->with('plan')->get() as $service) {
        while ($service->plan?->type === 'recurring' && $service->expires_at <= $to) {
            if ($service->expires_at >= $now->startOfDay()) {
                $own[$service->currency_code][$service->expires_at->toDateString()] = ($own[$service->currency_code][$service->expires_at->toDateString()] ?? 0) + $service->price * $service->quantity;
            }
            $service->expires_at = $service->calculateNextDueDate();
        }
    }
    Cache::flush();
    $ahead = Figures::renewals($now, $to);
    foreach ($own + $ahead as $code => $_) {
        foreach (($own[$code] ?? []) + ($ahead[$code] ?? []) as $day => $_) {
            if (abs(($own[$code][$day] ?? 0) - ($ahead[$code][$day] ?? 0)) > 0.004) {
                throw new RuntimeException("renewals on $day in $code: one by one " . ($own[$code][$day] ?? 0) . ', the console ' . ($ahead[$code][$day] ?? 0));
            }
        }
    }
    if (array_sum($ahead[$one->currency_code]) < 10 * 12) {
        throw new RuntimeException('a weekly subscription renews more than once');
    }
} finally {
    Illuminate\Support\Facades\DB::rollBack();
    Cache::flush();
}
echo 'sums-agree';
