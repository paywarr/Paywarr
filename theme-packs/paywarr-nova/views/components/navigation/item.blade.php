@props(['link'])
@if(!empty($link['children']))
<details class="nv-group pw-more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false">
    <summary @if($link['active'] ?? false) data-current @endif><span>{{ $link['name'] }}</span></summary>
    <div>
        @foreach($link['children'] as $child)
        @continue(!($child['condition'] ?? true))
        <a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>
        @endforeach
    </div>
</details>
@else
<a class="nv-link" href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
@endif
