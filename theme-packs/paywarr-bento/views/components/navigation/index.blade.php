@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="bn-nav">
    <div class="bn-top">
        @include('parts.nav.brand')
        <div class="bn-top-links">
            @foreach($topLinks as $link)
            @continue(auth()->check() && (in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true)))
            @if(empty($link['children']))<a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
            @else
            <details><summary>{{ $link['name'] }}</summary><div>@foreach($link['children'] as $child)<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach</div></details>
            @endif
            @endforeach
        </div>
        <div class="bn-top-tools">@include('parts.nav.tools')</div>
    </div>
    @auth
    <nav class="bn-dock" aria-label="{{ __('navigation.dashboard') }}">
        <x-navigation.dock-link :url="route('dashboard')" icon="ri-layout-masonry" :name="__('navigation.dashboard')" :active="request()->routeIs('dashboard')" />
        @foreach($sections as $section)
        @foreach($section['links'] as $link)
        @php($url = $link['url'] ?? $link['children'][0]['url'] ?? '')
        @continue($url === '' || rtrim($url, '/') === rtrim(route('dashboard'), '/'))
        <x-navigation.dock-link :url="$url" :icon="$link['icon'] ?? 'ri-apps-2'" :name="$link['name']" :active="$link['active'] ?? false" :spa="$link['spa'] ?? true" />
        @endforeach
        @if($section['key'] === 'staff')<x-navigation.more :links="$more"><x-ri-more-2-line aria-hidden="true" /></x-navigation.more>@endif
        @if($section['staffPanel'] ?? false)<x-navigation.dock-link :url="route('filament.admin.pages.dashboard')" icon="ri-tools" :name="__('navigation.admin')" :active="false" :spa="false" />@endif
        @endforeach
    </nav>
    @endauth
    @include('parts.nav.drawer')
</x-navigation.scope>
