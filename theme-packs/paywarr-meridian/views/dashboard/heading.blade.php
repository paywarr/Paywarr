@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($calendar = (require base_path('themes/paywarr/data/calendar.php'))())
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@php($rings = collect($calendar['rows'])->filter(fn ($row) => $row['end'] !== null && (!$row['late'] || ($row['stops'] ?? -1) >= 0))->take(5)->pluck('url')->flip())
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
        <ul class="mr-bodies">
            @foreach($mine->take(6) as $row)
            @php($servers = collect($row['media']['servers'] ?? []))
            @php($way = $servers->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->values()[0] ?? null)
            @php($down = $servers->filter(fn ($server) => $server['up'] === false)->pluck('name'))
            <li>
                <i @if($rings->has($row['url'])) data-ring="{{ $rings[$row['url']] % 4 }}" @endif data-tone="{{ $row['tone'] }}" aria-hidden="true"></i>
                <div><h2><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></h2><p>{{ $row['status'] }}@if($row['renews']), {{ Str::lcfirst(__($o . 'time.due', ['date' => $row['renews']])) }}@endif @if($down->isNotEmpty())<br>{{ $down->implode(', ') }}: {{ __('not answering') }}@endif</p></div>
                @if($way)<a class="mr-button is-small is-ghost" href="{{ $way['url'] }}" target="_blank" rel="noopener">{{ $way['label'] }}</a>@else<a class="mr-button is-small is-ghost" href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
            </li>
            @endforeach
        </ul>
        @if($mine->count() > 6)<a class="mr-text-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif
        @endif
    </div>
    <x-sky :$calendar />
</header>
