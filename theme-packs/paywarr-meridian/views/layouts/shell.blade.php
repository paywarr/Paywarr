{{-- Meridian: members get a quiet column on the left, visitors a single line at the top. --}}
<div class="mr-shell {{ $privateGuest ? 'is-private' : '' }} {{ auth()->check() ? 'is-member' : 'is-visitor' }}">
    <div class="mr-ambient" aria-hidden="true"><span></span><span></span></div>
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <div class="mr-stage">
        <main class="mr-main" id="main">
            @include('parts.layout.content')
        </main>
        <x-navigation.footer />
    </div>
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
