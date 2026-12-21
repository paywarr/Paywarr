<?php

// A signed-in customer's active services, soonest renewal first, with how far the paid period has run (0-100).
// In a view: $continuing = (require base_path('themes/paywarr/data/continuing.php'))()
return function (int $limit = 3): array {
    $user = auth()->user();
    if (!$user) {
        return [];
    }
    $records = require __DIR__ . '/records.php';

    return $user->services()->where('status', 'active')->with(['product', 'plan'])->orderBy('expires_at')->limit($limit)->get()
        ->map(function ($service) use ($records) {
            $row = $records['service']($service);
            $plan = $service->plan;
            $end = $service->expires_at;
            $row['progress'] = 0;
            if ($end && $plan && $plan->type === 'recurring' && $plan->billing_period > 0) {
                $start = $end->copy()->{'sub' . ucfirst($plan->billing_unit) . 's'}($plan->billing_period);
                $length = max(1, $end->getTimestamp() - $start->getTimestamp());
                $row['progress'] = (int) round(min(1, max(0, (now()->getTimestamp() - $start->getTimestamp()) / $length)) * 100);
            }

            return $row;
        })->all();
};
