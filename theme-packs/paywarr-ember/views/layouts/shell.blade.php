{{-- Ember: members get a rail with labels, a bar and the page; visitors only a floating bar. On a phone the rail is a dock. --}}
@php($effects = in_array(theme('ember_effects', 'full'), ['full', 'calm', 'off'], true) ? theme('ember_effects', 'full') : 'full')
@php($glow = in_array(theme('ember_glow', 'warm'), ['none', 'soft', 'warm'], true) ? theme('ember_glow', 'warm') : 'warm')
@php($spacing = in_array(theme('shape_spacing', 'design'), ['compact', 'roomy'], true) ? theme('shape_spacing') : 'design')
@php($on = fn (string $field) => theme($field, true) ? 'on' : 'off')
<div class="em-shell {{ auth()->check() && !$privateGuest ? 'is-member' : 'is-visitor' }}" data-em-effects="{{ theme('motion', true) ? $effects : 'off' }}" data-em-glow="{{ $glow }}" data-em-spacing="{{ $spacing }}"
    data-em-pointer="{{ $on('ember_pointer') }}" data-em-pages="{{ $on('ember_pages') }}" data-em-payment="{{ $on('ember_payment') }}">
    <a class="em-skip" href="#main">{{ __('Skip to content') }}</a>
    <div class="em-ambient" aria-hidden="true"></div>
    @if($privateGuest)
        <x-navigation.private />
    @else
        <x-navigation />
    @endif
    <div class="em-body">
        <main class="em-main" id="main">
            @include('parts.layout.content')
        </main>
        <x-navigation.footer />
    </div>
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
