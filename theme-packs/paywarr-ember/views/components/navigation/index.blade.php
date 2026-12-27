@php($member = auth()->check())
@if($member)
@php(extract((require base_path('themes/paywarr/data/places.php'))()))
@php($more = array_merge($rest, ($staff['staffPanel'] ?? false) ? [['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]] : [], collect($staff['links'] ?? [])->filter(fn ($link) => !empty($link['url']))->all()))
@php($here = collect($places)->merge($more)->firstWhere('active', true)['name'] ?? config('app.name'))
@else
@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
@endif
@if($member)
<nav class="em-rail" aria-label="{{ __('Main pages') }}">
    <a class="em-logo" href="{{ route('dashboard') }}" aria-label="{{ config('app.name') }}" wire:navigate><x-logo class="h-8" /></a>
    <div class="em-places" data-pw-places>
        @foreach($places as $link)
        <a href="{{ $link['url'] }}" @if(!empty($link['screens'])) data-screens="{{ implode(' ', $link['screens']) }}" @endif @if($link['spa']) wire:navigate @endif @if($link['active']) aria-current="page" @endif><x-dynamic-component :component="$link['icon']" aria-hidden="true" /><span>{{ $link['name'] }}</span><x-navigation.count :link="$link" /></a>
        @endforeach
    </div>
    <x-navigation.more :links="$more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()"><x-ri-more-2-line aria-hidden="true" /></x-navigation.more>
</nav>
@endif
<header class="em-header">
    <x-navigation.scope class="em-top em-card">
        <div class="em-brand">@include('parts.nav.brand')</div>
        @if($member)
        <b class="em-here">{{ $here }}</b>
        @include('parts.nav.studio-bar')
        <x-finder :links="collect($places)->values()->merge(collect($places)->flatMap(fn ($place) => $place['links']))->merge($more)->merge($accountLinks)" />
        @else
        <nav class="em-links" aria-label="{{ __('Main pages') }}">
            @foreach($topLinks as $link)
            @if(empty($link['children']))
            <a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
            @else
            <details class="pw-more" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false">
                <summary @if($link['active'] ?? false) data-current @endif><span>{{ $link['name'] }}</span></summary>
                <div>@foreach($link['children'] as $child)<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach</div>
            </details>
            @endif
            @endforeach
        </nav>
        @endif
        <div class="em-tools">@include('parts.nav.tools')</div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</header>
