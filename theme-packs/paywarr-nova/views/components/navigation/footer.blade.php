<footer class="nv-foot" aria-label="{{ config('app.name') }}">
    <span>{{ __('© :year :app_name. | All rights reserved.', ['year' => date('Y'), 'app_name' => config('app.name')]) }}</span>
    <span>
        @if(theme('motion', true) && theme('nova_effects', 'full') !== 'off')
        {{-- A visitor can stop the movement; their browser remembers it. --}}
        <button type="button" class="nv-still" x-data="{ still: localStorage.getItem('nova-still') === '1' }" :aria-pressed="still"
            x-effect="$el.closest('[data-nv-effects]').dataset.nvEffects = still ? 'off' : '{{ theme('nova_effects', 'full') === 'calm' ? 'calm' : 'full' }}'; document.documentElement.toggleAttribute('data-pw-still', still); window.dispatchEvent(new Event('paywarr:still'))"
            x-on:click="still = !still; localStorage.setItem('nova-still', still ? '1' : '0')">{{ __('Stop movement') }}</button>
        @endif
        <a href="https://paymenter.org" target="_blank" rel="noopener">{{ __('Powered by') }} Paymenter</a>
    </span>
</footer>
