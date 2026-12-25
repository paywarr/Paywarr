/*
 * Jade's movement: heavy things that slide on rails and lock. Nothing here decides anything: every page works the same
 * without it, and the lock on a payment only draws the status and the count that the gateway's own page already shows.
 * It is loaded once and lives through wire:navigate; what belongs to a page is set up again on "livewire:navigated".
 */
const $ = (query, from = document) => from?.querySelector(query);
const $$ = (query, from = document) => [...from.querySelectorAll(query)];
const shell = () => $('.jd-shell');
const less = matchMedia('(prefers-reduced-motion: reduce)');
const level = () => (less.matches ? 'off' : shell()?.dataset.jdEffects ?? 'off');
const allowed = (part) => level() !== 'off' && shell().dataset[part] !== 'off';
const make = (tag, name, text = '') => Object.assign(document.createElement(tag), { className: name, textContent: text });
const words = (element) => element?.textContent.trim().replace(/\s+/g, ' ') ?? '';
const sharp = () => Math.min(2, devicePixelRatio || 1);
const wait = (time) => new Promise((go) => { setTimeout(go, time); });
const glide = 'cubic-bezier(.2,.8,.2,1)';

/* The marker in the guide slides to the place under the pointer, and from the last page's place to this one's */
let rest = null;
function lens(way) {
    const ways = $('.jd-ways'), mark = $('.jd-lens', ways), here = way ?? $('[aria-current]', ways);
    if (!mark || !ways.clientWidth) return;
    ways.classList.toggle('has-lens', Boolean(here?.classList.contains('jd-way')));
    if (!here?.classList.contains('jd-way')) return;
    const put = (at) => { mark.style.setProperty('--jd-lx', `${at[0]}px`); mark.style.setProperty('--jd-lw', `${at[1]}px`); };
    if (!way && rest) { put(rest); mark.getBoundingClientRect(); }
    put([here.offsetLeft, here.offsetWidth]);
    if (!way) rest = [here.offsetLeft, here.offsetWidth];
}
document.addEventListener('pointerover', (event) => { const way = event.target.closest?.('.jd-way'); if (way && event.pointerType === 'mouse') lens(way); });
document.addEventListener('pointerout', (event) => { if (event.target.closest?.('.jd-ways') && !event.relatedTarget?.closest?.('.jd-ways')) lens(); });
addEventListener('resize', () => { rest = null; lens(); });

/* The instrument: a day can be read by sliding over it. It only shows the words the page came with. */
function read(field, at = Number(field.value)) {
    const box = field.closest('.jd-instr'), tip = $('.jd-tip', box), bars = $$('.jd-levels > i', box), says = JSON.parse(box.dataset.jdDays);
    field.setAttribute('aria-valuetext', says[at]);
    tip.textContent = says[at];
    tip.classList.add('is-on');
    bars.forEach((bar, index) => bar.classList.toggle('is-near', index === at));
    const room = field.clientWidth, middle = ((at + 0.5) / bars.length) * room;
    tip.style.transform = `translateX(${Math.max(0, Math.min(room - tip.offsetWidth, middle - tip.offsetWidth / 2))}px)`;
    box.style.setProperty('--jd-at', ((at + 0.5) / bars.length) * 100);
}
function release(field) {
    read(field);
    if (field.matches(':focus-visible')) return;
    $$('.is-near', field.parentElement).forEach((bar) => bar.classList.remove('is-near'));
    $('.jd-tip', field.closest('.jd-instr')).classList.remove('is-on');
}
const instrument = '.jd-levels > input';
document.addEventListener('input', (event) => event.target.matches?.(instrument) && read(event.target));
document.addEventListener('focusout', (event) => event.target.matches?.(instrument) && release(event.target));
document.addEventListener('pointerout', (event) => event.target.matches?.(instrument) && release(event.target));

/* Edges catch the light under the pointer */
let under = null, waiting = 0;
document.addEventListener('pointermove', (event) => {
    if (event.pointerType !== 'mouse') return;
    if (event.target.matches?.(instrument)) {
        const field = event.target, box = field.getBoundingClientRect();
        read(field, Math.min(Number(field.max), Math.max(0, Math.floor(((event.clientX - box.left) / box.width) * (Number(field.max) + 1)))));
    }
    if (waiting) return;
    waiting = requestAnimationFrame(() => {
        waiting = 0;
        const plate = level() === 'full' && allowed('jdRim') ? event.target.closest?.('.jd-rim') : null;
        if (plate !== under) under?.classList.remove('is-lit');
        under = plate;
        if (!plate) return;
        const box = plate.getBoundingClientRect();
        plate.classList.add('is-lit');
        plate.style.setProperty('--jd-mx', `${event.clientX - box.left}px`);
        plate.style.setProperty('--jd-my', `${event.clientY - box.top}px`);
    });
}, { passive: true });

/* From page to page: the large plate of the new page grows out of the one before it */
const large = '.jd-desk, .jd-ident, .jd-term, .jd-gate, .jd-blades, .jd-rack, .jd-sheet, .pw-monero__card, .jd-main .jd-plate';
let left = null;
document.addEventListener('livewire:navigating', () => {
    unwatch();
    const box = $(large)?.getBoundingClientRect();
    left = { box: box && box.bottom > 0 && box.top < innerHeight ? box : null };
});
function arrive() {
    const main = $('.jd-main'), was = left;
    left = null;
    if (!main || !was || !allowed('jdPages')) return;
    if (level() === 'calm') { main.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 160 }); return; }
    const plate = $(large, main), to = plate?.getBoundingClientRect();
    main.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 260, easing: 'ease-out' });
    if (!was.box || !to?.width || to.top > innerHeight) { main.animate([{ transform: 'translateY(14px)' }, { transform: 'none' }], { duration: 360, easing: glide }); return; }
    // Moved and cut, not stretched: words and round corners keep their shape on the way.
    const by = [was.box.left - to.left, was.box.top - to.top], cut = [Math.max(0, to.height - was.box.height), Math.max(0, to.width - was.box.width)];
    plate.animate([{ transform: `translate(${by[0]}px, ${by[1]}px)`, clipPath: `inset(0 ${cut[1]}px ${cut[0]}px 0 round 18px)` }, { transform: 'none', clipPath: 'inset(-60px)' }], { duration: 500, easing: glide });
}

/*
 * A payment. The gateway's page asks the server and writes the answer in data-phase and <progress>; this only reads them.
 * The lock has one bolt for each confirmation the gateway asks for. It is one canvas that is painted when the count changes, never in a loop:
 * a masked, blurred layer for each bolt is what made WebKit run out of memory.
 */
const watch = new MutationObserver(() => pay());
let shown = '', lock = null;
function unwatch() { watch.disconnect(); shown = ''; lock = null; }
function look(root) {
    const bar = $('progress', root), known = Boolean(bar?.hasAttribute('value')) && bar.max > 0, phase = root.dataset.phase;
    return { phase: phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : '', known, need: known ? bar.max : 0, count: known ? Math.min(bar.value, bar.max) : 0 };
}
function pay(first = false) {
    const root = $('.pw-crypto-checkout'), body = $('.pw-monero__body', root);
    if (!body) return;
    const now = look(root), key = `${root.dataset.phase} ${now.count}/${now.need}`;
    if (key === shown) return;
    shown = key;
    root.classList.toggle('jd-drawn', now.phase !== '');
    if (now.phase === '') { lock?.vault.remove(); lock = null; return; }
    // A payment that is recorded without a count (Lightning) closes one bolt and gets no numbers.
    const paid = now.phase === 'paid', need = now.need || (paid && lock?.need) || 0, parts = need || 1, closed = paid ? parts : now.count;
    if (!lock || lock.need !== need || lock.blind !== (!now.known && !paid)) {
        const live = !first;
        lock?.vault.remove();
        lock = build(need, !now.known && !paid);
        body.prepend(lock.vault);
        fit(live && paid ? 0 : closed);
        if (live && paid) turn(closed, root, true);
        else if (paid) paint(closed);
        return;
    }
    turn(closed, root, paid && !first);
}
/* Every word on the lock is one the page already shows, and those are the ones read aloud */
function build(need, blind) {
    const vault = make('div', 'jd-vault'), dial = make('div', `jd-dial jd-lock${blind ? ' is-blind' : ''}`), canvas = document.createElement('canvas'), hub = make('div', 'jd-hub'), figure = make('b', '', '0'), sign = make('span', 'jd-mark');
    vault.setAttribute('aria-hidden', 'true');
    sign.dataset.tone = blind ? 'info' : 'success';
    sign.append(make('i', ''), make('i', ''), make('i', ''));
    hub.append(make('i', 'jd-hand'), ...(need ? [figure, make('small', '', `/ ${need}`)] : [sign]));
    dial.append(canvas, hub);
    vault.append(dial);
    sized.disconnect();
    sized.observe(canvas);
    return { vault, dial, canvas, figure, need, blind, parts: need || 1, closed: 0, moves: [], frame: 0 };
}
const sized = new ResizeObserver(() => lock && fit(lock.closed));
function fit(closed) {
    const { canvas } = lock, size = Math.max(1, Math.round(canvas.clientWidth * sharp()));
    if (canvas.width !== size) canvas.width = canvas.height = size;
    say(closed);
    paint(closed);
}
function say(closed) {
    lock.closed = closed;
    lock.figure.textContent = closed;
    lock.dial.style.setProperty('--jd-turn', `${((Math.min(closed, lock.parts - (closed === lock.parts ? 0 : 1)) + 0.5) * 360) / lock.parts}deg`);
}
const metal = [[0, '#f0f0f3'], [0.09, '#8f909b'], [0.17, '#c9cad1'], [0.29, '#74757f'], [0.41, '#b4b5bf'], [0.5, '#ededf0'], [0.59, '#8b8c97'], [0.68, '#c4c5cd'], [0.8, '#70717b'], [0.91, '#aaabb5'], [1, '#f0f0f3']];
/* closed: how many bolts are in. moves: the ones on their way, each with { at, turn, scale, alpha, glow } */
function paint(closed, moves = []) {
    const { canvas, parts, blind } = lock, pen = canvas.getContext('2d'), half = canvas.width / 2, color = getComputedStyle(shell()).getPropertyValue('--jd-accent') || '#34d399';
    const gap = ((parts === 1 ? 8 : parts > 8 ? Math.min(4, 90 / parts) : 5) * Math.PI) / 180, wide = (2 * Math.PI) / parts;
    const sector = (index, from, to) => { const a = index * wide + gap / 2 - Math.PI / 2, b = a + wide - gap; pen.beginPath(); pen.arc(0, 0, to * half, a, b); pen.arc(0, 0, from * half, b, a, true); pen.closePath(); };
    const round = (stops) => { const fill = pen.createRadialGradient(0, 0, 0, 0, 0, half); stops.forEach(([at, tone]) => fill.addColorStop(at, tone)); return fill; };
    const shine = pen.createConicGradient ? pen.createConicGradient((-70 * Math.PI) / 180, 0, 0) : null;
    if (shine) metal.forEach(([at, tone]) => shine.addColorStop(at, tone));
    const light = () => { pen.fillStyle = color; pen.fill(); };
    pen.setTransform(1, 0, 0, 1, 0, 0);
    pen.clearRect(0, 0, canvas.width, canvas.height);
    pen.translate(half, half);
    for (let i = 0; i < parts; i++) {
        sector(i, 0.734, 0.944);
        pen.fillStyle = i === closed && !blind ? round([[0.74, '#121316'], [0.82, '#2f3039'], [0.94, '#25262b']]) : round([[0.74, '#0b0c0e'], [0.82, '#1d1e23'], [0.94, '#17181c']]);
        pen.fill();
    }
    const bolt = (i, { turn = 0, scale = 1, alpha = 1, glow = 0 } = {}) => {
        pen.save();
        pen.rotate(turn);
        pen.scale(scale, scale);
        pen.globalAlpha = alpha;
        sector(i, 0.734, 0.944);
        pen.fillStyle = shine ?? '#c9cad1';
        pen.fill();
        pen.fillStyle = round([[0.755, 'rgb(0 0 0 / .5)'], [0.778, 'rgb(0 0 0 / 0)'], [0.915, 'rgb(255 255 255 / 0)'], [0.928, 'rgb(255 255 255 / .75)'], [0.944, 'rgb(0 0 0 / .4)']]);
        pen.fill();
        sector(i, 0.738, 0.751);
        light();
        if (glow > 0) for (const [spread, much] of [[0.05, 0.1], [0.03, 0.16], [0.012, 0.26]]) { pen.globalAlpha = glow * much; sector(i, 0.734 - spread, 0.944 + spread); light(); }
        pen.restore();
    };
    for (let i = 0; i < closed; i++) if (!moves.some((move) => move.at === i)) bolt(i);
    moves.forEach((move) => bolt(move.at, move));
}
/* Runs draw(0..1) for a time; resolves when it is done, or at once when the lock is gone */
function play(time, draw) {
    const mine = lock, start = performance.now();
    cancelAnimationFrame(mine.frame);
    return new Promise((done) => {
        const step = (now) => {
            if (mine !== lock || !mine.canvas.isConnected) { done(false); return; }
            const at = Math.min(1, Math.max(0, (now - start) / time));
            draw(at);
            if (at < 1) mine.frame = requestAnimationFrame(step); else done(true);
        };
        mine.frame = requestAnimationFrame(step);
    });
}
const between = (at, from, to) => Math.min(1, Math.max(0, (at - from) / (to - from)));
const out = (at) => 1 - (1 - at) ** 3;
/* To another count: up, by several at once, or down again when the network reorganises. Then the page's own answer is shown at once. */
async function turn(closed, root, paid) {
    const mine = lock, from = mine.closed, fresh = closed - from, open = paid && allowed('jdFinish');
    if (level() !== 'full' || document.hidden || fresh < 0) { cancelAnimationFrame(mine.frame); say(closed); paint(closed); if (open && level() === 'full' && !document.hidden) await finale(root); return; }
    if (fresh > 0) {
        const each = 640, gap = Math.min(130, 900 / fresh), whole = each + gap * (fresh - 1) + 560;
        mine.closed = closed;
        mine.dial.style.setProperty('--jd-turn', `${((Math.min(closed, mine.parts - 1) + 0.5) * 360) / mine.parts}deg`);
        let told = false;
        // Over the ring, along it, and down into its place; the seam lights when it is home.
        const done = await play(whole, (at) => {
            const time = at * whole, moves = [];
            for (let i = 0; i < fresh; i++) {
                const own = between(time, i * gap, i * gap + each), come = out(between(own, 0, 0.62)), down = between(own, 0.62, 1) ** 2;
                moves.push({ at: from + i, turn: (-26 * (1 - come) * Math.PI) / 180, scale: 1 + 0.22 * (1 - come) + 0.1 * (1 - down), alpha: Math.min(1, own * 3), glow: own < 1 ? 0 : 1 - between(time, i * gap + each, i * gap + each + 560) });
            }
            paint(closed, moves);
            if (!told && time >= whole - 560) {
                told = true;
                mine.figure.textContent = closed;
                mine.figure.animate([{ transform: 'translateY(.12em)', opacity: 0.3 }, { transform: 'none', opacity: 1 }], { duration: 300, easing: glide });
                mine.dial.animate([{ transform: 'none' }, { transform: 'scale(.988)' }, { transform: 'none' }], { duration: 260, easing: 'ease-out' });
            }
        });
        if (!done) return;
        paint(closed);
    }
    if (open) await finale(root);
}
/* Recorded. While the visitor looks: the hand makes one turn, the bolts draw back, and the lock opens past the edges of the window. Once. */
async function finale(root) {
    const mine = lock, hand = $('.jd-hand', mine.dial), here = () => mine === lock && root.isConnected && root.dataset.phase === 'credited';
    if (!here() || mine.opened) return;
    mine.opened = true;
    const box = mine.dial.getBoundingClientRect();
    if (box.bottom < 0 || box.top > innerHeight) return; // the lock is out of sight: the page's own words are enough
    const at = parseFloat(mine.dial.style.getPropertyValue('--jd-turn')) || 0;
    await hand.animate([{ transform: `rotate(${at}deg)` }, { transform: `rotate(${at + 360}deg)` }], { duration: 900, easing: 'cubic-bezier(.65,0,.2,1)' }).finished.catch(() => {});
    if (!here()) return;
    play(520, (now) => paint(0, Array.from({ length: mine.parts }, (_, i) => ({ at: i, turn: now ** 2 * 0.28, scale: 1 - 0.045 * between(now, 0, 0.3) + 0.35 * between(now, 0.3, 1) ** 2, alpha: 1 - between(now, 0.4, 1) })))).then((done) => done && paint(mine.parts)); // closed again behind the finale
    await wait(260);
    if (here()) reveal(root, mine);
}
function reveal(root, mine) {
    const act = make('div', 'jd-act'), canvas = document.createElement('canvas'), inner = make('div', ''), title = make('h2', ''), link = $('[data-paid]:not([hidden])', root), say = words($('[data-label], [data-stage-label]', root)), before = document.activeElement;
    title.append(...say.split(' ').flatMap((word, index) => (index ? [' ', make('span', '', word)] : [make('span', '', word)])));
    inner.append(title, make('p', '', words($('.pw-monero__total', root))));
    canvas.setAttribute('aria-hidden', 'true');
    act.setAttribute('role', 'dialog');
    act.setAttribute('aria-modal', 'true');
    act.setAttribute('aria-label', say);
    act.tabIndex = -1;
    if (link) { const go = make('a', 'jd-btn', words(link)); go.href = link.href; inner.append(go); }
    act.append(canvas, inner);
    shell().append(act);
    (link ? $('a', act) : act).focus({ preventScroll: true });
    const box = mine.dial.getBoundingClientRect(), x = box.left + box.width / 2, y = box.top + box.height / 2;
    act.animate([{ clipPath: `circle(${box.width * 0.3}px at ${x}px ${y}px)` }, { clipPath: `circle(${Math.hypot(innerWidth, innerHeight)}px at ${x}px ${y}px)` }], { duration: 1050, easing: 'cubic-bezier(.7,0,.25,1)' });
    $$('span', title).forEach((word, index) => word.animate([{ transform: 'translateY(.35em) scale(.97)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 760, delay: 560 + index * 100, easing: glide, fill: 'backwards' }));
    $$('p, a', inner).forEach((part, index) => part.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 420, delay: 1000 + index * 170, fill: 'backwards' }));
    rings(canvas, inner.getBoundingClientRect(), x, y, box.width / 2);
    let timer = 0;
    const key = (event) => { if (event.key === 'Escape') leave(); if (event.key === 'Tab') { clearTimeout(timer); event.preventDefault(); } };
    const leave = () => {
        clearTimeout(timer);
        removeEventListener('keydown', key);
        document.removeEventListener('livewire:navigating', leave);
        if (!act.isConnected) return;
        act.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 260, easing: 'ease-in', fill: 'forwards' }).finished.catch(() => {}).then(() => act.remove());
        if (act.contains(document.activeElement)) (before?.isConnected && before !== document.body ? before : link)?.focus({ preventScroll: true });
    };
    addEventListener('keydown', key);
    document.addEventListener('livewire:navigating', leave);
    act.addEventListener('pointerup', (event) => { if (!event.target.closest('a')) leave(); });
    timer = setTimeout(leave, 6000);
}
/* The opened lock: machined rings that turn past each other and come to rest round the words. It stops by itself. */
function rings(canvas, box, x0, y0, r0) {
    const by = sharp(), w = innerWidth, h = innerHeight, pen = canvas.getContext('2d'), start = performance.now(), accent = getComputedStyle(shell()).getPropertyValue('--jd-accent'), slow = (at) => 1 - (1 - Math.min(1, Math.max(0, at))) ** 4;
    const clear = Math.hypot(box.width / 2, box.height / 2) * 0.93 + 14, far = Math.hypot(w, h) / 2, n = Math.max(4, Math.min(9, Math.ceil((far - clear) / 58) + 1)), step = Math.max(12, (far - clear) / (n - 1.4));
    canvas.width = w * by;
    canvas.height = h * by;
    pen.scale(by, by);
    const frame = (now) => {
        if (!canvas.isConnected) return;
        const t = (now - start) / 1000, move = slow((t - 0.1) / 1.5), cx = x0 + (w / 2 - x0) * move, cy = y0 + (h / 2 - y0) * move;
        pen.clearRect(0, 0, w, h);
        for (let i = n - 1; i >= 0; i--) {
            const e = slow((t - 0.05 - i * 0.055) / 1.7), inner = r0 * (0.5 + i * 0.11), r = inner + (clear + step * (i + 0.5) - inner) * e, thick = Math.max(3, step * (i % 3 === 1 ? 0.62 : i % 3 ? 0.3 : 0.44) * (0.35 + 0.65 * e));
            const side = i % 2 ? -1 : 1, at = side * ((1 - e) * 2.6 + t * 0.035) + i * 0.7, parts = [6, 10, 3, 12, 2, 8, 5, 9, 4][i], gap = Math.min(0.07, 9 / r), high = 1 - 0.3 * e;
            const arcs = (radius) => { for (let k = 0; k < parts; k++) { const a = at + (k / parts) * 2 * Math.PI; pen.beginPath(); pen.arc(cx, cy, Math.max(1, radius), a + gap, a + (2 * Math.PI) / parts - gap); pen.stroke(); } };
            const shine = pen.createConicGradient ? pen.createConicGradient(-0.6 + t * 0.12 * side, cx, cy) : null;
            if (shine) [[0, 0.1], [0.09, 0.62], [0.17, 0.16], [0.36, 0.08], [0.5, 0.46], [0.58, 0.13], [0.8, 0.07], [0.9, 0.3], [1, 0.1]].forEach(([p, a]) => shine.addColorStop(p, `rgb(222 223 230 / ${(a * high + 0.02).toFixed(3)})`));
            pen.lineWidth = thick;
            pen.strokeStyle = shine ?? 'rgb(222 223 230 / .2)';
            arcs(r);
            pen.lineWidth = 1;
            pen.strokeStyle = `rgb(238 238 239 / ${0.22 * high})`;
            arcs(r + thick / 2);
            pen.lineWidth = 2;
            pen.strokeStyle = 'rgb(0 0 0 / .55)';
            arcs(r - thick / 2 + 1);
            const lap = Math.min(1, Math.max(0, (t - 0.35) / 1.5));
            if (i !== 1 || lap === 0 || t > 2.6) continue;
            const end = -Math.PI / 2 + slow(lap) * 2 * Math.PI;
            pen.strokeStyle = accent;
            for (const [width, alpha] of [[9, 0.1], [5, 0.2], [2, 1]]) { pen.lineWidth = width; pen.globalAlpha = alpha * Math.min(1, (2.6 - t) / 0.8); pen.beginPath(); pen.arc(cx, cy, Math.max(1, r - thick / 2 - 6), end - 0.9 * Math.sin(lap * Math.PI) - 0.05, end); pen.stroke(); }
            pen.globalAlpha = 1;
        }
        if (t < 6.4) requestAnimationFrame(frame);
    };
    frame(start);
}

/* The servers have answered: the key of the title to go on with is pressed, unless the customer has pressed another */
document.addEventListener('paywarr:media', () => {
    const keys = $$('.jd-key > input'), at = $$('.jd-stage').indexOf($('[data-jd-first]')?.closest('.jd-stage'));
    if (keys[0]?.checked && keys[at]) keys[at].checked = true;
});

function start() {
    if (!shell()) return;
    unwatch();
    lens();
    $$('.jd-vault, .jd-act').forEach((old) => old.remove()); // the page kept for "back" holds an old drawing
    $$('.pw-crypto-checkout').forEach((page) => page.classList.remove('jd-drawn'));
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
