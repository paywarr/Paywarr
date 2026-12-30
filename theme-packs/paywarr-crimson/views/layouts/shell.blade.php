{{-- Crimson: a bar at the top, the page, and on a phone a dock as the last row of the page, so nothing can end under it. --}}
@php($pick = function (string $field, array $allowed, string $default): string { $value = theme($field, $default); return in_array($value, $allowed, true) ? $value : $default; })
@php($effects = theme('motion', true) ? $pick('crimson_effects', ['full', 'calm', 'off'], 'full') : 'off')
@php($member = auth()->check() && !$privateGuest)
<div class="cr-shell {{ $member ? 'cr-member' : 'cr-visitor' }}" data-cr-effects="{{ $effects }}" data-cr-depth="{{ $pick('crimson_depth', ['slabs', 'single', 'flat'], 'slabs') }}" data-cr-light="{{ $pick('crimson_light', ['none', 'soft', 'normal', 'strong'], 'normal') }}"
    data-cr-width="{{ $pick('crimson_width', ['narrow', 'normal', 'wide'], 'normal') }}" data-cr-spacing="{{ $pick('shape_spacing', ['compact', 'roomy'], 'design') }}"
    @foreach(['pointer', 'pages', 'unlock'] as $switch) data-cr-{{ $switch }}="{{ theme('crimson_' . $switch, true) ? 'on' : 'off' }}" @endforeach>
    <a class="cr-skip" href="#main">{{ __('Skip to content') }}</a>
    @if($privateGuest)
    <x-navigation.private />
    @else
    <x-navigation />
    @endif
    <main class="cr-main" id="main">
        @include('parts.layout.content')
    </main>
    <x-navigation.footer />
    @if($member)
    <x-navigation.places as="dock" />
    @endif
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
