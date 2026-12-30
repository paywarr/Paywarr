@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($o = 'paywarr-theme::overview.')
@php($first_late = $calendar['late'][0] ?? null)
@php($next = $calendar['next'])
<header class="pd-head pd-hello">
    <div>
        <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
        <p class="pd-soft">@if($first_late)<b class="pd-bad">{{ $first_late['name'] }}: {{ $first_late['state'] }}.</b> {{ $first_late['then'] }}@elseif($next){{ $next['name'] }}: {{ $next['state'] }}. {{ $next['then'] }}@elseif(!$active){{ __($o . 'no_services') }}@else{{ __($o . 'all_settled') }}@endif</p>
    </div>
    @if($first_late && $first_late['pay'])
    <a class="pd-btn is-main" href="{{ $first_late['pay']['url'] }}" wire:navigate>{{ __($o . 'calendar.pay', ['amount' => $first_late['pay']['amount']]) }}</a>
    @elseif(!$calendar['rows'])
    <a class="pd-btn is-main" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a>
    @endif
</header>
