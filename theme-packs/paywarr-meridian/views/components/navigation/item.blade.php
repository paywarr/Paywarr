@props(['link', 'child' => false])
@if(!empty($link['children']))
<details class="mr-group" @if($link['active'] ?? false) open @endif>
    <summary @if($link['active'] ?? false) aria-current="true" @endif>{{ $link['name'] }}</summary>
    @foreach($link['children'] as $child)
    @continue(!($child['condition'] ?? true))
    <a class="mr-link is-child" href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>
    @endforeach
</details>
@else
<a @class(['mr-link', 'is-child' => $child]) href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}<x-navigation.count :link="$link" /></a>
@endif
