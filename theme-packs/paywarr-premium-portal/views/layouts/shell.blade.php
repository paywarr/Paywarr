{{-- Premium Portal: a full-height column on the left, the page to its right. --}}
<div class="pp-shell {{ $privateGuest ? 'is-private' : '' }}">
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <div class="pp-stage">
        <main class="pp-main">
            @if($privateGuest)<x-stage />@endif
            @include('parts.layout.content')
        </main>
        <x-navigation.footer />
    </div>
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
