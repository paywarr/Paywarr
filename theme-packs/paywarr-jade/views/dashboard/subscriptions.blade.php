{{-- The rack: a unit for each service, with a meter for what is left of the period and the ways in. --}}
@php($o = 'paywarr-theme::overview.')
@php($mine = collect((require base_path('themes/paywarr/data/subscriptions.php'))()))
@if($mine->isEmpty())
<x-blank :title="__('services.no_services')"><a class="jd-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
@else
<section class="jd-gear" aria-label="{{ __('services.services') }}">
    @foreach($mine->take(6) as $row)
    @php($servers = collect($row['media']['servers'] ?? []))
    @php($ways = $servers->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->unique('url')->take(2))
    <article class="jd-row jd-plate">
        <div class="jd-who"><x-mark :tone="$row['tone']" /><div><h2><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></h2><p>{{ $row['status'] }}@if($row['renews']), {{ Str::lcfirst(__($o . 'time.due', ['date' => $row['renews']])) }}@endif</p></div></div>
        @if($row['progress'] !== null && ($row['days'] > 0 || $row['tone'] === 'success'))
        <x-gauge :left="$row['days']" :of="max($row['length'], $row['days'])" :text="$row['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $row['days']])" />
        @endif
        <div class="jd-tell"><p>{{ trim($row['price'] . ' ' . $row['period']) }}</p>@foreach($servers->take(3) as $server)<p>{{ implode(', ', array_filter([$server['name'], $server['up'] === null ? '' : ($server['up'] ? __('Running') : __('Not answering')), implode(', ', array_slice($server['users'], 0, 2))])) }}</p>@endforeach</div>
        <div class="jd-into">@foreach($ways as $way)<a class="jd-btn is-alt" href="{{ $way['url'] }}" target="_blank" rel="noopener">{{ $way['label'] }}</a>@endforeach @if($ways->isEmpty())<a class="jd-btn is-alt" href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif</div>
    </article>
    @endforeach
</section>
@if($mine->count() > 6)<a class="jd-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ({{ $mine->count() }})</a>@endif
@endif
