(() => {
    'use strict';
    function mount() {
        const root = document.querySelector('[data-monero-wallet]');
        if (!root || root.dataset.mounted) return;
        root.dataset.mounted = 'true';
        const get = name => root.querySelector('[data-wallet-' + name + ']');
        const text = (name, value) => { const el = get(name); if (el) el.textContent = String(value); };
        const hide = (name, hidden) => { const el = get(name); if (el) el.hidden = hidden; };
        const button = get('refresh');
        let pending = false;
        const decimal = value => typeof value === 'string' && /^(?:0|[1-9]\d*)(?:\.\d{1,12})?$/.test(value);
        const uint = value => Number.isSafeInteger(value) && value >= 0;
        const valid = data => data?.available === true && data.network === root.dataset.network &&
            [data.balance,data.unlocked,data.locked].every(decimal) && uint(data.height) &&
            uint(data.blocks_to_unlock) && typeof data.checked_at === 'string' && Number.isFinite(Date.parse(data.checked_at)) &&
            Array.isArray(data.transfers) && data.transfers.length <= 50 &&
            data.transfers.every(row => typeof row.txid === 'string' && /^[a-f0-9]{64}$/.test(row.txid) &&
                decimal(row.amount) && uint(row.confirmations) && uint(row.timestamp) && row.timestamp <= 253402300799 &&
                uint(row.account) && uint(row.address_index) && ['pool','locked','unlocked','review'].includes(row.state));
        function clear() {
            hide('content',true);
            for (const key of ['balance','unlocked','locked','height','blocks','checked']) text(key,'—');
            get('rows')?.replaceChildren();
            text('status',root.dataset.unavailable);
        }
        function render(data) {
            for (const key of ['balance','unlocked','locked','height']) text(key,data[key]);
            text('blocks',data.blocks_to_unlock);
            text('checked',new Date(data.checked_at).toLocaleString());
            text('status',root.dataset.ready);
            const fragment = document.createDocumentFragment();
            for (const transfer of data.transfers) {
                const tr = document.createElement('tr');
                const values = [transfer.txid, transfer.amount + (data.network === 'stagenet' ? ' sXMR' : ' XMR'),
                    String(transfer.confirmations), root.dataset[transfer.state],
                    new Date(transfer.timestamp * 1000).toLocaleString()];
                for (let i=0;i<values.length;i++) {
                    const td = document.createElement('td');
                    td.textContent = values[i];
                    if (i===0) td.className = 'pw-wallet__txid';
                    tr.append(td);
                }
                fragment.append(tr);
            }
            get('rows')?.replaceChildren(fragment);
            hide('empty',data.transfers.length !== 0);
            hide('table',data.transfers.length === 0);
            text('more',data.history_truncated ? root.dataset.more : '');
            hide('more',!data.history_truncated);
            hide('content',false);
        }
        async function refresh() {
            if (pending || !root.isConnected || document.hidden) return;
            pending = true;
            if (button) { button.disabled = true; button.setAttribute('aria-busy','true'); }
            text('status',root.dataset.loading);
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(),65000);
            try {
                const url = new URL(root.dataset.statusUrl,location.href);
                if (url.origin !== location.origin) throw new Error('Invalid origin');
                const response = await fetch(url,{credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{Accept:'application/json'},signal:controller.signal});
                if (!response.ok || response.redirected) throw new Error('Unavailable');
                const data = await response.json();
                if (!valid(data)) throw new Error('Invalid wallet snapshot');
                render(data);
            } catch (_) { clear(); }
            finally {
                clearTimeout(timeout);
                pending = false;
                if (button) { button.disabled = false; button.removeAttribute('aria-busy'); }
            }
        }
        button?.addEventListener('click',refresh);
        const visible = () => { if (!document.hidden) refresh(); };
        document.addEventListener('visibilitychange',visible);
        const interval = setInterval(() => {
            if (!root.isConnected) { clearInterval(interval); document.removeEventListener('visibilitychange',visible); return; }
            refresh();
        },60000);
        refresh();
    }
    document.addEventListener('DOMContentLoaded',mount);
    document.addEventListener('livewire:navigated',mount);
    if (document.readyState !== 'loading') mount();
})();
