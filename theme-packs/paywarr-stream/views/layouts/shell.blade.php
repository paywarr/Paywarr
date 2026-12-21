{{-- Stream: the bar floats over the picture; members get a dock at the bottom on small screens. --}}
<div class="sx-app">
    @if($privateGuest)<x-navigation.private />@else<x-navigation />@endif
    <main class="sx-main">@include('parts.layout.content')</main>
    <x-navigation.footer />
    @auth<x-navigation.dock />@endauth
</div>
<x-notification />
<x-confirmation />
<x-impersonating />
