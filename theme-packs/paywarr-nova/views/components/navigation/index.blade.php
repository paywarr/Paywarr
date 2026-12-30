@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
<header class="nv-header">
    <x-navigation.scope class="nv-top">
        <div class="nv-brand">@include('parts.nav.brand')</div>
        @include('parts.nav.studio-bar')
        @auth
        <x-find />
        @else
        <nav class="nv-links" aria-label="{{ __('Main pages') }}">
            @foreach($topLinks as $link)<x-navigation.item :link="$link" />@endforeach
        </nav>
        @endauth
        <div class="nv-me">@include('parts.nav.tools')</div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</header>
