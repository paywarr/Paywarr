{{-- Cinema: the page runs edge to edge under a bar across the top. --}}
<div class="cn-shell">
    @if($privateGuest)<x-navigation.private />@else<x-navigation />@endif
    <main class="cn-main">@if($privateGuest)<x-scene class="cn-door-scene" :screen="3" />@endif @include('parts.layout.content')</main>
    <x-navigation.footer />
    @auth<x-navigation.tabs />@endauth
</div>
<x-notification />
<x-confirmation />
<x-impersonating />
