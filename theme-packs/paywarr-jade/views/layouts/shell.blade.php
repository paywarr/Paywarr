{{-- Jade: a guide at the top that opens, the page, and on a phone a bar as the last row of the page, so nothing can end under it. --}}
@php($effects = in_array(theme('jade_effects', 'full'), ['full', 'calm', 'off'], true) ? theme('jade_effects', 'full') : 'full')
@php($metal = in_array(theme('jade_metal', 'brushed'), ['brushed', 'smooth', 'flat'], true) ? theme('jade_metal', 'brushed') : 'brushed')
@php($spacing = in_array(theme('shape_spacing', 'design'), ['compact', 'roomy'], true) ? theme('shape_spacing') : 'design')
@php($on = fn (string $field) => theme($field, true) ? 'on' : 'off')
<div class="jd-shell {{ auth()->check() && !$privateGuest ? 'is-member' : 'is-visitor' }}" data-jd-effects="{{ theme('motion', true) ? $effects : 'off' }}" data-jd-metal="{{ $metal }}" data-jd-spacing="{{ $spacing }}"
    data-jd-seams="{{ $on('jade_seams') }}" data-jd-rim="{{ $on('jade_rim') }}" data-jd-pages="{{ $on('jade_pages') }}" data-jd-finish="{{ $on('jade_finish') }}">
    <a class="jd-skip" href="#main">{{ __('Skip to content') }}</a>
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <main class="jd-main" id="main">
        @include('parts.layout.content')
    </main>
    <x-navigation.footer />
    @if(auth()->check() && !$privateGuest)<x-navigation.places as="tabs" />@endif
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
