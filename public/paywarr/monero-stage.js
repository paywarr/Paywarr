(() => {
    'use strict';
    function mount() {
        const root = document.querySelector('[data-monero-stage]');
        if (!root || root.dataset.mounted) return;
        root.dataset.mounted = 'true';
        const label = root.querySelector('[data-stage-label]');
        const countdown = root.querySelector('[data-stage-countdown]');
        const details = root.querySelector('[data-stage-payment]');
        const checked = root.querySelector('[data-stage-checked]');
        let deadline = performance.now() + Math.max(0, Number(root.dataset.remaining) || 0) * 1000;
        let pending = false;
        const hide = () => { if (details) details.hidden = true; };
        function tick() {
            const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
            if (countdown) countdown.textContent = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
            if (!seconds) hide();
        }
        async function poll() {
            if (pending || document.hidden || !root.isConnected) return;
            pending = true;
            try {
                const url = new URL(root.dataset.statusUrl, location.href);
                if (url.origin !== location.origin) { hide(); return; }
                const res = await fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}});
                if (!res.ok || res.redirected) { hide(); return; }
                const data = await res.json();
                if (typeof data.label !== 'string' || typeof data.payment_available !== 'boolean' || !Number.isInteger(data.remaining)) { hide(); return; }
                // Do not extend an existing displayed payment deadline.
                deadline = Math.min(deadline, performance.now() + Math.max(0, data.remaining) * 1000);
                if (label) label.textContent = data.label;
                if (checked) checked.textContent = data.last_checked_at || '—';
                if (!data.payment_available) hide();
                tick();
            } catch (_) {
                // A failed status request must not imply that payment is verified.
                hide();
            } finally { pending = false; }
        }
        root.querySelectorAll('[data-stage-copy]').forEach(button => button.addEventListener('click', async () => {
            const input = document.getElementById(button.dataset.stageCopy);
            if (!input || details?.hidden || performance.now() >= deadline) return;
            try { await navigator.clipboard.writeText(input.value); }
            catch (_) { input.focus(); input.select(); }
        }));
        tick();
        const tickTimer = setInterval(() => {
            if (!root.isConnected) { clearInterval(tickTimer); clearInterval(pollTimer); return; }
            tick();
        }, 1000);
        const pollTimer = setInterval(poll, 15000);
        poll();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount, {once:true});
    else mount();
    document.addEventListener('livewire:navigated', mount);
})();
