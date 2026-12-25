@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($next = $renewals[0] ?? null)
{{-- media/more puts the title to go on with here, once the servers have answered; until then, and without one, the renewal stands. --}}
@php($later = (require base_path('themes/paywarr/data/media.php'))()['later'])
<header class="mr-greeting mr-rise">
    <div class="mr-greeting-copy">
        <p class="mr-eyebrow">{{ now()->translatedFormat('l j F') }}</p>
        <h1 data-pw-headline>{{ $greeting }},<br><span>{{ $first }}</span></h1>
        @if($nextDue)
        <p class="mr-status is-due"><span class="mr-dot" aria-hidden="true"></span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }} <a class="mr-text-link" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
        @else
        <p class="mr-status"><span class="mr-dot" aria-hidden="true"></span>{{ __($o . 'all_settled') }}</p>
        @endif
        @if($later)<div id="mr-now"></div>@endif
    </div>
    @if($later)<div class="mr-orbit-slot" id="mr-disc">@endif
    @if($next && $next['days'] !== null)
    <a class="mr-eclipse" href="{{ $next['url'] }}" wire:navigate style="--p: {{ $next['progress'] ?? 0 }}">
        <span class="mr-eclipse-ring" aria-hidden="true"></span>
        <span class="mr-eclipse-core">
            <small>{{ __($o . 'next_renewal') }}</small>
            <strong>{{ $next['days'] }}</strong>
            <small>{{ trans_choice($o . 'days', $next['days']) }} · {{ $next['title'] }}</small>
        </span>
    </a>
    @endif
    @if($later)</div>@endif
</header>
