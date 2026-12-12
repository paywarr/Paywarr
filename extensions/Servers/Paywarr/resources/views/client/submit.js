// One listener across Livewire visits. Keep detached forms out of window handlers.
(() => {
    if (window.paywarrSubmitBound) return;
    window.paywarrSubmitBound = true;
    const selector = '#paywarr-requests form, .pw-welcome form';
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches(selector)) return;
        if (form.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        queueMicrotask(() => {
            if (event.defaultPrevented) form.removeAttribute('aria-busy');
        });
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll(selector).forEach(form => form.removeAttribute('aria-busy'));
    });
})();
