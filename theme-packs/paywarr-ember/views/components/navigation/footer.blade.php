<footer class="em-foot">
    <span>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}</span>
    @if(theme('motion', true) && theme('ember_effects', 'full') !== 'off')
    {{-- A visitor can stop the movement; their browser remembers it. --}}
    <button type="button" x-data="{ still: localStorage.getItem('ember-still') === '1' }" x-bind:aria-pressed="still"
        x-effect="$el.closest('[data-em-effects]').dataset.emEffects = still ? 'off' : '{{ theme('ember_effects', 'full') === 'calm' ? 'calm' : 'full' }}'; document.documentElement.toggleAttribute('data-pw-still', still); window.dispatchEvent(new Event('paywarr:still'))"
        x-on:click="still = !still; localStorage.setItem('ember-still', still ? '1' : '0')">{{ __('Stop movement') }}</button>
    @endif
    <a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a>
</footer>
