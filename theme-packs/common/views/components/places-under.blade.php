@props(['key'])
{{-- The other pages of the place this page is in (data/places.php), as tabs. --}}
@php($place = auth()->check() ? ((require base_path('themes/paywarr/data/places.php'))()['places'][$key] ?? null) : null)
@if($place && $place['links'])
<nav class="pw-subtabs" aria-label="{{ $place['name'] }}">@foreach($place['links'] as $link)<a href="{{ $link['url'] }}" @if($link['spa']) wire:navigate @endif @if($link['active']) aria-current="page" @endif>{{ $link['name'] }}<x-navigation.count :$link /></a>@endforeach</nav>
@endif
