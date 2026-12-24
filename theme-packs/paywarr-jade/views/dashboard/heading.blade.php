@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<header class="jd-lead">
    <h1 data-pw-headline>{{ $greeting }}, {{ $first }}</h1>
    <p>{{ Str::ucfirst(now()->isoFormat('dddd D MMMM')) }}</p>
    @if($nextDue)
    <p class="jd-note jd-plate"><x-mark tone="warning" /><span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }}</span><a class="jd-link" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
    @endif
</header>
