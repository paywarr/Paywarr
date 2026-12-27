@props(['as'])
{{-- The member's places: words in the bar, or a dock on a phone. What there is no room for is under "More" and in the menu. --}}
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@if($as === 'dock')
<nav class="cr-tabs" aria-label="{{ __('Main pages') }}">
    @foreach(array_intersect_key($places, array_flip($dock)) as $place)
    <a href="{{ $place['url'] }}" @if(!empty($place['screens'])) data-screens="{{ implode(' ', $place['screens']) }}" @endif @if($place['spa']) wire:navigate @endif @if($place['active']) aria-current="page" @endif>
        <x-dynamic-component :component="$place['icon']" aria-hidden="true" /><span>{{ $place['name'] }}</span>
        <x-navigation.count :link="$place" />
    </a>
    @endforeach
</nav>
@else
@php($more = array_merge($rest, ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
<nav class="cr-words" data-pw-places aria-label="{{ __('Main pages') }}">
    @foreach($places as $place)<a href="{{ $place['url'] }}" @if(!empty($place['screens'])) data-screens="{{ implode(' ', $place['screens']) }}" @endif @if($place['spa']) wire:navigate @endif @if($place['active']) aria-current="page" @endif>{{ $place['name'] }}<x-navigation.count :link="$place" /></a>@endforeach
    <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()" />
</nav>
@endif
