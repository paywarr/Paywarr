@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<header class="mr-greeting mr-rise">
    <p class="mr-eyebrow">{{ now()->translatedFormat('l j F') }}</p>
    <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
    @if($nextDue)
    <p class="mr-status is-due"><span class="mr-dot" aria-hidden="true"></span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }} <a class="mr-text-link" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
    @else
    <p class="mr-status"><span class="mr-dot" aria-hidden="true"></span>{{ __($o . 'all_settled') }}</p>
    @endif
</header>
