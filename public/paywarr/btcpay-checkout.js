// Bitcoin checkout: copies, counts down and asks the server for news. Every text comes from the page.
(() => {
    const start = (root) => {
        if (root.dataset.started) return;
        root.dataset.started = '1';
        const one = (selector) => root.querySelector(selector);
        let ends = Date.now() + Number(root.dataset.remaining) * 1000;
        let final = 'final' in root.dataset;
        let timer;
        let payable = !one('[data-payment]').hidden;
        let lightning = root.dataset.lightningAvailable === '1';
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

        const formatCheck = (value) => {
            const time = one('[data-checked-at]');
            time.dateTime = value || '';
            time.textContent = value ? new Date(value).toLocaleString(document.documentElement.lang || undefined) : '';
        };
        formatCheck(one('[data-checked-at]').dateTime);
        const showConfirmation = (confirmation) => {
            one('[data-confirmation]').hidden = !confirmation;
            one('[data-received-row]').hidden = !confirmation?.received;
            one('[data-received]').textContent = confirmation?.received ?? '';
            one('[data-check-row]').hidden = !confirmation?.checked_at;
            formatCheck(confirmation?.checked_at);
            one('[data-check-unavailable]').hidden = !confirmation?.unavailable;
        };
        const show = (now) => {
            root.dataset.phase = now.phase;
            for (const [selector, text] of [['[data-label]', now.label], ['[data-notice]', now.notice]]) {
                if (one(selector).textContent !== text) one(selector).textContent = text;
            }
            showConfirmation(now.confirmation);
            ends = Date.now() + now.remaining * 1000;
            final = now.final;
            const pay = now.payment;
            payable = Boolean(pay) && now.remaining > 0;
            lightning = Boolean(pay?.lightning);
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
            try {
                const answer = await fetch(root.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!answer.ok) throw new Error(String(answer.status));
                show(await answer.json());
            } catch {
                // Old instructions may no longer be safe to pay.
                one('[data-notice]').textContent = root.dataset.offline;
                payable = false;
                selectMethod();
            }
            clearTimeout(timer);
            if (!final) timer = setTimeout(ask, 10000);
        };
        const tick = setInterval(() => {
            if (!root.isConnected) return clearInterval(tick);
            const left = Math.max(0, Math.round((ends - Date.now()) / 1000));
            one('[data-countdown]').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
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
