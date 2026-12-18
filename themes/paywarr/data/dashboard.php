<?php

// The dashboard's greeting and counts. In a view: @php(extract((require base_path('themes/paywarr/data/dashboard.php'))()))
return function (): array {
    $user = auth()->user();
    $danish = app()->getLocale() === 'da';
    $hour = (int) now()->format('G');
    $part = $hour < 5 ? 0 : ($hour < 12 ? 1 : ($hour < 18 ? 2 : 3));

    return [
        'user' => $user,
        'danish' => $danish,
        'active' => $user->services()->where('status', 'active')->count(),
        'pending' => $user->invoices()->where('status', 'pending')->count(),
        'tickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
        'support' => !config('settings.tickets_disabled', false),
        'greeting' => ($danish ? ['Godnat', 'Godmorgen', 'God eftermiddag', 'Godaften'] : ['Good night', 'Good morning', 'Good afternoon', 'Good evening'])[$part],
        'first' => trim((string) ($user->first_name ?? '')) ?: $user->name,
    ];
};
