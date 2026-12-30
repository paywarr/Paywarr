(() => {
    'use strict';
    // Native invoice checkout: recover from transient errors without ever re-enabling
    // an expired or already-detected payment. The diagnostic page keeps its own behavior.
    function mountCheckout(root) {
        const get = selector => root.querySelector(selector);
        const label = get('[data-stage-label]');
        const countdown = get('[data-stage-countdown]');
        const deadlinePanel = get('[data-checkout-deadline]');
        const progressPanel = get('[data-checkout-progress]');
        const countLabel = get('[data-checkout-count]');
        const progressBar = get('[data-checkout-bar]');
        const timelyPanel = get('[data-checkout-timely]');
        let timely = root.dataset.timely === 'true';
        const details = get('[data-stage-payment]');
        const checked = get('[data-stage-checked]');
        const notice = get('[data-checkout-notice]');
        const copyStatus = get('[data-checkout-copy-status]');
        const qr = get('[data-checkout-qr]');
        const amount = get('#stage-quote');
        const address = get('#stage-address');
        const refresh = get('[data-checkout-refresh]');
        const refreshLabel = get('[data-refresh-label]');
        const refreshStatus = get('[data-checkout-refresh-status]');
        const successPanel = get('[data-checkout-success]');
        const phases = ['awaiting','unavailable','confirming','verifying','credited','expired','review'];
        const sendingPhases = ['awaiting','unavailable'];
        const copyButtons = [...root.querySelectorAll('[data-stage-copy]')];
        let phase = phases.includes(root.dataset.phase) ? root.dataset.phase : 'unavailable';
        let deadline = performance.now() + Math.max(0, Number(root.dataset.remaining) || 0) * 1000;
        let pending = false;
        let refreshBusy = false;
        let manualQueued = false;
        let pinned = amount?.value && address?.value ? {amount:amount.value,address:address.value} : null;
        let blocked = ['confirming','verifying','credited','expired','review'].includes(phase);
        const put = (element, value) => {
            if (element && element.textContent !== value) element.textContent = value;
        };
        const pollStatus = get('[data-poll-status]');
        function setPollState(state) {
            root.dataset.pollState = state;
            if (pollStatus) pollStatus.hidden = phase === 'credited';
            for (const [name, selector] of [['waiting','[data-poll-wait]'],['checking','[data-poll-checking]'],['offline','[data-poll-offline]']]) {
                const element = get(selector);
                if (element) element.hidden = state !== name;
            }
        }
        function instructions(payment) {
            if (!payment || typeof payment.amount !== 'string' || !/^\d+(?:\.\d{1,12})?$/.test(payment.amount)
                || typeof payment.address !== 'string' || !/^[78][1-9A-HJ-NP-Za-km-z]{94}$/.test(payment.address)
                || !(payment.qr === null || (typeof payment.qr === 'string' && /^data:image\/svg\+xml;base64,[A-Za-z0-9+/=]+$/.test(payment.qr)))) return false;
            if (pinned && (pinned.amount !== payment.amount || pinned.address !== payment.address)) return false;
            pinned = {amount:payment.amount,address:payment.address};
            if (amount) amount.value = payment.amount;
            if (address) address.value = payment.address;
            if (qr) {
                if (payment.qr && qr.getAttribute('src') !== payment.qr) qr.setAttribute('src',payment.qr);
                if (!payment.qr) qr.removeAttribute('src');
                qr.hidden = !payment.qr;
            }
            return true;
        }
        function showProgress(next, confirmations, detected) {
            timely = timely || detected === true;
            const progress = timely || ['confirming','verifying','credited'].includes(next);
            if (deadlinePanel) deadlinePanel.hidden = progress || next === 'review';
            if (progressPanel) progressPanel.hidden = !progress;
            const pendingTitle = get('[data-confirmation-pending]');
            const completeTitle = get('[data-confirmation-complete]');
            if (pendingTitle) pendingTitle.hidden = next === 'credited';
            if (completeTitle) completeTitle.hidden = next !== 'credited';
            if (timelyPanel) timelyPanel.hidden = !timely || next === 'credited';
            const count = Number.isInteger(confirmations) && confirmations >= 0 && confirmations <= 10 ? confirmations : null;
            put(countLabel, count === null ? '—/10' : count + '/10');
            if (progressBar) {
                if (count === null) progressBar.removeAttribute('value');
                else progressBar.setAttribute('value', String(count));
            }
        }
        function show(next, text, payment = null, confirmations = null, detected = false) {
            if (next === 'awaiting' && (timely || blocked || performance.now() >= deadline || !instructions(payment))) {
                next = performance.now() >= deadline ? 'expired' : 'unavailable';
                text = next === 'expired' ? root.dataset.expired : root.dataset.unavailable;
            }
            if (!sendingPhases.includes(next)) blocked = true;
            phase = next;
            root.dataset.phase = next;
            put(label, text);
            showProgress(next, confirmations, detected);
            if (successPanel) successPanel.hidden = next !== 'credited';
            const payable = next === 'awaiting';
            if (details) details.hidden = !payable;
            for (const button of copyButtons) button.disabled = !payable;
            if (!payable) {
                if (qr) { qr.hidden = true; qr.removeAttribute('src'); }
                if (amount) amount.value = '';
                if (address) address.value = '';
                put(copyStatus, '');
            }
            put(notice, payable ? root.dataset.instructions :
                next === 'credited' ? root.dataset.recorded :
                next === 'confirming' || next === 'verifying' ? (root.dataset.detected || root.dataset.paused) :
                root.dataset.paused);
            const current = next === 'credited' ? 'recorded' : 'payment';
            for (const step of root.querySelectorAll('[data-checkout-step]')) {
                const name = step.dataset.checkoutStep;
                step.toggleAttribute('data-complete', name === 'amount' || (next === 'credited' && name === 'payment'));
                if (name === current) step.setAttribute('aria-current','step');
                else step.removeAttribute('aria-current');
            }
        }
        function tick() {
            const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
            put(countdown, Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2,'0'));
            if (!seconds && !timely && sendingPhases.includes(phase)) show('expired',root.dataset.expired);
        }
        function unavailable() {
            // Keep a recorded payment recorded even if a later status request fails.
            if (phase !== 'credited' && phase !== 'expired') show('unavailable',root.dataset.unavailable);
            setPollState('offline');
            tick();
        }
        async function poll(manual = false) {
            if ((!manual && document.hidden) || !root.isConnected) return;
            if (manual && refresh) {
                refreshBusy = true;
                refresh.disabled = true;
                refresh.setAttribute('aria-busy','true');
                put(refreshLabel,root.dataset.refreshing);
                put(refreshStatus,'');
            }
            if (pending) {
                // A manual click during GET must still request actual verification afterwards.
                if (manual) manualQueued = true;
                return;
            }
            pending = true;
            setPollState('checking');
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(),manual ? 90000 : 12000);
            try {
                const url = new URL(manual ? root.dataset.refreshUrl : root.dataset.statusUrl,location.href);
                if (url.origin !== location.origin || (manual && !root.dataset.csrf)) {
                    if (manual) put(refreshStatus,root.dataset.checkFailed);
                    unavailable(); return;
                }
                const headers = {'Accept':'application/json'};
                if (manual) headers['X-CSRF-TOKEN'] = root.dataset.csrf;
                const res = await fetch(url,{method:manual?'POST':'GET',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers});
                if (!res.ok || res.redirected) {
                    if (manual) put(refreshStatus,root.dataset.checkFailed);
                    unavailable(); return;
                }
                const data = await res.json();
                if (typeof data.label !== 'string' || !phases.includes(data.phase)
                    || typeof data.payment_available !== 'boolean' || !Number.isInteger(data.remaining)
                    || data.remaining < 0 || data.payment_available !== (data.phase === 'awaiting')
                    || (manual && typeof data.check_requested !== 'boolean')) {
                    if (manual) put(refreshStatus,root.dataset.checkFailed);
                    unavailable(); return;
                }
                deadline = Math.min(deadline,performance.now() + data.remaining * 1000);
                put(checked,typeof data.last_checked_at === 'string' ? data.last_checked_at : '—');
                show(data.phase,data.label,data.payment,data.confirmations,data.detected_before_deadline);
                setPollState('waiting');
                if (manual) put(refreshStatus,data.check_requested ? root.dataset.checkStarted : root.dataset.checkSkipped);
                tick();
            } catch (_) {
                if (manual) put(refreshStatus,root.dataset.checkFailed);
                unavailable();
            }
            finally {
                clearTimeout(timeout);
                pending = false;
                if (manualQueued && root.isConnected) {
                    manualQueued = false;
                    void poll(true);
                    return;
                }
                if (refreshBusy && refresh) {
                    refreshBusy = false;
                    refresh.disabled = false;
                    refresh.removeAttribute('aria-busy');
                    put(refreshLabel,root.dataset.retry);
                }
            }
        }
        for (const button of copyButtons) {
            const caption = button.querySelector('[data-copy-label]');
            const original = caption?.textContent || '';
            let feedback;
            button.addEventListener('click',async () => {
                if (phase !== 'awaiting' || details?.hidden || performance.now() >= deadline) return;
                const input = button.dataset.stageCopy === 'stage-quote' ? amount : button.dataset.stageCopy === 'stage-address' ? address : null;
                if (!input || !input.value) return;
                try {
                    await navigator.clipboard.writeText(input.value);
                    if (phase !== 'awaiting') return;
                    put(caption,root.dataset.copied);
                    put(copyStatus,root.dataset.copied);
                    button.dataset.copied = 'true';
                } catch (_) {
                    if (phase !== 'awaiting') return;
                    input.focus(); input.select();
                    put(copyStatus,root.dataset.copyFailed);
                }
                clearTimeout(feedback);
                feedback = setTimeout(() => {
                    put(caption,original);
                    put(copyStatus,'');
                    delete button.dataset.copied;
                },2200);
            });
        }
        refresh?.addEventListener('click',() => poll(true));
        const onVisible = () => { if (!document.hidden) poll(); };
        document.addEventListener('visibilitychange',onVisible);
        tick();
        const tickTimer = setInterval(() => {
            if (!root.isConnected) {
                clearInterval(tickTimer); clearInterval(pollTimer);
                document.removeEventListener('visibilitychange',onVisible);
                return;
            }
            tick();
        },1000);
        const pollTimer = setInterval(poll,15000);
        poll();
    }

    function mount() {
        const root = document.querySelector('[data-monero-stage]');
        if (!root || root.dataset.mounted) return;
        root.dataset.mounted = 'true';
        if (root.dataset.checkout === 'true') { mountCheckout(root); return; }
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
