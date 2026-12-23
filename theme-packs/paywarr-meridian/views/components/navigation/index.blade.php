@php(extract((require base_path('themes/paywarr/data/navigation.php'))(true)))
<x-navigation.scope class="mr-nav">
    @auth
    <aside class="mr-side" aria-label="{{ config('app.name') }}">
        <div class="mr-side-brand">@include('parts.nav.brand')</div>
        <nav class="mr-side-links">
            <x-navigation.item :link="['name' => __('navigation.dashboard'), 'url' => route('dashboard'), 'active' => request()->routeIs('dashboard')]" />
            @foreach($topLinks as $link)
                @unless(in_array(rtrim($link['url'] ?? '', '/'), $dashboardUrls, true))
                <x-navigation.item :link="$link" />
                @endunless
            @endforeach
            @foreach($sections as $section)
                @continue($section['links']->isEmpty() && !($section['staffPanel'] ?? false))
                <p class="mr-side-label">{{ $section['name'] }}</p>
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
    </aside>
    @endauth
    <header class="mr-top">
        <div class="mr-top-brand">@include('parts.nav.brand')</div>
        @guest
        <nav class="mr-top-links" aria-label="{{ config('app.name') }}">
            @foreach($topLinks as $link)<x-navigation.item :link="$link" />@endforeach
            <x-navigation.more :links="$more" />
        </nav>
        @endguest
        <div class="mr-top-tools">
            @include('parts.nav.tools')
        </div>
    </header>
    @include('parts.nav.drawer')
</x-navigation.scope>
