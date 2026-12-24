/*
 * Ember's light and movement. Nothing here decides anything: every page works the same without it, and a payment's
 * blocks, thread and pass only draw the status and the count that the gateway's own page already shows.
 * It is loaded once and lives through wire:navigate; what belongs to a page is set up again on "livewire:navigated".
 */
const $ = (query, from = document) => from?.querySelector(query);
const $$ = (query, from = document) => [...from.querySelectorAll(query)];
const shell = () => $('.em-shell');
const less = matchMedia('(prefers-reduced-motion: reduce)');
const level = () => (less.matches ? 'off' : shell()?.dataset.emEffects ?? 'off');
const allowed = (part) => level() !== 'off' && shell().dataset[part] !== 'off';
const ease = 'cubic-bezier(.2,.75,.15,1)';
const make = (tag, name, text = '') => Object.assign(document.createElement(tag), { className: name, textContent: text });

/* Light under the pointer: on the card it is over and its neighbours */
const lit = '.em-card, .em-pass';
let tick = 0;
document.addEventListener('pointermove', (event) => {
    if (tick || event.pointerType !== 'mouse' || level() !== 'full' || !allowed('emPointer')) return;
    tick = requestAnimationFrame(() => {
        tick = 0;
        const boxes = $$(lit).map((card) => [card, card.getBoundingClientRect()]).filter(([, box]) => box.bottom > 0 && box.top < innerHeight);
        for (const [card, box] of boxes) {
            card.style.setProperty('--em-mx', `${event.clientX - box.left}px`);
            card.style.setProperty('--em-my', `${event.clientY - box.top}px`);
        }
        const plate = $('.em-plate'), box = plate?.getBoundingClientRect(), lean = (by) => Math.max(-9, Math.min(9, by / 24));
        if (box) {
            plate.style.setProperty('--em-ty', lean(event.clientX - box.left - box.width / 2));
            plate.style.setProperty('--em-tx', lean(box.top + box.height / 2 - event.clientY));
        }
    });
}, { passive: true });

/* What is chosen glides from the old place to the new one: the plan's frame, the tab, the place in the rail */
function glide(to, was, pseudo = '::before') {
    if (!to || !was?.width || level() === 'off') return;
    const now = to.getBoundingClientRect();
    if (!now.width || (Math.abs(now.left - was.left) < 1 && Math.abs(now.top - was.top) < 1)) return;
    to.animate([{ transformOrigin: '0 0', transform: `translate(${was.left - now.left}px, ${was.top - now.top}px) scale(${was.width / now.width}, ${was.height / now.height})` }, { transformOrigin: '0 0', transform: 'none' }], { duration: level() === 'calm' ? 260 : 520, easing: ease, pseudoElement: pseudo });
}
const chosen = new Map();
const spot = (radio) => (radio.name === 'em-plan' ? radio.closest('.em-plan') : radio.nextElementSibling);
const remember = () => $$('.em-shell input:checked:is([name="em-plan"], [name="em-desk"])').forEach((radio) => chosen.set(radio.name, spot(radio)));
document.addEventListener('change', (event) => {
    if (!event.target.matches?.('[name="em-plan"], [name="em-desk"]')) return;
    const was = chosen.get(event.target.name), now = spot(event.target);
    if (was?.isConnected) glide(now, was.getBoundingClientRect());
    chosen.set(event.target.name, now);
});

/* From page to page: the frame stands still, the page slides, and a subscription's mark follows to its page */
let left = null, from = null;
const place = (query) => $(query)?.getBoundingClientRect();
document.addEventListener('click', (event) => { from = event.target.closest?.('a[wire\\:navigate]') ?? null; }, true);
document.addEventListener('livewire:navigating', () => {
    unwatch();
    const mark = from && ($('.em-mark', from) ?? $('.em-mark', from.closest('.em-card')));
    left = { rail: place('.em-places [aria-current]'), tab: place('.pw-subtabs [aria-current]'), at: places(), mark: mark?.getBoundingClientRect(), sign: mark?.textContent + (mark?.firstElementChild?.src ?? '') };
    from = null;
});
const places = () => $$('.em-places a').findIndex((link) => link.hasAttribute('aria-current'));
function arrive() {
    const main = $('.em-main'), was = left;
    left = null;
    if (!main || !was || !allowed('emPages')) return;
    glide($('.em-places [aria-current]'), was.rail);
    glide($('.pw-subtabs [aria-current]'), was.tab);
    const calm = level() === 'calm', way = places() < was.at ? -1 : 1;
    for (const child of main.children) child.animate([{ opacity: 0, transform: calm ? 'none' : `translateX(${way * 28}px)` }, { opacity: 1, transform: 'none' }], { duration: calm ? 220 : 460, easing: ease });
    const mark = $('.em-mark.is-big', main) ?? $('.em-total .em-mark', main);
    if (calm || !mark || !was.mark?.width || mark.textContent + (mark.firstElementChild?.src ?? '') !== was.sign) return;
    const now = mark.getBoundingClientRect(), copy = mark.cloneNode(true);
    Object.assign(copy.style, { position: 'fixed', left: `${now.left}px`, top: `${now.top}px`, margin: 0, zIndex: 40, transformOrigin: '0 0', pointerEvents: 'none' });
    mark.style.visibility = 'hidden';
    shell().append(copy);
    copy.animate([{ transform: `translate(${was.mark.left - now.left}px, ${was.mark.top - now.top}px) scale(${was.mark.width / now.width})` }, { transform: 'none' }], { duration: 560, easing: ease })
        .finished.catch(() => {}).then(() => { copy.remove(); mark.style.visibility = ''; });
}

/* A payment. The gateway's page asks the server and writes the answer in data-phase and <progress>; this only reads them. */
const watch = new MutationObserver(() => draw());
let shown = '';
function unwatch() { watch.disconnect(); shown = ''; }
function read(root) {
    const bar = $('progress', root), known = Boolean(bar?.hasAttribute('value')) && bar.max > 0;
    const phase = root.dataset.phase;
    return { phase: phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : '', known, need: known ? bar.max : 0, count: known ? Math.min(bar.value, bar.max) : 0 };
}
function draw(first = false) {
    const root = $('.pw-crypto-checkout'), card = $('.pw-monero__card', root), body = $('.pw-monero__body', root);
    if (!card || !body) return;
    const now = read(root), key = `${now.phase} ${now.count}/${now.need}`;
    if (key === shown) return;
    const before = shown.startsWith('under way');
    shown = key;
    root.classList.toggle('em-lit', now.phase !== '' && (now.known || now.phase === 'paid'));
    root.classList.toggle('is-struck', now.phase === 'paid');
    card.style.setProperty('--em-v', now.phase === 'paid' ? 100 : now.known ? 4 + (now.count / now.need) * 96 : 0);
    const kind = $('svg')?.namespaceURI; // the page's icons say what an SVG is
    if (now.phase !== '' && kind && !$('.em-lights', card)) {
        const svg = document.createElementNS(kind, 'svg'), rect = document.createElementNS(kind, 'rect');
        rect.setAttribute('pathLength', 100);
        svg.append(rect);
        svg.setAttribute('class', 'em-thread');
        svg.setAttribute('aria-hidden', 'true');
        card.append(make('i', 'em-lights'), svg);
    }
    if (now.phase === '') $$('.em-lights, .em-thread', card).forEach((part) => part.remove());
    const chain = $('.em-chain', body);
    if (now.phase === 'paid') {
        if (!first && before && chain && level() === 'full' && allowed('emPayment')) gather(root, body, chain);
        else { chain?.remove(); strike(root, body, !first && before && allowed('emPayment')); }
    } else {
        $('.em-strike', body)?.remove();
        if (now.phase === '' || !now.known) chain?.remove(); else count(body, chain, now, first);
    }
}
function count(body, chain, { count: done, need }, first) {
    if (!chain || Number(chain.dataset.need) !== need) {
        chain?.remove();
        chain = make('div', 'em-chain');
        chain.dataset.need = need;
        chain.setAttribute('aria-hidden', 'true'); // the page's own words say the same, and they are read aloud
        const figure = make('div', 'em-count'), blocks = make('div', 'em-blocks');
        figure.append(make('b', ''), make('span', '', `/ ${need}`));
        if (need <= 12) blocks.append(...Array.from({ length: need }, () => make('i', '')));
        chain.append(figure, blocks);
        body.prepend(chain);
    }
    const figure = $('.em-count b', chain);
    if (figure.textContent !== String(done)) {
        figure.textContent = done;
        if (!first && level() !== 'off') figure.animate([{ transform: 'translateY(34px)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 320, easing: ease });
    }
    $$('.em-blocks i', chain).forEach((block, at) => { block.className = at < done ? (first || block.classList.contains('is-in') ? 'is-in' : 'is-in is-new') : at === done ? 'is-now' : ''; });
}
/* The payment is recorded while the visitor looks: the blocks are drawn together, and the pass is struck where they meet */
function gather(root, body, chain) {
    const box = body.getBoundingClientRect(), to = { x: box.left + box.width / 2, y: chain.getBoundingClientRect().top + 130 }, blocks = $$('.em-blocks i', chain);
    blocks.forEach((block) => { block.className = 'is-in'; });
    $('.em-count', chain).animate({ opacity: 0 }, { duration: 300, delay: 350, fill: 'forwards' });
    const moves = blocks.map((block, at) => {
        const was = block.getBoundingClientRect();
        return block.animate([{ transform: 'none' }, { transform: `translate(${to.x - was.left - was.width / 2}px, ${to.y - was.top - was.height / 2}px) scale(.35)`, opacity: 0.9 }], { duration: 560, delay: 400 + at * 18, easing: 'cubic-bezier(.6,0,.8,.4)', fill: 'forwards' }).finished;
    });
    Promise.all(moves).catch(() => {}).then(() => {
        chain.remove();
        if (!root.isConnected || root.dataset.phase !== 'credited') return;
        strike(root, body, true);
        setTimeout(() => { const pass = $('.em-plate', body)?.getBoundingClientRect(); if (pass) sparks(pass.left + pass.width / 2, pass.top + pass.height / 2); }, 260);
    });
}
/* Every word on the pass is one the page already shows */
function strike(root, body, live) {
    if ($('.em-strike', body)) return;
    const words = (query) => $(query, root)?.textContent.trim().replace(/\s+/g, ' ') ?? '';
    const holder = make('div', 'em-strike'), plate = make('div', 'em-plate'), top = make('span', 'em-plate-top'), low = make('span', '');
    holder.setAttribute('aria-hidden', 'true');
    plate.dataset.emMetal = 3;
    top.append(make('span', '', document.title.split(' - ')[0].trim()), make('i', 'em-stamp'));
    low.append(make('strong', '', words('.pw-monero__total')), make('small', '', words('[data-label], [data-stage-label]')));
    plate.append(top, low);
    holder.append(plate);
    root.classList.toggle('is-live', live);
    body.prepend(holder);
}
/* One short burst that rises and goes out */
function sparks(x, y) {
    if (level() !== 'full') return;
    const canvas = make('canvas', 'em-sparks'), sharp = Math.min(2, devicePixelRatio), small = innerWidth < 760;
    Object.assign(canvas, { width: innerWidth * sharp, height: innerHeight * sharp });
    canvas.setAttribute('aria-hidden', 'true');
    shell().append(canvas);
    const pen = canvas.getContext('2d');
    pen.scale(sharp, sharp);
    pen.globalCompositeOperation = 'lighter';
    pen.lineCap = 'round';
    const all = Array.from({ length: small ? 70 : 130 }, () => {
        const way = Math.random() * 6.283, speed = 130 + Math.random() ** 1.6 * 620, size = small ? 0.7 : 1;
        return { x: x + Math.cos(way) * 165 * size, y: y + Math.sin(way) * 95 * size, vx: Math.cos(way) * speed * 1.2 * size, vy: Math.sin(way) * speed * 0.8 - 90, wide: 1 + Math.random() * 1.9, life: 1.1 + Math.random() * 1.9, turn: Math.random() * 6, color: Math.random() < 0.6 ? '255 236 204' : '224 154 114' };
    });
    let last = performance.now(), age = 0;
    requestAnimationFrame(function step(time) {
        const by = Math.min(0.04, Math.max(0, (time - last) / 1000)), drag = Math.exp(-2.6 * by);
        last = time;
        age += by;
        pen.clearRect(0, 0, innerWidth, innerHeight);
        const alive = all.filter((spark) => age < spark.life);
        for (const spark of alive) {
            const rest = 1 - age / spark.life;
            spark.vx = spark.vx * drag + Math.sin(age * 3 + spark.turn) * 26 * by;
            spark.vy = spark.vy * drag - 34 * by;
            spark.x += spark.vx * by;
            spark.y += spark.vy * by;
            pen.strokeStyle = `rgb(${spark.color} / ${rest * (0.6 + 0.4 * Math.sin(age * 9 + spark.turn))})`;
            pen.lineWidth = spark.wide * (0.5 + rest / 2);
            pen.beginPath();
            pen.moveTo(spark.x, spark.y);
            pen.lineTo(spark.x - spark.vx * 0.028, spark.y - spark.vy * 0.028 + 0.1);
            pen.stroke();
        }
        if (alive.length && canvas.isConnected && level() === 'full') requestAnimationFrame(step); else canvas.remove();
    });
}

function start() {
    if (!shell()) return;
    unwatch();
    chosen.clear();
    remember();
    const pay = $('.pw-crypto-checkout'), bar = $('progress', pay);
    if (pay) {
        watch.observe(pay, { attributes: true, attributeFilter: ['data-phase'] });
        if (bar) watch.observe(bar, { attributes: true, attributeFilter: ['value', 'max'] });
        draw(true);
    }
    arrive();
}
document.addEventListener('livewire:navigated', start);
start(); // a module runs when the page is read, also when Livewire has already said so
