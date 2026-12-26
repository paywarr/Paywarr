{{-- A wallet with a card for each service. The one that is open shows its days: a hole is punched for each that is used. --}}
@php($o = 'paywarr-theme::overview.')
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@if($mine->isEmpty())
<x-blank :title="__('services.no_services')"><a class="em-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
@else
<section class="em-wallet" aria-label="{{ __('services.services') }}">
    @foreach($mine->take(6) as $row)
    @php($servers = collect($row['media']['servers'] ?? []))
    @php($ways = $servers->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->unique('url')->take(2))
    @php($runs = $row['progress'] !== null && $row['tone'] === 'success')
    <details name="em-wallet" @class(['em-carry', 'is-off' => $row['tone'] !== 'success']) @if($loop->first) open @endif>
        <summary><h2>{{ $row['title'] }}</h2><span>{{ $runs ? ($row['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $row['days']])) : $row['status'] }}</span></summary>
        <div class="em-carry-in">
            <p>{{ $row['status'] }}@if($row['renews']), {{ Str::lcfirst(__($o . 'time.due', ['date' => $row['renews']])) }}@endif. {{ trim($row['price'] . ' ' . $row['period']) }}</p>
            @if($runs)<x-days :days="$row['days']" :progress="$row['progress']" />@endif
            @foreach($servers->take(3) as $server)<p>{{ implode(', ', array_filter([$server['name'], $server['up'] === null ? '' : ($server['up'] ? __('Running') : __('Not answering')), implode(', ', array_slice($server['users'], 0, 2))])) }}</p>@endforeach
            <p class="em-carry-to">@foreach($ways as $way)<a class="em-btn" href="{{ $way['url'] }}" target="_blank" rel="noopener">{{ $way['label'] }}</a>@endforeach<a class="em-btn is-quiet" href="{{ $row['url'] }}" wire:navigate>{{ __('Manage') }}<span class="sr-only"> {{ $row['title'] }}</span></a></p>
        </div>
    </details>
    @endforeach
    <div class="em-pocket">@if($mine->count() > 6)<a class="em-go" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif</div>
</section>
@endif
