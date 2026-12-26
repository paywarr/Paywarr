{{-- Before anything is painted: light or dark for a design that is both. The visitor's choice is a cookie with one word, so the next page is right from the server. --}}
<script data-navigate-once>
(() => {
    const root = document.documentElement, dim = matchMedia('(prefers-color-scheme: dark)');
    let first = @js($mode);
    const own = () => { try { return document.cookie.match(/(?:^|; )pw_mode=(light|dark)(?:;|$)/)?.[1]; } catch { return null; } };
    const set = () => { const want = {{ theme('mode_visitor', true) ? 'own() || first' : 'first' }}; root.classList.toggle('dark', want === 'dark' || (want === 'device' && dim.matches)); window.dispatchEvent(new CustomEvent('pw-mode')); };
    window.pwMode = (dark) => { first = dark ? 'dark' : 'light'; try { document.cookie = `pw_mode=${first}; path=/; max-age=31536000; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`; } catch { /* a preview without cookies: this page only */ } set(); };
    set();
    dim.addEventListener('change', set);
    document.addEventListener('livewire:navigated', set);
})();
</script>
