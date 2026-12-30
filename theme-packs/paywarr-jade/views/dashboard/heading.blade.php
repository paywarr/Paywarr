@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($late = $calendar['late'][0] ?? null)
@php($next = $late ?? $calendar['next'])
<header class="jd-lead jd-plate">
    <div class="jd-display">
        <div><h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
        <p>@if($next){{ $next['name'] }}: {{ $next['state'] }}. {{ $next['then'] }}@elseif(!$active){{ __($o . 'no_services') }}@else{{ __($o . 'all_settled') }}@endif</p></div>
        @if($nextDue)<p class="jd-owed"><span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }}</span><a class="jd-btn" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>@endif
    </div>
</header>
