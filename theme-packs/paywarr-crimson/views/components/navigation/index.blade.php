@php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
<header class="cr-top">
    <x-navigation.scope class="cr-wrap">
        <div class="cr-brand">@include('parts.nav.brand')</div>
        @guest
        <nav class="cr-words" aria-label="{{ __('Main pages') }}">@foreach($topLinks as $link)<x-navigation.item :$link />@endforeach</nav>
        @else
        <x-navigation.places as="words" />
        @endguest
        @include('parts.nav.studio-bar')
        <div class="cr-tools">
            @auth
            <x-servers />
            <x-find />
            @endauth
            @include('parts.nav.tools')
        </div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
    <div class="cr-head" aria-hidden="true"><i></i></div>
</header>
