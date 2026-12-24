{{-- Nova: one bar at the top, the pages under it, and on a phone the five main places at the bottom. --}}
@php($effects = in_array(theme('nova_effects', 'full'), ['full', 'calm', 'off'], true) ? theme('nova_effects', 'full') : 'full')
@php($warmth = in_array(theme('nova_warmth', 'warm'), ['none', 'soft', 'warm', 'strong'], true) ? theme('nova_warmth', 'warm') : 'warm')
@php($spacing = in_array(theme('shape_spacing', 'design'), ['compact', 'roomy'], true) ? theme('shape_spacing') : 'design')
<div class="nv-shell {{ $privateGuest ? 'is-private' : '' }} {{ auth()->check() ? 'is-member' : 'is-visitor' }}"
    data-nv-effects="{{ theme('motion', true) ? $effects : 'off' }}" data-nv-warmth="{{ $warmth }}" data-nv-spacing="{{ $spacing }}"
    data-nv-light="{{ theme('nova_light', true) ? 'on' : 'off' }}" data-nv-pages="{{ theme('nova_pages', true) ? 'on' : 'off' }}" data-nv-cards="{{ theme('nova_cards', true) ? 'on' : 'off' }}" data-nv-drift="{{ theme('nova_drift', true) ? 'on' : 'off' }}">
    <a class="nv-skip" href="#main">{{ __('Skip to content') }}</a>
    <div class="nv-ambient" aria-hidden="true"></div>
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <main class="nv-main" id="main">
        @include('parts.layout.content')
    </main>
    <x-navigation.footer />
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
