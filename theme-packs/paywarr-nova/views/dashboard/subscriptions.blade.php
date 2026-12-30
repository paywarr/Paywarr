{{-- What the member has: a stream for each service, as wide as there is time left of what is paid. --}}
@php($o = 'paywarr-theme::overview.')
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@if($mine->isEmpty())
<x-blank :title="__('services.no_services')"><a class="nv-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
@else
<section class="nv-pane nv-have" aria-labelledby="nv-have">
    <header><h2 id="nv-have">{{ __('services.services') }}</h2><a class="nv-go" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }}@if($mine->count() > 6) ({{ $mine->count() }})@endif</a></header>
    <ul>
        @foreach($mine->take(6) as $row)
        @php($servers = collect($row['media']['servers'] ?? []))
        @php($way = $servers->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->values()[0] ?? null)
        @php($down = $servers->filter(fn ($server) => $server['up'] === false)->pluck('name'))
        <li>
            <div><h3><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></h3><p>{{ $row['status'] }}@if($row['renews']), {{ Str::lcfirst(__($o . 'time.due', ['date' => $row['renews']])) }}@endif</p>@if($down->isNotEmpty())<p>{{ $down->implode(', ') }}: {{ __('not answering') }}</p>@endif</div>
            @if($row['progress'] !== null && $row['tone'] === 'success')
            @php($used = round(80 * min(1, $row['progress']), 2))
            <x-flow :bars="[['used', 0, $used], ['left', $used, 80 - $used], ['next', 80, 20]]" :end="80" :span="80" :now="$used" />
            @endif
            @if($way)<a class="nv-btn is-quiet" href="{{ $way['url'] }}" target="_blank" rel="noopener">{{ $way['label'] }}</a>@else<a class="nv-btn is-quiet" href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
        </li>
        @endforeach
    </ul>
</section>
@endif
