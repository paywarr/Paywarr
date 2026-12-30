{{-- Light or dark, for a design that is both and a shop that lets its visitors choose. The others have one scheme: nothing to switch. --}}
@if((require base_path('themes/paywarr/data/modes.php'))() && theme('mode_visitor', true))
@php(require base_path('themes/paywarr/data/texts.php'))
<button type="button" {{ $attributes->merge(['class' => 'pw-mode']) }} aria-label="{{ __('paywarr-theme::overview.mode') }}" x-data="{ dark: document.documentElement.classList.contains('dark') }" x-on:pw-mode.window="dark = document.documentElement.classList.contains('dark')" x-bind:aria-pressed="dark.toString()" x-on:click="window.pwMode(!dark)">
    <x-ri-sun-line aria-hidden="true" x-show="dark" x-cloak /><x-ri-moon-line aria-hidden="true" x-show="!dark" />
</button>
@endif
