<?php

use App\Classes\Price;

require __DIR__ . '/texts.php';

// The member's overview: what renews next, what is still to pay and the latest billing, read-only.
// In a view: @php(extract((require base_path('themes/paywarr/data/overview.php'))()))
return function (int $limit = 5): array {
    // The dashboard's parts each ask for this; one request reads it once.
    $user = auth()->user();
    $memo = "paywarr.overview.{$user->id}.$limit";
    if (request()->attributes->has($memo)) {
        return request()->attributes->get($memo);
    }
    $records = require __DIR__ . '/records.php';
    $services = $user->services()->with(['product', 'plan'])->where('status', 'active')->orderBy('expires_at')->get();
    $open = $user->invoices()->with('items')->where('status', 'pending')->orderBy('due_at')->get();
    $recent = $user->invoices()->with('items')->latest('created_at')->limit($limit)->get();

    $renewals = $services->take($limit)->map(function ($service) use ($records) {
        $row = $records['service']($service);
        $days = $service->expires_at ? max(0, (int) now()->startOfDay()->diffInDays($service->expires_at->copy()->startOfDay(), false)) : null;
        $plan = $service->plan;
        // How far the current period has run, for a quiet progress line; null when the plan does not repeat.
        $length = $plan && $plan->type === 'recurring' && $service->expires_at
            ? max(1, (int) $service->expires_at->copy()->sub($plan->billing_unit, $plan->billing_period)->diffInDays($service->expires_at))
            : null;

        return $row + ['days' => $days, 'progress' => $length && $days !== null ? round(1 - min($days, $length) / $length, 3) : null];
    })->all();

    // Amounts in different currencies are never added together.
    $outstanding = $open->groupBy('currency_code')->map(fn ($invoices) => (string) new Price([
        'price' => $invoices->sum(fn ($invoice) => $invoice->remaining),
        'currency' => $invoices->first()->currency,
    ]))->values()->all();

    $overview = [
        'renewals' => $renewals,
        'activeCount' => $services->count(),
        'outstanding' => $outstanding,
        'nextDue' => $open->first() ? $records['invoice']($open->first()) : null,
        'billing' => $recent->map(fn ($invoice) => $records['invoice']($invoice))->all(),
    ];
    request()->attributes->set($memo, $overview);

    return $overview;
};
