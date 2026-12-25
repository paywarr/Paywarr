/*
 * Nova's light and movement. Nothing here decides anything: every page works the same without it, and a payment's
 * strands, beam and northern light only draw the status and the count that the gateway's own page already shows.
 * It is loaded once and lives through wire:navigate; what belongs to a page is set up again on "livewire:navigated".
 */
const $ = (query, from = document) => from?.querySelector(query);
const $$ = (query, from = document) => [...from.querySelectorAll(query)];
const shell = () => $('.nv-shell');
const less = matchMedia('(prefers-reduced-motion: reduce)');
const level = () => (less.matches ? 'off' : shell()?.dataset.nvEffects ?? 'off');
const allowed = (part) => level() !== 'off' && shell().dataset[part] !== 'off';
const ease = 'cubic-bezier(.2,.8,.2,1)';
const make = (tag, name, text = '') => Object.assign(document.createElement(tag), { className: name, textContent: text });
const words = (element) => element?.textContent.trim().replace(/\s+/g, ' ') ?? '';

/*
 * Strands of light, from left to right. n: how many, lit 0..1: how many of them burn, p 0..1: how far they reach,
 * join 0..1: gathers them to one beam, veil 0..1: northern light rises from them, line: the strands themselves are drawn.
 */
const all = new Map();
let colors = [], curtain = null, frame = 0, last = 0, clock = 3;
function readColors() {
    const style = getComputedStyle(document.body), own = (name) => (style.getPropertyValue(name).match(/[\d.]+/g) ?? [195, 80, 80]).slice(0, 3);
    colors = ['primary', 'base', 'secondary', 'tertiary'].map((name) => { const [h, s, l] = own(`--color-${name}`); return `${h} ${s}% ${l}%`; });
    // One unit high, and stretched where it is drawn. Not a picture: WebKit crashes on that many drawImage calls.
    curtain = document.createElement('canvas').getContext('2d').createLinearGradient(0, 0, 0, 1);
    [[0, 3, 0], [0.45, 0, 0.3], [0.8, 2, 0.6], [1, 1, 0.9]].forEach(([at, color, alpha]) => curtain.addColorStop(at, `hsl(${colors[color]} / ${alpha})`));
}
const moving = () => level() === 'full' && allowed('nvDrift') && !document.hidden;
const seen = new IntersectionObserver((entries) => { entries.forEach((entry) => { const it = all.get(entry.target); if (it) it.seen = entry.isIntersecting; }); wake(); });
const sized = new ResizeObserver((entries) => entries.forEach((entry) => { fit(entry.target); draw(entry.target); }));
function fit(canvas) {
    const sharp = Math.min(2, devicePixelRatio || 1);
    canvas.width = Math.max(1, canvas.clientWidth * sharp);
    canvas.height = Math.max(1, canvas.clientHeight * sharp);
}
function draw(canvas) {
    const o = all.get(canvas), pen = canvas.getContext('2d'), sharp = Math.min(2, devicePixelRatio || 1), w = canvas.width / sharp, h = canvas.height / sharp;
    if (!o || w < 2 || h < 2) return;
    pen.setTransform(sharp, 0, 0, sharp, 0, 0);
    pen.clearRect(0, 0, w, h);
    pen.globalCompositeOperation = 'lighter';
    const t = clock + o.seed * 7, middle = h * o.at, room = Math.min(middle, h - middle) * 0.86, step = Math.max(4, w / 160), loose = 1 - o.join;
    for (let i = 0; i < o.n; i++) {
        const spread = o.n > 1 ? i / (o.n - 1) - 0.5 : 0, on = Math.max(0, Math.min(1, o.lit * o.n - i)), color = colors[(i + o.seed) % 4];
        const y = (x) => {
            const u = x / w, pinch = o.open ? 0.3 + 0.7 * Math.sin(Math.PI * (0.08 + u * 0.86)) : 0.1 + 0.9 * Math.max(0, Math.sin(Math.PI * u)) ** 0.8;
            return middle + loose * room * pinch * (spread * 0.9 + 0.34 * Math.sin(u * (3.2 + (o.seed % 3) * 0.7) + t * 0.42 + i * 0.62 + o.seed) + 0.16 * Math.sin(u * 8.5 - t * 0.6 + i * 1.1)) * (0.42 + 0.58 * on);
        };
        const end = w * (on > 0 ? Math.min(1, o.p) : 1);
        if (o.veil > 0 && i % 2 === 0) {
            pen.fillStyle = curtain;
            for (let x = 0; x < end; x += 3) {
                const u = x / w, s = (0.5 + 0.5 * Math.sin(x * 0.045 + t * 0.9 + i * 2) * Math.sin(x * 0.017 - t * 0.5 + i)) * Math.sin(Math.PI * u), tall = h * 0.62 * (0.4 + 0.6 * s) * o.veil;
                pen.globalAlpha = Math.max(0, 0.17 * s * o.veil);
                pen.setTransform(sharp, 0, 0, sharp * tall, sharp * x, sharp * (y(x) - tall));
                pen.fillRect(0, 0, 3, 1);
            }
            pen.setTransform(sharp, 0, 0, sharp, 0, 0);
            pen.globalAlpha = 1;
        }
        if (!o.line) continue;
        pen.beginPath();
        pen.moveTo(0, y(0));
        for (let x = step; x < end; x += step) pen.lineTo(x, y(x));
        pen.lineTo(end, y(end));
        if (on) {
            pen.strokeStyle = `hsl(${color} / ${0.05 + 0.13 * on})`;
            pen.lineWidth = 5 + o.join * 9;
            pen.stroke();
        }
        pen.strokeStyle = `hsl(${color} / ${0.3 + 0.58 * on})`;
        pen.lineWidth = 1.15 + o.join * 0.8;
        pen.stroke();
    }
}
function run(now) {
    frame = 0;
    if (!moving()) return;
    clock += Math.min(0.05, Math.max(0, (now - last) / 1000));
    last = now;
    let any = false;
    for (const [canvas, o] of all) {
        // Only what can be seen: a subscription that is not chosen shows no strands.
        if (!o.seen || (o.choice && !o.choice.checked)) continue;
        any = true;
        draw(canvas);
    }
    if (any) frame = requestAnimationFrame(run);
}
function wake() {
    if (frame || !moving()) return;
    last = performance.now();
    frame = requestAnimationFrame(run);
}
function strands(place, options) {
    const canvas = document.createElement('canvas');
    place.setAttribute('aria-hidden', 'true');
    all.set(canvas, { n: 7, seed: 1, lit: 1, p: 1, join: 0, veil: 0, at: 0.5, open: false, line: true, seen: false, choice: null, ...options });
    place.append(canvas);
    fit(canvas);
    draw(canvas);
    seen.observe(canvas);
    sized.observe(canvas);
    return canvas;
}
/* Takes a drawing to new values; without movement it is there at once */
function bring(canvas, goal, time = 700) {
    const o = all.get(canvas);
    if (!o) return;
    if (level() !== 'full') { Object.assign(o, goal); draw(canvas); return; }
    const from = { ...o }, start = performance.now(), turn = (o.turn = {});
    requestAnimationFrame(function step(now) {
        if (o.turn !== turn || !canvas.isConnected) return;
        const k = Math.min(1, Math.max(0, (now - start) / time)), by = 1 - (1 - k) ** 3;
        for (const name in goal) o[name] = from[name] + (goal[name] - from[name]) * by;
        draw(canvas);
        if (k < 1) requestAnimationFrame(step);
    });
    wake();
}
/* On a phone the lanes of the servers are wider than the screen: today comes into sight first */
function reel() {
    $$('[data-nv-reel]').forEach((box) => { box.scrollLeft = (box.scrollWidth - box.clientWidth) * 0.62; });
}
function light() {
    readColors();
    $$('[data-nv-strands]').forEach((place) => {
        place.replaceChildren(); // the page kept for "back" holds an empty copy
        const open = 'nvOpen' in place.dataset;
        strands(place, { n: open ? 14 : 7, seed: (Number(place.dataset.nvStrands) || 0) + 1, open, choice: $('input', place.closest('.nv-plan')) });
    });
    $$('[data-nv-aurora]').forEach((place) => {
        place.replaceChildren();
        if (shell().dataset.nvWarmth !== 'none') strands(place, { n: 9, seed: 2, at: 0.66, veil: { soft: 0.6, strong: 1.25 }[shell().dataset.nvWarmth] ?? 1, open: true, line: false });
    });
    wake();
}
document.addEventListener('visibilitychange', wake);
document.addEventListener('change', (event) => {
    const canvas = event.target.matches?.('.nv-plan input') && $('[data-nv-strands] canvas', event.target.closest('.nv-plan'));
    if (!canvas || level() !== 'full') return;
    all.get(canvas).p = 0;
    bring(canvas, { p: 1 }, 1300);
});

/* The time line: the day can be moved, and the page says what holds on that day. It only reads the dates the page came with. */
function readDay(guide) {
    const field = $('.nv-day', guide), title = $('[data-nv-title]'), say = $('[data-nv-say]'), data = guide.dataset;
    const day = Number(field.value), names = JSON.parse(data.days), put = (element, text) => {
        if (!element) return;
        element.dataset.nvWas ??= element.textContent;
        element.textContent = text ?? element.dataset.nvWas;
    };
    const today = day === 0, due = [];
    for (const lane of $$('[data-nv-lane]', guide)) {
        const left = Number(lane.dataset.to) - day, early = lane.dataset.from !== undefined && day < Number(lane.dataset.from);
        if (left < 0) due.push(words($('.nv-who b', lane)));
        lane.classList.toggle('is-over', left < 0);
        put($('[data-nv-left]', lane), today ? null : early ? data.before : left < 0 ? data.due.replace(':date', lane.dataset.until) : left === 0 ? data.last : left === 1 ? data.leftOne : data.left.replace(':count', left));
    }
    guide.style.setProperty('--nv-at', `${((day - field.min) / (field.max - field.min)) * 100}%`);
    field.setAttribute('aria-valuetext', names[day - Number(data.first)]);
    $('.nv-today', guide).hidden = today;
    put(title, today ? null : names[day - Number(data.first)]);
    put(say, today ? null : due.length ? data.dueOne.replace(':names', due.join(', ')) : day < 0 ? data.then : data.on);
}
document.addEventListener('input', (event) => event.target.matches?.('.nv-day') && readDay(event.target.form));
document.addEventListener('reset', (event) => event.target.matches?.('[data-nv-guide]') && setTimeout(() => { readDay(event.target); $('.nv-day', event.target).focus({ preventScroll: true }); }));

/* Light in a panel follows the pointer from side to side */
const surfaces = '.nv-pane, .nv-plan, .nv-dial, .nv-bubble, .nv-sub, .nv-door, .nv-order, .nv-item, .nv-reach, .nv-talks a';
let under = null, waiting = 0;
document.addEventListener('pointermove', (event) => {
    if (waiting || event.pointerType !== 'mouse') return;
    waiting = requestAnimationFrame(() => {
        waiting = 0;
        const panel = level() === 'full' && allowed('nvCards') ? event.target.closest?.(surfaces) : null;
        if (panel !== under) under?.style.removeProperty('--nv-gx');
        under = panel;
        if (!panel) return;
        const box = panel.getBoundingClientRect();
        panel.style.setProperty('--nv-gx', `${((event.clientX - box.left) / box.width) * 100}%`);
    });
}, { passive: true });

/* On a phone the deck gives the next step's row back to the page while the visitor reads down */
let before = 0;
addEventListener('scroll', () => {
    const deck = $('.nv-deck'), by = scrollY - before;
    if (!deck || Math.abs(by) < 8) return;
    before = scrollY;
    deck.classList.toggle('is-low', by > 0 && scrollY > 90 && !$('.nv-next', deck)?.contains(document.activeElement));
}, { passive: true });

/* From page to page: a line of light crosses, forwards or back, and the northern light moves to the new place */
let left = null, back = false;
const at = () => { const places = $$('.nv-places a'), index = places.findIndex((link) => link.hasAttribute('aria-current')); return index < 0 ? null : 0.2 + (index / Math.max(1, places.length - 1)) * 0.65; };
addEventListener('popstate', () => { back = true; }, true);
document.addEventListener('livewire:navigating', () => {
    unwatch();
    left = { sun: shell()?.style.getPropertyValue('--nv-sun') };
});
function arrive() {
    const main = $('.nv-main'), was = left, way = back, sun = at() ?? 0.62;
    [left, back] = [null, false];
    if (was?.sun && level() !== 'off') {
        shell().style.setProperty('--nv-sun', was.sun);
        shell().getBoundingClientRect(); // the old place first, so that it moves from there
    }
    shell().style.setProperty('--nv-sun', sun);
    if (!main || !was || !allowed('nvPages')) return;
    if (level() === 'calm') { main.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200, easing: 'ease' }); return; }
    const time = { duration: 620, easing: 'cubic-bezier(.45,.05,.2,1)' }, line = make('i', 'nv-line');
    line.setAttribute('aria-hidden', 'true');
    shell().append(line);
    const path = [{ transform: 'translateX(0)', opacity: 1 }, { opacity: 1, offset: 0.8 }, { transform: 'translateX(100vw)', opacity: 0 }];
    line.animate(path, { ...time, direction: way ? 'reverse' : 'normal' }).finished.catch(() => {}).then(() => line.remove());
    main.animate([{ clipPath: way ? 'inset(0 0 0 100%)' : 'inset(0 100% 0 0)' }, { clipPath: 'inset(0)' }], time);
}

/* A payment. The gateway's page asks the server and writes the answer in data-phase and <progress>; this only reads them. */
const watch = new MutationObserver(() => pay());
let shown = '';
function unwatch() { watch.disconnect(); shown = ''; }
function read(root) {
    const bar = $('progress', root), known = Boolean(bar?.hasAttribute('value')) && bar.max > 0, phase = root.dataset.phase;
    return { phase: phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : '', known, need: known ? bar.max : 0, count: known ? Math.min(bar.value, bar.max) : 0 };
}
function pay(first = false) {
    const root = $('.pw-crypto-checkout'), body = $('.pw-monero__body', root);
    if (!body) return;
    const now = read(root), key = `${root.dataset.phase} ${now.count}/${now.need}`;
    if (key === shown) return;
    shown = key;
    deck(root, now);
    const show = now.phase === 'paid' || (now.phase !== '' && now.known);
    root.classList.toggle('nv-drawn', show);
    let beam = $('.nv-beam', body);
    if (!show) { beam?.remove(); return; }
    const need = now.need || Number(beam?.dataset.need) || 0; // a payment without a count (Lightning) gets no numbers
    if (!beam || Number(beam.dataset.need) !== need) {
        beam?.remove();
        beam = build(root, need);
        body.prepend(beam);
        $('.nv-tally', beam).after(strands(beam, { n: Math.min(24, Math.max(5, need || 9)), seed: 3, lit: 0 }));
    }
    const canvas = $('canvas', beam);
    if (now.phase === 'paid') { settle(root, beam, canvas, !first && allowed('nvDrift')); return; }
    if (first) { all.get(canvas).lit = now.count / need; draw(canvas); } else bring(canvas, { lit: now.count / need }, 1100);
    const figure = $('.nv-tally b', beam);
    if (figure.textContent !== String(now.count)) {
        figure.textContent = now.count;
        if (!first && level() !== 'off') figure.animate([{ transform: 'translateX(-30px)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 340, easing: ease });
    }
    $$('.nv-count i', beam).forEach((part, index) => { part.className = index < now.count ? 'is-in' : index === now.count ? 'is-now' : ''; });
}
/* Every word in the drawing is one the page already shows, and those are the ones read aloud */
function build(root, need) {
    const beam = make('div', 'nv-beam'), tally = make('div', 'nv-tally'), goal = make('div', 'nv-goal'), count = make('div', 'nv-count');
    beam.dataset.need = need;
    if (need) tally.append(make('b', '', '0'), make('span', '', `/ ${need}`));
    if (need <= 24) count.append(...Array.from({ length: need }, () => make('i', '')));
    goal.append(make('strong', '', words($('.pw-monero__total', root))), make('small', '', document.title.split(' - ')[0].trim()));
    beam.append(tally, make('i', 'nv-ray'), count, goal);
    return beam;
}
/* Recorded. While the visitor looks: the strands gather to one beam, it reaches the shop, and northern light rises. */
function settle(root, beam, canvas, live) {
    const done = () => {
        if (!root.isConnected || root.dataset.phase !== 'credited') return;
        $('.nv-tally', beam)?.replaceWith(make('i', 'nv-tick'));
        $('.nv-count', beam)?.remove();
        beam.classList.add('is-lit');
        $('.nv-goal small', beam).textContent = words($('[data-label], [data-stage-label]', root));
        bring(canvas, { join: 0, veil: 1, at: 0.72 }, 1600);
    };
    if (!live || level() !== 'full') { Object.assign(all.get(canvas), { lit: 1, join: 0, veil: 1, at: 0.72 }); done(); return; }
    $$('.nv-count i', beam).forEach((part) => { part.className = 'is-in'; });
    bring(canvas, { lit: 1, join: 1 }, 1000);
    setTimeout(() => { beam.classList.add('is-burst'); setTimeout(done, 380); }, 1000);
}
/* The deck says the same as the page about the invoice that is being paid */
function deck(root, now) {
    const next = $('.nv-next[data-nv-next]'), small = $('small', next);
    if (!small || !next.dataset.nvNext || !$$('a', root).some((link) => link.href === next.dataset.nvNext) || root.dataset.phase === 'awaiting') return;
    small.textContent = words($('[data-label], [data-stage-label]', root));
    next.classList.toggle('is-due', now.phase === '');
    next.style.setProperty('--nv-v', now.phase === 'paid' ? 1 : now.known && now.need ? now.count / now.need : 0);
}

/* The visitor's "Stop movement" and Theme Studio's preview change the shell itself */
const look = new MutationObserver(() => { all.forEach((o, canvas) => draw(canvas)); wake(); });
less.addEventListener('change', wake);
function start() {
    if (!shell()) return;
    unwatch();
    look.disconnect();
    all.forEach((o, canvas) => { seen.unobserve(canvas); sized.unobserve(canvas); });
    all.clear();
    before = scrollY;
    light();
    reel();
    look.observe(shell(), { attributes: true, attributeFilter: ['data-nv-effects', 'data-nv-drift'] });
    $$('[data-nv-guide]').forEach(readDay);
    $$('.nv-beam').forEach((old) => old.remove());
    const page = $('.pw-crypto-checkout'), bar = $('progress', page);
    if (page) {
        watch.observe(page, { attributes: true, attributeFilter: ['data-phase'] });
        if (bar) watch.observe(bar, { attributes: true, attributeFilter: ['value', 'max'] });
        pay(true);
    }
    arrive();
}
document.addEventListener('livewire:navigated', start);
start(); // a module runs when the page is read, also when Livewire has already said so
