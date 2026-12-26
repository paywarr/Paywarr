@props(['rows', 'calendar', 'price' => false])
{{-- Subscriptions by name, each with the colour of its ring in the sky beside them (components/sky). "media" in a row is what the media servers say of it. --}}
@php($o = 'paywarr-theme::overview.')
@php($rings = collect($calendar['rows'])->filter(fn ($row) => !$row['late'] || ($row['stops'] ?? -1) >= 0)->take(5)->pluck('url')->flip())
<ul class="mr-bodies">
    @foreach($rows as $row)
    @php($servers = collect($row['media']['servers'] ?? []))
    @php($way = $servers->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->values()[0] ?? null)
    @php($down = $servers->filter(fn ($server) => $server['up'] === false)->pluck('name'))
    <li>
        <i @if($rings->has($row['url'])) data-ring="{{ $rings[$row['url']] % 4 }}" @endif data-tone="{{ $row['tone'] }}" aria-hidden="true"></i>
        <div><h2><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></h2><p>{{ $row['status'] }}@if($row['renews']), {{ Str::lcfirst(__($o . 'time.due', ['date' => $row['renews']])) }}@elseif($row['tone'] === 'success'), {{ Str::lcfirst(__($o . 'time.open')) }}@endif @if($price)<br>{{ trim($row['price'] . ' ' . $row['period']) }}@endif @if($down->isNotEmpty())<br>{{ $down->implode(', ') }}: {{ __('not answering') }}@endif</p></div>
        @if($way)<a class="mr-button is-small is-ghost" href="{{ $way['url'] }}" target="_blank" rel="noopener">{{ $way['label'] }}</a>@else<a class="mr-button is-small is-ghost" href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
    </li>
    @endforeach
</ul>
