@props(['link'])
@if(empty($link['children']))
<a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
@else
<details class="pw-more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()">
    <summary @if($link['active'] ?? false) data-current @endif><span>{{ $link['name'] }}</span></summary>
    <div>
        @foreach(collect($link['children'])->filter(fn ($child) => $child['condition'] ?? true) as $child)
        <a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>
        @endforeach
    </div>
</details>
@endif
