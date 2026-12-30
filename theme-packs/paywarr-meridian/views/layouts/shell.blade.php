{{-- Meridian: members get a quiet column on the left, visitors a single line at the top. --}}
<div data-mr-effects="{{ in_array(theme('meridian_effects', 'full'), ['full', 'calm', 'off'], true) ? theme('meridian_effects', 'full') : 'full' }}" class="mr-shell {{ $privateGuest ? 'is-private' : '' }} {{ auth()->check() ? 'is-member' : 'is-visitor' }}">
    <a class="mr-skip" href="#main">{{ __('Skip to content') }}</a>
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
    @if(auth()->check() && !$privateGuest)<x-navigation.dock />@endif
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
