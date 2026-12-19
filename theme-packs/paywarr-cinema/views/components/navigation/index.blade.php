@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="cn-nav">
    <header class="cn-bar">
        @include('parts.nav.brand')
        <nav class="cn-bar-links" aria-label="{{ config('app.name') }}">
            @foreach($topLinks as $link)
                @if(!empty($link['children']) && theme('menu', 'short') === 'short')
                <details class="pw-more"><summary @if($link['active'] ?? false) data-current @endif><span>{{ $link['name'] }}</span></summary><div>@foreach($link['children'] as $child)<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach</div></details>
                @elseif(!empty($link['children']))
                @foreach($link['children'] as $child)@continue(rtrim($child['url'], '/') === rtrim(route('dashboard'), '/'))<a href="{{ $child['url'] }}" @if($child['spa'] ?? true) wire:navigate @endif @if($child['active'] ?? false) aria-current="page" @endif>{{ $child['name'] }}</a>@endforeach
                @elseif(!in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true))
                <a href="{{ $link['url'] }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
                @endif
            @endforeach
        </nav>
        <div class="cn-bar-tools">@include('parts.nav.tools')</div>
    </header>
    @auth
    <nav class="cn-strip" aria-label="{{ __('navigation.dashboard') }}">
        <a href="{{ route('dashboard') }}" wire:navigate @if(request()->routeIs('dashboard')) aria-current="page" @endif>{{ __('navigation.dashboard') }}</a>
        @foreach($sections as $section)
            @foreach($section['links'] as $link)
            @php($target = $link['url'] ?? $link['children'][0]['url'] ?? '')
            @continue(!$target || rtrim($target, '/') === rtrim(route('dashboard'), '/'))
            <a href="{{ $target }}" @if($link['spa'] ?? true) wire:navigate @endif @if($link['active'] ?? false) aria-current="page" @endif>{{ $link['name'] }}</a>
            @endforeach
            @if($section['key'] === 'staff')<x-navigation.more :links="$more" />@endif
            @if($section['staffPanel'] ?? false)<a href="{{ route('filament.admin.pages.dashboard') }}">{{ __('navigation.admin') }}</a>@endif
        @endforeach
    </nav>
    @endauth
    @include('parts.nav.drawer')
</x-navigation.scope>
