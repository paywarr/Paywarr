@props(['links'])
{{-- The member's links that a short menu keeps out of the way. --}}
@if($links)
<details {{ $attributes->merge(['class' => 'pw-more']) }}>
    <summary @if(collect($links)->contains(fn ($link) => $link['active'] ?? false)) data-current @endif>{{ $slot }}<span>{{ __('More') }}</span>@if($waits = collect($links)->sum('count'))<b class="pw-count" aria-hidden="true">{{ min($waits, 99) }}</b>@endif</summary>
    <div>@foreach($links as $link)<a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}<x-navigation.count :link="$link" /></a>@endforeach</div>
</details>
@endif
