@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="pp-nav">
    <aside class="pp-side" aria-label="{{ config('app.name') }}">
        <div class="pp-side-brand">@include('parts.nav.brand')</div>
        <nav class="pp-side-links">
            @auth
                <x-navigation.item :link="['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'active' => request()->routeIs('dashboard')]" />
            @endauth
            @foreach($topLinks as $link)
                @unless(auth()->check() && in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true))
                <x-navigation.item :link="$link" />
                @endunless
            @endforeach
            @foreach($sections as $section)
                @continue($section['links']->isEmpty() && !($section['staffPanel'] ?? false))
                @if(theme('menu', 'short') === 'full')<p class="pp-side-label">{{ $section['name'] }}</p>@endif
                @if($section['staffPanel'] ?? false)
                <x-navigation.item :link="['name' => __('navigation.admin'), 'url' => route('filament.admin.pages.dashboard'), 'spa' => false]" />
                @endif
                @foreach($section['links'] as $link)
                @unless(rtrim($link['url'] ?? '', '/') === rtrim(route('dashboard'), '/'))
                <x-navigation.item :link="$link" />
                @endunless
                @endforeach
            @endforeach
            <x-navigation.more :links="$more" />
        </nav>
        @guest
        <div class="pp-side-guest">
            <p>{{ __('paywarr-theme::home.member_title') }}</p>
            <a class="pp-button" href="{{ route('login') }}" wire:navigate>{{ __('navigation.login') }}</a>
        </div>
        @endguest
    </aside>
    <header class="pp-top">
        <div class="pp-top-brand">@include('parts.nav.brand')</div>
        <div class="pp-top-tools">@include('parts.nav.tools')</div>
    </header>
    @include('parts.nav.drawer')
</x-navigation.scope>
