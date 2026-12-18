@php
    $user = Auth::user();
    $active = $user->services()->where('status', 'active')->count();
    $pending = $user->invoices()->where('status', 'pending')->count();
    $support = !config('settings.tickets_disabled', false);
    $danish = app()->getLocale() === 'da';
    $hour = (int) now()->format('G');
    $greeting = $hour < 5 ? 'Good night' : ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'));
    if ($danish) {
        $greeting = $hour < 5 ? 'Godnat' : ($hour < 12 ? 'Godmorgen' : ($hour < 18 ? 'God eftermiddag' : 'Godaften'));
    }
    $first = trim((string) ($user->first_name ?? '')) ?: $user->name;
@endphp
<div class="hub hub-dashboard">
    <x-navigation.breadcrumb />
    <header class="hub-welcome">
        <div style="min-width:0;overflow-wrap:anywhere"><h1>{{ $greeting }}, {{ $first }}</h1><p>{{ __('dashboard.dashboard_description') }}</p></div>
    </header>
    @php($layout = theme('dashboard_layout', 'design'))
    @includeWhen(!in_array($layout, ['single', 'rail', 'board'], true), 'dashboard.content')
    @includeWhen(in_array($layout, ['single', 'rail', 'board'], true), 'dashboard.arranged')
    {!! hook('pages.dashboard') !!}
</div>
