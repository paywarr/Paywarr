// Bitcoin checkout: copies, counts down and asks the server for news. Every text comes from the page.
(() => {
    const start = (root) => {
        if (root.dataset.started) return;
        root.dataset.started = '1';
        const one = (selector) => root.querySelector(selector);
        let ends = Date.now() + Number(root.dataset.remaining) * 1000;
        let final = 'final' in root.dataset;
        let timer;
        let elapsed = null;
        let elapsedStart = 0;
        const initialElapsed = one('[data-elapsed]').dataset.seconds;
        if (initialElapsed !== '') { elapsed = Number(initialElapsed); elapsedStart = performance.now(); }
        const pollStatus = (state) => {
            const status = one('[data-poll-status]');
            status.hidden = final;
            root.dataset.pollState = state;
            one('[data-poll-wait]').hidden = state !== 'waiting';
            one('[data-poll-checking]').hidden = state !== 'checking';
            one('[data-poll-offline]').hidden = state !== 'offline';
        };
        pollStatus('waiting');
        root.dataset.providerUnavailable = one('[data-check-unavailable]').hidden ? '0' : '1';
        let payable = !one('[data-payment]').hidden;
        let lightningEnds = Date.now() + Number(root.dataset.lightningRemaining || 0) * 1000;
        let lightning = root.dataset.lightningAvailable === '1' && Date.now() < lightningEnds;
        const selectMethod = () => {
            const selected = one('input[name="btc-method"]:checked');
            if (!lightning && selected?.value === 'lightning') one('input[value="chain"]').checked = true;
            const useLightning = lightning && one('input[name="btc-method"]:checked')?.value === 'lightning';
            one('[data-methods]').hidden = !payable || !lightning;
            one('[data-payment]').hidden = !payable || useLightning;
            one('[data-lightning]').hidden = !payable || !useLightning;
        };
        root.addEventListener('change', (event) => {
            if (event.target.name === 'btc-method') selectMethod();
        });
        selectMethod();

        const formatTime = (selector, value) => {
            const time = one(selector);
            time.dateTime = value || '';
            time.textContent = value ? new Date(value).toLocaleString() : '';
        };
        const formatElapsed = (value) => value == null ? '' :
            [Math.floor(value / 3600), Math.floor(value / 60) % 60, value % 60].map(n => String(n).padStart(2, '0')).join(':');
        for (const selector of ['[data-checked-at]', '[data-first-at]', '[data-completed-at]']) {
            formatTime(selector, one(selector).dateTime);
        }
        const showReceipt = (receipt) => {
            one('[data-receipt]').hidden = !receipt;
            one('[data-received-row]').hidden = !receipt?.received;
            one('[data-received]').textContent = receipt?.received ?? '';
            for (const [row, time, value] of [
                ['[data-first-row]', '[data-first-at]', receipt?.first_received_at],
                ['[data-completed-row]', '[data-completed-at]', receipt?.completed_at],
            ]) {
                one(row).hidden = !value;
                formatTime(time, value);
            }
            one('[data-elapsed-row]').hidden = receipt?.elapsed_seconds == null;
            elapsed = receipt?.elapsed_seconds ?? null;
            elapsedStart = performance.now();
            one('[data-elapsed]').textContent = formatElapsed(elapsed);
            const ids = receipt?.transactions ?? [];
            one('[data-transactions-row]').hidden = !ids.length;
            one('[data-transactions]').replaceChildren(...ids.map(id => {
                const li = document.createElement('li');
                li.textContent = id;
                return li;
            }));
        };
        const showConfirmation = (confirmation) => {
            one('[data-confirmation]').hidden = !confirmation;
            one('[data-check-row]').hidden = !confirmation?.checked_at;
            formatTime('[data-checked-at]', confirmation?.checked_at);
            one('[data-check-unavailable]').hidden = !confirmation?.unavailable;
            const complete = Boolean(confirmation?.complete);
            one('[data-confirmation-pending]').hidden = complete;
            one('[data-confirmation-complete]').hidden = !complete;
            one('[data-confirmation-timing]').hidden = complete;
            const progress = confirmation?.progress;
            const known = Number.isInteger(progress?.count) && progress.count >= 0 &&
                Number.isInteger(progress?.required) && progress.required > 0;
            const unavailable = one('[data-count-unavailable]');
            if (unavailable) unavailable.hidden = known;
            one('[data-count-row]').hidden = !known;
            one('[data-count-hint]').hidden = !known;
            one('[data-block-count]').textContent = known ? progress.count : '';
            one('[data-block-required]').textContent = known ? progress.required : '';
            const bar = one('[data-block-progress]');
            bar.hidden = complete && !known;
            if (known) {
                bar.max = progress.required;
                bar.value = Math.min(progress.count, progress.required);
            } else {
                bar.removeAttribute('value');
                bar.removeAttribute('max');
            }
        };
        const show = (now) => {
            root.dataset.phase = now.phase;
            if (one('[data-paid]')) one('[data-paid]').hidden = now.phase !== 'credited';
            for (const [selector, text] of [['[data-label]', now.label], ['[data-notice]', now.notice]]) {
                if (one(selector).textContent !== text) one(selector).textContent = text;
            }
            showReceipt(now.receipt);
            showConfirmation(now.confirmation);
            ends = Date.now() + now.remaining * 1000;
            final = now.final;
            if (final) root.dataset.final = '';
            const pay = now.payment;
            payable = Boolean(pay) && now.remaining > 0;
            lightningEnds = Date.now() + Number(pay?.lightning_remaining || 0) * 1000;
            lightning = Boolean(pay?.lightning) && Date.now() < lightningEnds;
            one('[data-deadline]').hidden = !payable;
            selectMethod();
            for (const el of root.querySelectorAll('[data-value]')) {
                const value = pay?.[el.dataset.value] ?? '';
                if (el.value !== value) el.value = value;
            }
            for (const el of root.querySelectorAll('[data-src]')) el.src = pay?.[el.dataset.src] ?? '';
            for (const el of root.querySelectorAll('[data-href]')) el.href = pay?.[el.dataset.href] ?? '#';
        };
        const ask = async () => {
            if (!root.isConnected || final) return;
            pollStatus('checking');
            try {
                const answer = await fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!answer.ok) throw new Error(String(answer.status));
                show(await answer.json());
                pollStatus('waiting');
                root.dataset.providerUnavailable = one('[data-check-unavailable]').hidden ? '0' : '1';
            } catch {
                // Old instructions may no longer be safe to pay.
                one('[data-notice]').textContent = root.dataset.offline;
                pollStatus('offline');
                payable = false;
                selectMethod();
            }
            clearTimeout(timer);
            if (!final) timer = setTimeout(ask, 10000);
        };
        const tick = setInterval(() => {
            if (!root.isConnected || final) return clearInterval(tick);
            if (elapsed !== null && root.dataset.phase === 'confirming' && root.dataset.pollState !== 'offline') {
                one('[data-elapsed]').textContent = formatElapsed(elapsed + Math.floor((performance.now() - elapsedStart) / 1000));
            }
            const left = Math.max(0, Math.round((ends - Date.now()) / 1000));
            one('[data-countdown]').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
            if (lightning && Date.now() >= lightningEnds) {
                lightning = false;
                selectMethod();
            }
            if (left === 0) {
                payable = false;
                selectMethod();
            }
        }, 1000);
        root.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-copy]');
            if (!button) return;
            const field = document.getElementById(button.dataset.copy);
            try {
                await navigator.clipboard.writeText(field.value);
                one('[data-copy-status]').textContent = root.dataset.copied;
            } catch {
                field.select();
                one('[data-copy-status]').textContent = root.dataset.copyFailed;
            }
        });
        timer = setTimeout(ask, 4000);
    };
    const all = () => document.querySelectorAll('[data-btcpay]').forEach(start);
    all();
    document.addEventListener('livewire:navigated', all);
})();
