@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($watched = collect($media['services'])->pluck('servers')->flatten(1)->pluck('up')->filter(fn ($up) => $up !== null))
@php($next = collect($renewals)->filter(fn ($row) => $row['renews'] && $row['days'] !== null && $row['days'] <= 7)->values()[0] ?? null)
<header class="cr-page-h cr-hi">
    <div>
        <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
        <p>
            {{ __('dashboard.active_services') }}: {{ $activeCount }}.
            @if($watched->isNotEmpty()) {{ $watched->contains(false) ? __('A server is not responding.') : __('All servers are running.') }}@endif
            @if($next) <a href="{{ $next['url'] }}" wire:navigate>{{ $next['title'] }}: {{ $next['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $next['days']]) }}</a>@endif
        </p>
    </div>
    @if($nextDue && !$media['actions'])
    <p class="cr-due"><span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }}</span><a class="cr-btn cr-sm cr-lit" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
    @endif
</header>
