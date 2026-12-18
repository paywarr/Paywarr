{{-- Bento: a dock of icons beside a board of tiles. --}}
<div class="bn-shell">
    @if($privateGuest)
    <x-navigation.private />
    @else
    <x-navigation />
    @endif
    <div class="bn-board">
        <main>@include('parts.layout.content')</main>
        <x-navigation.footer />
    </div>
</div>
<x-impersonating />
<x-notification />
<x-confirmation />
