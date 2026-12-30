{{-- Paywarr Default: a member's places on the left and a bar on the phone; a visitor gets the shop's own top line. --}}
@php($movement = (require base_path('themes/paywarr/data/movement.php'))())
<div data-pd-movement="{{ $movement }}" data-pd-side="{{ theme('side', 'names') === 'icons' ? 'icons' : 'names' }}" data-pd-back="{{ in_array(theme('film_back', 'clear'), ['clear', 'soft', 'none'], true) ? theme('film_back', 'clear') : 'clear' }}" class="pd-shell {{ $privateGuest ? 'is-private' : (auth()->check() ? 'is-member' : 'is-visitor') }}">
    <a class="pd-skip" href="#main">{{ __('Skip to content') }}</a>
    @if($privateGuest)
    <x-navigation.private />
    @else
    <x-navigation />
    @endif
    <div class="pd-stage">
        <main class="pd-main" id="main">
            @include('parts.layout.content')
        </main>
        <x-navigation.footer />
    </div>
    <x-notification />
    <x-confirmation />
    <x-impersonating />
</div>
