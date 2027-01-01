/* Paywarr Console: search, shortcuts, appearance and the settings search. No data leaves the browser here. */
(() => {
    if (window.paywarrConsole) return;
    window.paywarrConsole = true;
    // One document is one admin. After a choice made in another tab, a page change without a reload would dress the one in
    // the other's styles; this file meets that when it arrives in a page that was already open, or when the console is gone.
    if (document.readyState === 'complete') return location.reload();
    const $ = (q, el = document) => el.querySelector(q);
    const el = (tag, text, more = {}) => Object.assign(document.createElement(tag), text === null ? {} : { textContent: text }, more);
    const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    // Only this shop's own pages.
    const here = (url) => { try { return new URL(url, location.href).origin === location.origin } catch { return false } };
    const go = (url) => { if (here(url)) window.Livewire?.navigate ? window.Livewire.navigate(url) : location.assign(url) };

    /* Preferences live on the account; the page shows them at once and the answer comes later. */
    const root = document.documentElement;
    const keep = (key, value) => { const box = $('.c-palette')?.closest('[wire\\:id]'); return box ? window.Livewire.find(box.getAttribute('wire:id')).$call('prefer', key, value) : Promise.resolve() };
    const paint = () => {
        const theme = root.dataset.theme || 'system';
        root.classList.toggle('dark', theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches));
        for (const [name, now] of [['theme', theme], ['density', root.dataset.density], ['effects', root.dataset.effects]]) document.querySelectorAll(`[data-c-${name}]`).forEach((b) => b.setAttribute('aria-pressed', b.getAttribute(`data-c-${name}`) === now));
    };
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', paint);
    // A page change without a reload clears <html>, and Livewire runs the page's own head script only the first time it
    // meets it. So every new page is dressed here: what was chosen since the last reload, else what the page says.
    const chosen = {};
    const tint = (color) => { root.toggleAttribute('data-accent', !!color); color ? root.style.setProperty('--c-pick', color) : root.style.removeProperty('--c-pick') };
    const dress = () => {
        let kept = {};
        try { kept = JSON.parse($('[data-c-prefs]').textContent) } catch { /* what is there stays */ }
        for (const name of ['theme', 'density', 'effects']) { const now = chosen[name] ?? kept[name]; if (now) root.dataset[name] = now }
        try { if (root.dataset.theme) localStorage.setItem('filament:theme:mode', root.dataset.theme) } catch { /* private window */ }
        tint('accent' in chosen ? chosen.accent : kept.accent);
        paint();
    };

    /* Shortcuts */
    let kept = null;
    const stars = () => { try { kept ??= JSON.parse($('[data-c-prefs]').textContent).stars } catch { kept = [] } return kept.filter((s) => here(s.u)) };
    const drawStars = () => {
        const box = $('[data-c-stars]'), star = $('[data-c-star]');
        if (!box) return;
        box.replaceChildren(...stars().slice(0, 6).map((s) => el('a', s.t, { href: s.u })));
        box.querySelectorAll('a').forEach((a) => a.setAttribute('wire:navigate', ''));
        star?.setAttribute('aria-pressed', stars().some((s) => s.u === location.pathname));
    };

    /* Next, while the page asks the server. Leaving a field can be what asks: Filament 5.12 then ignores the very press that
       left it, so that press is kept until the answer is there. A second press while Next is on its way does nothing;
       Filament 5.7 went two steps. */
    let busy = null;
    document.addEventListener('click', (e) => {
        const next = e.target.closest?.('.fi-sc-wizard-footer > div[wire\\:loading\\.attr], .fi-sc-wizard-footer > div[wire\\:loading\\.class]');
        if (!next) return;
        const asking = () => next.matches('[aria-disabled], .fi-disabled'), early = asking();
        if (early) e.stopImmediatePropagation();
        if (early && next === busy) return;
        busy = next;
        new MutationObserver((_, seen) => {
            if (asking()) return;
            seen.disconnect();
            busy = null;
            if (early) setTimeout(() => next.click());
        }).observe(next, { attributes: true, attributeFilter: ['aria-disabled', 'class'] });
    }, true);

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

    /* All settings: the group that is shown, a search that opens the very field, and what is not saved yet. */
    const page = () => $('[data-c-settings]');
    const wired = () => window.Livewire?.find(page()?.closest('[wire\\:id]')?.getAttribute('wire:id'));
    const settings = () => { try { return JSON.parse(page().dataset.cSettings) } catch { return [] } };
    const field = (id) => [...page().querySelectorAll('[data-c-field]')].find((f) => f.dataset.cField === id);
    const address = (query) => history.replaceState(history.state, '', location.pathname + query);
    let onGroup = null;
    const showGroup = () => {
        if (!onGroup || !page()) return;
        page().querySelectorAll('[data-c-group]').forEach((part) => part.classList.toggle('is-on', part.dataset.cGroup === onGroup));
        page().querySelectorAll('[data-c-to-group]').forEach((a) => a.dataset.cToGroup === onGroup ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
    };
    const group = (id) => {
        onGroup = id; showGroup();
        $(`[data-c-to-group="${id}"]`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        wired()?.$set('group', id, false);
    };
    const closeSearch = () => { $('[data-c-setting]').value = ''; $('[data-c-set-found]').hidden = true; $('.c-set-body').hidden = false };
    const openSetting = (id) => {
        const one = settings().find((s) => s.id === id || s.id.split('.').pop() === id), at = one && field(one.id);
        if (!one) return;
        closeSearch(); group(one.group); address('?setting=' + encodeURIComponent(one.id));
        if (!at) return; // Edited elsewhere; the group says where.
        page().querySelectorAll('.is-found').forEach((f) => f.classList.remove('is-found'));
        at.classList.add('is-found');
        at.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        [...($('.fi-fo-field-content-col', at) || at).querySelectorAll('input:not([type=hidden]), select, textarea, button, [contenteditable=true], [tabindex="0"]')].find((c) => c.offsetParent && !c.closest('.fi-ac'))?.focus({ preventScroll: true });
    };
    const setting = (input) => {
        const words = plain(input.value.trim()).split(/\s+/).filter(Boolean), box = $('[data-c-set-found]'), d = page().dataset;
        if (!words.length) return closeSearch();
        const has = (text) => words.every((w) => plain(text).includes(w));
        const hits = settings().filter((s) => has(`${s.name} ${s.before} ${s.words}`)).sort((x, y) => has(y.name) - has(x.name));
        $('p', box).textContent = !hits.length ? d.none : hits.length === 1 ? d.foundOne : d.found.replace(':n', hits.length);
        $('ul', box).replaceChildren(...hits.map((s) => {
            const li = el('li'), a = el('a', null, { href: '?setting=' + encodeURIComponent(s.id) }), where = $(`[data-c-to-group="${s.group}"]`).textContent.trim();
            a.dataset.cToSetting = s.id;
            a.append(el('strong', s.name), el('small', where + (s.before !== s.name && !has(s.name) && has(s.before) ? ', ' + d.before.replace(':name', s.before) : '')));
            li.append(a);
            return li;
        }));
        box.hidden = false; $('.c-set-body').hidden = true;
    };
    /* A value as the server compares it: nothing, no and an empty list are the same. */
    const said = (v) => (v === null || v === undefined || v === false || v === '' || (typeof v === 'object' && !Object.keys(v).length) ? '' : v === true ? '1' : typeof v === 'object' ? JSON.stringify(v) : String(v));
    let base = {};
    const keepBase = (form) => { const now = wired()?.[form] || {}; base[form] = Object.fromEntries(Object.entries(now).map(([k, v]) => [k, said(v)])) };
    const unsaved = () => {
        if (!page() || !wired() || !base.data) return;
        const all = ['data', 'ours'].flatMap((form) => Object.entries(wired()[form] || {}).filter(([k, v]) => said(v) !== (base[form][k] ?? '')).map(([k]) => `${form}.${k}`));
        page().querySelectorAll('[data-c-field]').forEach((f) => f.classList.toggle('is-changed', all.includes(f.dataset.cField)));
        const bar = $('[data-c-set-save]'), d = page().dataset;
        bar.hidden = !all.length;
        const text = all.length === 1 ? d.one : d.many.replace(':count', all.length);
        if ($('span', bar).textContent !== text) $('span', bar).textContent = text;
    };
    let watch, begin;
    const startSettings = () => {
        clearInterval(watch); clearTimeout(begin); base = {}; onGroup = null;
        if (!page()) return;
        const asked = new URLSearchParams(location.search).get('setting');
        const nav = $('.c-set-nav'), now = $('[aria-current]', nav);
        if (now) nav.scrollLeft = now.offsetLeft - nav.offsetLeft - 16; // On a phone the groups are one row.
        // The fields finish themselves first (a list, a picture); what they set is not a change.
        begin = setTimeout(() => { if (!page()) return; keepBase('data'); keepBase('ours'); if (asked) openSetting(asked); watch = setInterval(unsaved, 400) }, 500);
    };
    document.addEventListener('click', (e) => {
        const to = e.target.closest?.('[data-c-to-group], [data-c-to-setting]');
        if (!to || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        if (to.dataset.cToSetting) return openSetting(to.dataset.cToSetting);
        group(to.dataset.cToGroup); address('?group=' + to.dataset.cToGroup);
    });
    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 's' && page()) { e.preventDefault(); $('.c-set-body').requestSubmit() } });
    window.addEventListener('c-settings-kept', (e) => setTimeout(() => { keepBase(e.detail.form); unsaved() }, 60));
    window.addEventListener('c-setting', (e) => setTimeout(() => openSetting(e.detail.id), 60));

    /* Dashboard Studio: dragging. The buttons beside each part do the same from the keyboard. */
    let held = null;
    document.addEventListener('dragstart', (e) => { held = e.target.closest?.('[data-c-grip]')?.closest('[data-part]'); if (held) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', held.dataset.part); held.classList.add('is-held') } });
    document.addEventListener('dragover', (e) => {
        const over = held && e.target.closest?.('[data-c-sort] > [data-part]');
        if (!held || !e.target.closest?.('[data-c-sort]')) return;
        e.preventDefault();
        if (!over || over === held) return;
        const box = over.getBoundingClientRect(), after = box.width > box.height * 3 ? e.clientY > box.top + box.height / 2 : e.clientX > box.left + box.width / 2;
        over[after ? 'after' : 'before'](held);
    });
    document.addEventListener('dragend', () => {
        if (!held) return;
        const box = held.closest('[data-c-sort]'); held.classList.remove('is-held'); held = null;
        if (box) window.Livewire.find(box.closest('[wire\\:id]').getAttribute('wire:id')).$call('order', [...box.children].map((p) => p.dataset.part).filter(Boolean));
    });

    document.addEventListener('click', (e) => {
        const t = e.target.closest('[data-c-theme],[data-c-density],[data-c-effects],[data-c-accent-clear],[data-c-language],[data-c-star],[data-c-palette],[data-c-sheet],[data-c-close],dialog.c-palette,dialog.c-sheet a,.c-palette-list a');
        if (!t) return;
        if (t.dataset.cTheme) { root.dataset.theme = chosen.theme = t.dataset.cTheme; dispatchEvent(new CustomEvent('theme-changed', { detail: t.dataset.cTheme })) /* Filament's own memory of it */; paint(); keep('theme', t.dataset.cTheme) }
        else if (t.dataset.cDensity) { root.dataset.density = chosen.density = t.dataset.cDensity; paint(); keep('density', t.dataset.cDensity) }
        else if (t.dataset.cEffects) { root.dataset.effects = chosen.effects = t.dataset.cEffects; paint(); keep('effects', t.dataset.cEffects) }
        else if (t.dataset.cLanguage) keep('language', t.dataset.cLanguage).then(() => location.reload());
        else if ('cAccentClear' in t.dataset) keep('accent', null).then(() => location.reload())
        else if ('cStar' in t.dataset) { const u = location.pathname, now = stars(); kept = now.some((s) => s.u === u) ? now.filter((s) => s.u !== u) : [...now, { u, t: t.dataset.title }].slice(-12); drawStars(); keep('stars', kept) }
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
        else if (e.key === 'Escape') { e.preventDefault(); e.target.closest('dialog').close() } // WebKit keeps it to the field.
        else if (e.key === 'Enter') { e.preventDefault(); list().querySelectorAll('a')[pick]?.click() }
    }, true);
    document.addEventListener('input', (e) => { if (e.target.matches('.c-palette-field input')) search(); if (e.target.matches('[data-c-accent]')) tint(e.target.value) /* while the color is being picked */; if (e.target.matches('[data-c-setting]')) { clearTimeout(timer); timer = setTimeout(() => setting(e.target), 160) } });
    document.addEventListener('change', (e) => { if (e.target.matches('[data-c-accent]')) { tint(chosen.accent = e.target.value); keep('accent', e.target.value) } });
    // A table cell without text is still a link in Filament; the rest of its row leads to the same page.
    const quietCells = () => document.querySelectorAll('.fi-ta-col').forEach((a) => { const empty = !a.textContent.trim() && !a.querySelector('img, [role="img"], svg, button, input, select'); a.toggleAttribute('inert', empty) });
    // A table wider than the screen scrolls with the arrow keys too.
    const wideTables = () => document.querySelectorAll('.fi-ta-content-ctn').forEach((t) => { if (t.scrollWidth > t.clientWidth) t.tabIndex = 0; else t.removeAttribute('tabindex') });
    // On a phone a long explanation shows its first lines and a button for the rest.
    const phone = matchMedia('(max-width: 639px)'), opened = new Set();
    const LONG = '.c-content :is(.fi-header-subheading, .fi-section-header-description, .fi-ta-header-description, .fi-sc-text), .c-content :is(.c-head, .c-hello) > p';
    const longTexts = () => document.querySelectorAll(LONG).forEach((p) => {
        const text = p.textContent, button = p.nextElementSibling?.matches('.c-rest') ? p.nextElementSibling : null;
        p.classList.add('is-long');
        const long = phone.matches && !p.closest('[role=alert], .fi-callout') && (opened.has(text) || p.scrollHeight > p.clientHeight + 4);
        p.classList.toggle('is-long', long && !opened.has(text));
        if (!long) return button?.remove();
        const label = document.querySelector('[data-console]').dataset[opened.has(text) ? 'cLess' : 'cMore'];
        if (button) { button.textContent = label; button.setAttribute('aria-expanded', opened.has(text)); return }
        const more = el('button', label, { type: 'button', className: 'c-rest' });
        more.setAttribute('aria-expanded', opened.has(text));
        p.after(more);
    });
    document.addEventListener('click', (e) => { const more = e.target.closest?.('.c-rest'), text = more?.previousElementSibling?.textContent; if (more) { opened.delete(text) || opened.add(text); longTexts() } });
    // A chosen value that is longer than its field is written out under it; the browser's own select can only cut it off.
    const pen = document.createElement('canvas').getContext('2d');
    const cutValues = (from = document) => from.querySelectorAll('.fi-input-wrp select').forEach((s) => {
        const css = getComputedStyle(s), text = s.selectedOptions[0]?.textContent.trim() || '';
        pen.font = css.font;
        const cut = s.clientWidth > 0 && !s.multiple && pen.measureText(text).width > s.clientWidth - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight);
        cut ? s.closest('.fi-input-wrp').dataset.cFull = text : delete s.closest('.fi-input-wrp').dataset.cFull;
    });
    document.addEventListener('change', (e) => { if (e.target.matches?.('.fi-input-wrp select')) cutValues(e.target.closest('.fi-input-wrp')) });
    // Tabs, filters and tables that go on past the edge fade out there.
    const strip = (t) => { t.classList.toggle('is-cut', t.scrollWidth > t.clientWidth + 4 && t.scrollLeft + t.clientWidth < t.scrollWidth - 4) };
    const strips = () => document.querySelectorAll('.c-body :is(.fi-tabs, .c-tabs, .c-chips, .fi-ta-content-ctn)').forEach(strip);
    document.addEventListener('scroll', (e) => { if (e.target.matches?.('.fi-tabs, .c-tabs, .c-chips, .fi-ta-content-ctn')) strip(e.target) }, { capture: true, passive: true });
    // Measured again when a size changes; that is also how something hidden, in a tab or a dialog, is met when it shows.
    let soon;
    const sizes = new ResizeObserver(() => { cancelAnimationFrame(soon); soon = requestAnimationFrame(fit) });
    const fit = () => { wideTables(); longTexts(); cutValues(); strips(); document.querySelectorAll(`#fi-main-content, ${LONG}, .fi-input-wrp select`).forEach((n) => sizes.observe(n)) };
    document.addEventListener('livewire:initialized', () => window.Livewire.hook('morphed', () => queueMicrotask(() => { quietCells(); fit(); showGroup() })));
    // The open tab and area are in view, also the last of many on a small screen.
    const openTab = () => {
        for (const row of document.querySelectorAll('.c-tabs, .c-rail')) {
            const here = $('[aria-current]', row)?.getBoundingClientRect(), all = row.getBoundingClientRect();
            if (here) row.scrollBy({ left: here.left + here.width / 2 - all.left - all.width / 2, top: here.top + here.height / 2 - all.top - all.height / 2, behavior: 'instant' });
        }
    };
    const start = () => { openTab(); quietCells(); fit(); kept = null; dress(); drawStars(); startSettings() };
    // A page change without a reload: a screen reader hears the new page, and Tab goes on from there.
    let first = true;
    document.addEventListener('livewire:navigating', (e) => e.detail?.onSwap?.(dress)); // Before the new page is drawn.
    document.addEventListener('livewire:navigated', () => {
        if (!document.body.classList.contains('c-body')) return location.reload();
        start();
        if (!first && document.activeElement === document.body) $('#fi-main-content')?.focus({ preventScroll: true });
        first = false;
    });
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
/* What is typed and not saved: leaving asks first. data-c-guard has the question; the page says "c-kept" when it is saved. */
(() => {
    let changed = false, went = 0;
    const box = (e) => e.target.closest?.('[data-c-guard]');
    const note = (e) => { if (e.isTrusted && box(e) && !e.target.closest('.fi-modal, input[type="search"], .c-mode')) changed = true };
    for (const name of ['input', 'change']) document.addEventListener(name, note, true);
    document.addEventListener('click', (e) => {
        went = e.target.closest?.('a[href]') ? Date.now() : 0;
        if (!went && e.target.closest?.('.fi-select-input-option, .fi-fo-repeater button, .fi-fo-toggle, [data-c-choice]')) note(e);
    }, true);
    const ask = () => $guard()?.dataset.cGuard || '';
    const $guard = () => document.querySelector('[data-c-guard]');
    window.addEventListener('c-kept', () => { changed = false });
    window.addEventListener('beforeunload', (e) => { if (changed && $guard()) e.preventDefault() });
    // Only what a person does: the page's own way on after saving never asks.
    document.addEventListener('livewire:navigate', (e) => {
        if (changed && $guard() && (e.detail?.history || Date.now() - went < 1500) && !window.confirm(ask())) return e.preventDefault();
        changed = false;
    });
})();
