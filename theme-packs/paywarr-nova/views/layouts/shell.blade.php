{{-- Nova: a quiet bar at the top, the page, and for members the deck at the bottom: where they are, and the next step. --}}
@php($effects = in_array(theme('nova_effects', 'full'), ['full', 'calm', 'off'], true) ? theme('nova_effects', 'full') : 'full')
@php($aurora = in_array(theme('nova_warmth', 'warm'), ['none', 'soft', 'warm', 'strong'], true) ? theme('nova_warmth', 'warm') : 'warm')
@php($spacing = in_array(theme('shape_spacing', 'design'), ['compact', 'roomy'], true) ? theme('shape_spacing') : 'design')
<div class="nv-shell {{ auth()->check() && !$privateGuest ? 'is-member' : 'is-visitor' }}"
    data-nv-effects="{{ theme('motion', true) ? $effects : 'off' }}" data-nv-warmth="{{ $aurora }}" data-nv-spacing="{{ $spacing }}"
    data-nv-light="{{ theme('nova_light', true) ? 'on' : 'off' }}" data-nv-pages="{{ theme('nova_pages', true) ? 'on' : 'off' }}" data-nv-cards="{{ theme('nova_cards', true) ? 'on' : 'off' }}" data-nv-drift="{{ theme('nova_drift', true) ? 'on' : 'off' }}">
    <a class="nv-skip" href="#main">{{ __('Skip to content') }}</a>
    <div class="nv-ambient" aria-hidden="true"><i></i><i></i><i></i></div>
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <main class="nv-main" id="main">
        @include('parts.layout.content')
    </main>
    <x-navigation.footer />
    @if(auth()->check() && !$privateGuest)<x-navigation.deck />@endif
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
