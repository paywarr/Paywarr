@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
<header class="mr-greeting mr-rise">
    <div class="mr-greeting-copy">
        <h1 data-pw-headline>{{ $greeting }}, <span>{{ $first }}</span></h1>
        @if($nextDue)
        <p class="mr-status is-due"><span class="mr-dot" aria-hidden="true"></span>{{ __($o . 'due_one', ['invoice' => $nextDue['title'], 'amount' => $nextDue['total'], 'when' => $nextDue['due'] ?? '']) }} <a class="mr-text-link" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
        @else
        <p class="mr-status">{{ $mine->isEmpty() ? __($o . 'no_services') : __($o . 'all_settled') }}</p>
        @endif
        @if($mine->isEmpty())
        <a class="mr-button" href="{{ url('/') }}#subscriptions">{{ __($o . 'explore') }}</a>
        @else
        <x-bodies :rows="$mine->take(6)" :$calendar />
        @if($mine->count() > 6)<a class="mr-text-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif
        @endif
    </div>
    <x-sky :$calendar />
</header>
