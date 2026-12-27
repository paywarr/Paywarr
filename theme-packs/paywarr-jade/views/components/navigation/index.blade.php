@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
<header class="jd-guide">
    <x-navigation.scope class="jd-bar">
        <div class="jd-brand">@include('parts.nav.brand')</div>
        @auth
        <x-navigation.places as="guide" />
        @else
        <nav class="jd-links" aria-label="{{ __('Main pages') }}">
            @foreach($topLinks as $link)<x-navigation.item :link="$link" />@endforeach
        </nav>
        @endauth
        @include('parts.nav.studio-bar')
        <div class="jd-tools">@auth<x-find />@endauth @include('parts.nav.tools')</div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</header>
