@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<header class="em-head">
    <div>
        <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
        <p>{{ $nextDue ? __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) : __($o . ($renewals ? 'all_settled' : 'no_services')) }}</p>
    </div>
    @if($nextDue)<a class="em-btn" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a>@elseif(!$renewals)<a class="em-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a>@endif
</header>
