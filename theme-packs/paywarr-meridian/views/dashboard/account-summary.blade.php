@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
{{-- One without an end date never renews. --}}
@php($next = collect($renewals)->filter(fn ($row) => $row['renews'] && $row['days'] !== null)->values()[0] ?? null)
<dl class="mr-figures mr-rise" style="--i: 1" data-pw-summary>
    <div class="is-wide">
        <dt><a href="{{ route('invoices') }}" wire:navigate>{{ __($o . 'outstanding') }}</a></dt>
        <dd>@if($outstanding){{ implode(' · ', $outstanding) }}@else<span class="mr-muted">{{ __($o . 'nothing_due') }}</span>@endif<span class="sr-only">. {{ __('dashboard.unpaid_invoices') }}: {{ $pending }}</span></dd>
    </div>
    <div class="is-wide">
        <dt>{{ __($o . 'next_renewal') }}</dt>
        <dd>@if($next){{ trans_choice($o . 'in_days', $next['days'], ['count' => $next['days']]) }}<small>{{ $next['title'] }}</small>@else<span class="mr-muted">{{ __($o . 'no_renewal') }}</span>@endif</dd>
    </div>
    <div><dt><a href="{{ route('services') }}" wire:navigate>{{ __('dashboard.active_services') }}</a></dt><dd x-data="{ n: 0 }" x-init="const v = {{ (int) $active }}; if (matchMedia('(prefers-reduced-motion: reduce)').matches) { n = v } else { const t0 = performance.now(); const s = t => { const k = Math.min(1, (t - t0) / 900); n = Math.round(v * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(s) }; requestAnimationFrame(s) }" x-text="n">{{ $active }}</dd></div>
    @if($support)
    <div><dt><a href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.open_tickets') }}</a></dt><dd>{{ $tickets }}</dd></div>
    @endif
</dl>
