/* Paywarr Console: search, shortcuts, appearance and the settings search. No data leaves the browser here. */
(() => {
    if (window.paywarrConsole) return;
    window.paywarrConsole = true;
    const $ = (q, el = document) => el.querySelector(q);
    const store = { get: (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d } catch { return d } }, set: (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)) } catch { /* private window */ } } };
    const el = (tag, text, more = {}) => Object.assign(document.createElement(tag), text === null ? {} : { textContent: text }, more);
    const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    // Only this shop's own pages.
    const here = (url) => { try { return new URL(url, location.href).origin === location.origin } catch { return false } };
    const go = (url) => { if (here(url)) window.Livewire?.navigate ? window.Livewire.navigate(url) : location.assign(url) };

    /* Appearance */
    const theme = () => localStorage.getItem('pwc-theme') || 'system';
    const paint = () => {
        const dark = theme() === 'dark' || (theme() === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
        document.querySelectorAll('[data-c-theme]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.cTheme === theme()));
        document.querySelectorAll('[data-c-density]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.cDensity === (document.documentElement.dataset.density || 'comfortable')));
    };
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', paint);

    /* Shortcuts */
    const stars = () => store.get('pwc-stars', []).filter((s) => s && here(s.u));
    const drawStars = () => {
        const box = $('[data-c-stars]'), star = $('[data-c-star]');
        if (!box) return;
        box.replaceChildren(...stars().slice(0, 6).map((s) => el('a', s.t, { href: s.u })));
        box.querySelectorAll('a').forEach((a) => a.setAttribute('wire:navigate', ''));
        star?.setAttribute('aria-pressed', stars().some((s) => s.u === location.pathname));
    };

    /* Search */
    let pick = 0, asked = 0, timer;
    const index = () => { try { return JSON.parse($('[data-c-index]').textContent) } catch { return [] } };
    const list = () => $('#c-palette-list');
    const mark = (n) => {
        const links = [...list().querySelectorAll('a')];
        pick = links.length ? (n + links.length) % links.length : 0;
        links.forEach((a, i) => { a.id = 'c-opt-' + i; a.setAttribute('aria-selected', i === pick) });
        links[pick]?.scrollIntoView({ block: 'nearest' });
        const input = $('.c-palette-field input');
        links.length ? input.setAttribute('aria-activedescendant', 'c-opt-' + pick) : input.removeAttribute('aria-activedescendant');
    };
    const row = (title, note, url) => { const a = el('a', null, { href: url }); a.setAttribute('role', 'option'); a.append(el('span', title), el('small', note || '')); return a };
    const search = () => {
        const box = list(), words = plain($('.c-palette-field input').value.trim()).split(/\s+/).filter(Boolean), all = index();
        const score = (p) => words.reduce((sum, w) => { const t = plain(p.t); return sum + (t.startsWith(w) ? 4 : t.includes(w) ? 3 : plain(p.w).includes(w) ? 1 : -99) }, 0);
        const found = words.length ? all.map((p) => [score(p), p]).filter(([s]) => s > 0).sort((a, b) => b[0] - a[0]).slice(0, 7).map(([, p]) => p) : all.slice(0, 40);
        box.replaceChildren();
        if (!words.length && stars().length) box.append(el('p', box.dataset.stars), ...stars().map((s) => row(s.t, '', s.u)));
        if (found.length) box.append(el('p', box.dataset.pages), ...found.map((p) => row(p.t, p.g, p.u)));
        mark(0);
        clearTimeout(timer);
        const text = $('.c-palette-field input').value.trim(), ask = ++asked;
        if (text.length < 2) return;
        const wait = el('p', box.dataset.looking); box.append(wait);
        timer = setTimeout(async () => {
            let records = [];
            try { records = await window.Livewire.find($('.c-palette').closest('[wire\\:id]').getAttribute('wire:id')).$call('records', text) } catch { /* pages still work */ }
            if (ask !== asked) return;
            wait.remove();
            let group;
            for (const r of records || []) { if (r.group !== group) box.append(el('p', group = r.group)); box.append(row(r.title, r.details, r.url)) }
            if (!box.querySelector('a')) box.append(el('p', box.dataset.empty));
            mark(pick);
        }, 180);
    };
    const palette = () => { const d = $('[data-c-palette-dialog]'); if (!d || d.open) return; d.showModal(); const i = $('input', d); i.value = ''; search(); i.focus() };

    /* Settings: find a field by its words, open its tab and point at it. */
    const setting = (input) => {
        const root = $('[data-c-setup]'), note = $('[data-c-setting-count]'), word = plain(input.value.trim());
        root.querySelectorAll('.is-found').forEach((f) => f.classList.remove('is-found'));
        note.textContent = '';
        if (word.length < 2) return;
        const hits = [...root.querySelectorAll('.fi-fo-field')].filter((f) => plain(f.textContent).includes(word)).sort((a, b) => Number(plain($('.fi-fo-field-label-content', b)?.textContent || '').includes(word)) - Number(plain($('.fi-fo-field-label-content', a)?.textContent || '').includes(word)));
        note.textContent = hits.length ? note.dataset.some.replace(':count', hits.length) : note.dataset.none;
        if (!hits.length) return;
        const panel = hits[0].closest('.fi-sc-tabs-tab'), tabs = [...root.querySelectorAll('.fi-sc-tabs-tab')];
        root.querySelectorAll('.fi-tabs-item')[tabs.indexOf(panel)]?.click();
        setTimeout(() => { hits[0].classList.add('is-found'); hits[0].scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }) }, 60);
    };

    /* Today: which parts to show, kept in this browser. */
    const arrange = () => {
        const box = $('[data-c-arrange]');
        if (!box) return;
        const hidden = store.get('pwc-hidden', []);
        document.querySelectorAll('[data-c-block]').forEach((b) => { b.hidden = hidden.includes(b.dataset.cBlock) });
        if (box.querySelector('label')) return;
        document.querySelectorAll('[data-c-block]').forEach((b) => {
            const id = b.dataset.cBlock, label = el('label', null), check = el('input', null, { type: 'checkbox', checked: !hidden.includes(id) });
            check.addEventListener('change', () => { store.set('pwc-hidden', check.checked ? store.get('pwc-hidden', []).filter((h) => h !== id) : [...store.get('pwc-hidden', []), id]); arrange() });
            label.append(check, box.dataset[id] || id); box.append(label);
        });
    };

    document.addEventListener('click', (e) => {
        const t = e.target.closest('[data-c-theme],[data-c-density],[data-c-star],[data-c-palette],[data-c-sheet],[data-c-close],dialog.c-palette,dialog.c-sheet a,.c-palette-list a');
        if (!t) return;
        if (t.dataset.cTheme) { localStorage.setItem('pwc-theme', t.dataset.cTheme); localStorage.setItem('filament:theme:mode', t.dataset.cTheme); paint() }
        else if (t.dataset.cDensity) { document.documentElement.dataset.density = t.dataset.cDensity; localStorage.setItem('pwc-density', t.dataset.cDensity); paint() }
        else if ('cStar' in t.dataset) { const u = location.pathname, now = stars(); store.set('pwc-stars', now.some((s) => s.u === u) ? now.filter((s) => s.u !== u) : [...now, { u, t: t.dataset.title }].slice(-12)); drawStars() }
        else if ('cPalette' in t.dataset) palette();
        else if ('cSheet' in t.dataset) $('[data-c-sheet-dialog]').showModal();
        else if ('cClose' in t.dataset) t.closest('dialog').close();
        else if (t.matches('.c-palette-list a')) { if (e.metaKey || e.ctrlKey) return; e.preventDefault(); t.closest('dialog').close(); go(t.href) }
        else if (t.matches('dialog.c-palette') && e.target === t) t.close();
        else if (t.matches('dialog.c-sheet a')) t.closest('dialog').close();
    });
    document.addEventListener('keydown', (e) => {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k' && $('[data-c-palette-dialog]')) { e.preventDefault(); e.stopPropagation(); palette(); return }
        if (!e.target.matches?.('.c-palette-field input')) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); mark(pick + 1) } else if (e.key === 'ArrowUp') { e.preventDefault(); mark(pick - 1) }
        else if (e.key === 'Enter') { e.preventDefault(); list().querySelectorAll('a')[pick]?.click() }
    }, true);
    document.addEventListener('input', (e) => { if (e.target.matches('.c-palette-field input')) search(); if (e.target.matches('[data-c-setting]')) { clearTimeout(timer); timer = setTimeout(() => setting(e.target), 160) } });
    const start = () => { paint(); drawStars(); arrange(); const d = localStorage.getItem('pwc-density'); if (d) document.documentElement.dataset.density = d };
    document.addEventListener('livewire:navigated', start);
    document.addEventListener('livewire:initialized', () => window.Livewire.hook('morphed', () => queueMicrotask(arrange)));
    start();
})();
/* Charts: the day under the pointer. The figures themselves are also in the text around the chart. */
document.addEventListener('pointermove', (e) => {
    const hit = e.target.closest?.('.c-hits > span'), chart = e.target.closest?.('[data-c-chart]');
    document.querySelectorAll('[data-c-chart].is-read').forEach((c) => { if (c !== chart || !hit) { c.classList.remove('is-read'); c.querySelector('[data-c-read]').hidden = true } });
    if (!hit) return;
    const all = [...hit.parentElement.children], i = all.indexOf(hit), read = chart.querySelector('[data-c-read]'), b = document.createElement('b'), s = document.createElement('span'), t = document.createElement('span');
    b.textContent = hit.dataset.sum; s.textContent = hit.dataset.day; t.textContent = hit.dataset.run + ' ' + read.dataset.total;
    read.replaceChildren(s, b, t); read.hidden = false; chart.classList.add('is-read');
    chart.style.setProperty('--x', (i + .5) / all.length); chart.style.setProperty('--y', hit.dataset.y); read.classList.toggle('is-left', i > all.length * .7);
}, { passive: true });
