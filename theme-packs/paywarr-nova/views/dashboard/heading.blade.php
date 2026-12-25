@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<header class="nv-lead">
    <div>
        <h1 data-pw-headline data-nv-title>{{ Str::ucfirst(now()->isoFormat('dddd D MMMM')) }}</h1>
        <p data-nv-say>{{ $greeting }}, {{ $first }}. @if($nextDue){{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }}@else{{ __($o . ($renewals ? 'all_settled' : 'no_services')) }}@endif</p>
    </div>
    <p class="nv-owed"><b>{{ $outstanding ? implode(' + ', $outstanding) : __($o . 'nothing_due') }}</b>@if($outstanding)<small>{{ __($o . 'outstanding') }}</small>@endif</p>
    <div id="nv-streak"></div>
</header>
