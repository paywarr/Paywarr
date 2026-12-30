@php($effects = theme('crimson_effects', 'full') === 'calm' ? 'calm' : 'full')
<footer class="cr-foot">
    <div class="cr-wrap">
        <span>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}</span>
        @if(theme('motion', true) && theme('crimson_effects', 'full') !== 'off')
        {{-- A visitor can stop the movement; their browser remembers it. --}}
        <button type="button" x-data="{ still: localStorage.getItem('crimson-still') === '1' }" x-on:click="still = !still; localStorage.setItem('crimson-still', still ? '1' : '0')"
            x-effect="$el.closest('[data-cr-effects]').dataset.crEffects = still ? 'off' : '{{ $effects }}'; document.documentElement.toggleAttribute('data-pw-still', still); window.dispatchEvent(new Event('paywarr:still'))" x-bind:aria-pressed="still">{{ __('Stop movement') }}</button>
        @endif
        <a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a>
    </div>
</footer>
