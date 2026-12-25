/*
 * Crimson's movement: the pulse. Red light goes from what you touched to what changed, and cools to white. Nothing here decides anything:
 * every page works the same without it, and the gate on a payment only draws the status and the count that the gateway's own page already shows.
 * It is loaded once and lives through wire:navigate; what belongs to a page is set up again on "livewire:navigated".
 */
const $ = (query, from = document) => from?.querySelector(query);
const $$ = (query, from = document) => [...from.querySelectorAll(query)];
const shell = () => $('.cr-shell');
const less = matchMedia('(prefers-reduced-motion: reduce)');
const level = () => (less.matches ? 'off' : shell()?.dataset.crEffects ?? 'off');
const full = () => level() === 'full' && !document.hidden;
const allowed = (part) => level() !== 'off' && shell().dataset[part] !== 'off';
const range = (count) => Array.from({ length: count }, (_, index) => index);
const make = (tag, name = '', text = '') => Object.assign(document.createElement(tag), { className: name, textContent: text });
const draw = (tag) => document.createElementNS($('.cr-shell svg')?.namespaceURI ?? 'http' + '://www.w3.org/2000/svg', tag);
const words = (element) => element?.textContent.trim().replace(/\s+/g, ' ') ?? '';
const cur = (name) => getComputedStyle(shell()).getPropertyValue(name).trim();
const wait = (time) => new Promise((go) => { setTimeout(go, time); });
const glide = 'cubic-bezier(.2,.7,.1,1)';

/* The light under the menu slides to the page you are on, from the page before */
let lamp = null;
function tick(jump = false) {
    const light = $('.cr-head i'), here = $('.cr-words > a[aria-current], .cr-words > .pw-more > [data-current]');
    if (!light) return;
    light.classList.toggle('cr-on', Boolean(here?.offsetParent));
    if (!here?.offsetParent) return;
    const box = here.getBoundingClientRect(), put = ([at, wide]) => { light.style.setProperty('--cr-at', `${at}px`); light.style.setProperty('--cr-w', wide); };
    if (lamp && !jump) { light.style.transition = 'none'; put(lamp); light.getBoundingClientRect(); light.style.transition = ''; }
    lamp = [box.left, box.width];
    put(lamp);
}

/* Light runs once along the edge of what came forward, and the edge stays bright for a moment */
const outline = (w, h, r) => `M${w / 2} 1H${w - r}Q${w - 1} 1 ${w - 1} ${r}V${h - r}Q${w - 1} ${h - 1} ${w - r} ${h - 1}H${r}Q1 ${h - 1} 1 ${h - r}V${r}Q1 1 ${r} 1Z`;
const corner = (element) => parseFloat(getComputedStyle(element).borderTopLeftRadius) || 1;
function trace(element, delay = 0, time = 850) {
    if (!full() || !element?.offsetWidth) return;
    $$(':scope > .cr-tr', element).forEach((old) => old.remove());
    const w = element.offsetWidth, h = element.offsetHeight, line = draw('svg'), accent = cur('--cr-accent');
    line.setAttribute('class', 'cr-edge cr-tr');
    line.setAttribute('aria-hidden', 'true');
    line.style.zIndex = 6;
    const [red, tip, rim] = [[accent, 0.2], ['#fff', 0.035], ['#fff', 0]].map(([color, long]) => {
        const path = draw('path');
        Object.entries({ d: outline(w, h, Math.min(corner(element), h / 2)), pathLength: 1, stroke: color, ...(long ? { 'stroke-dasharray': `${long} 2`, 'stroke-dashoffset': long } : { opacity: 0 }) }).forEach(([key, value]) => path.setAttribute(key, value));
        path.style.transition = 'none';
        line.append(path);
        return path;
    });
    element.append(line);
    const run = { duration: time, delay, easing: 'cubic-bezier(.5,0,.2,1)', fill: 'both' };
    red.animate([{ strokeDashoffset: 0.2 }, { strokeDashoffset: -1 }], run);
    tip.animate([{ strokeDashoffset: 0.035 }, { strokeDashoffset: -1.16 }], run);
    rim.animate([{ opacity: 0 }, { opacity: 0.55, offset: 0.25 }, { opacity: 0 }], { duration: 900, delay: delay + time * 0.8, fill: 'both' }).finished.catch(() => {}).then(() => line.remove());
}
/* Cells and bays switch on one at a time */
function wake(element) {
    if (!full() || !element) return;
    element.classList.add('cr-wake');
    setTimeout(() => element.classList.remove('cr-wake'), 1800);
}

/* The rack: the slab you choose grows from its place, and the others move down behind it */
let places = new Map();
const settle = () => { places = new Map($$('.cr-rack .cr-box').map((box) => { const part = $('input:checked', box) ? $('.cr-unit', box) : $('.cr-slot', box); return [box, part?.getBoundingClientRect().height ? { top: part.getBoundingClientRect().top - box.parentElement.getBoundingClientRect().top, height: part.offsetHeight } : null]; })); };
function bring(field) {
    const chosen = field.closest('.cr-box'), rack = chosen.parentElement, was = places, unit = $('.cr-unit', chosen);
    if (rack.getBoundingClientRect().top < 60) scrollBy({ top: rack.getBoundingClientRect().top - 140 });
    settle();
    if (level() === 'off') return;
    if (level() === 'calm') { unit.animate([{ opacity: 0.2 }, { opacity: 1 }], { duration: 200 }); return; }
    places.forEach((now, box) => {
        const old = was.get(box);
        if (!old || !now) return;
        const part = box === chosen ? unit : $('.cr-slot', box), by = old.top - now.top;
        if (box === chosen) part.animate([{ transform: `translateY(${by}px)`, clipPath: `inset(0 0 ${Math.max(0, now.height - old.height)}px 0 round 12px)`, opacity: 0.4 }, { opacity: 1, offset: 0.35 }, { transform: 'none', clipPath: 'inset(-60px)' }], { duration: 460, easing: glide });
        else part.animate([{ transform: `translateY(${by}px)`, opacity: 0.3 }, { transform: 'none', opacity: 1 }], { duration: 460, easing: glide });
    });
    wake(unit);
    trace(unit, 420);
}
/* A plan: what it changes lights up row by row */
function choose(field) {
    const plan = field.closest('.cr-plan');
    if (!full()) return;
    $$('.cr-told').forEach((old) => old.classList.remove('cr-told'));
    plan.classList.add('cr-told');
    trace(plan, innerWidth > 860 ? 380 : 0, 800);
    setTimeout(() => plan.classList.remove('cr-told'), 1700);
}
/* The open frame's own width, so what is in it stands still while the frame grows */
function openWidth() {
    const shelf = $('.cr-shelf');
    if (!shelf) return;
    const others = $$('.cr-fr', shelf).length - 1;
    shelf.style.setProperty('--cr-ow', `${((shelf.clientWidth - others * 10) * 5.4) / (others + 5.4)}px`);
}
function play(field) {
    if (level() === 'off') return;
    const frame = field.closest('.cr-fr');
    $$('.cr-o .cr-scrub', frame).forEach((line) => {
        const at = line.style.getPropertyValue('--cr-p'), run = { duration: 900, delay: 160, easing: glide, fill: 'backwards' };
        $('i', line).animate([{ transform: 'scaleX(0)' }, { transform: `scaleX(${at})` }], run);
        $('b', line).animate([{ left: 0 }, { left: `${at * 100}%` }], run);
    });
}
document.addEventListener('change', (event) => {
    const field = event.target;
    if (field.name === 'cr-rack') bring(field);
    else if (field.name?.startsWith('cr-plan-')) choose(field);
    else if (field.name === 'cr-shelf') play(field);
});
document.addEventListener('toggle', (event) => { if (event.target.matches?.('.cr-svc') && event.target.open && ready) { wake(event.target); trace(event.target, 120); } }, true);
document.addEventListener('paywarr:media', () => {
    openWidth();
    // How many of the screens are in use is only known for certain when there is one service.
    const now = Number($('[data-cr-playing]')?.dataset.crPlaying ?? 0), units = $$('.cr-unit');
    if (units.length === 1) $$('.cr-scr li', units[0]).forEach((screen, index) => screen.classList.toggle('cr-now', index < now));
});

/* The chart is read by sliding over it. It only shows the words the page came with. */
const slider = '.cr-cols > input';
function read(field, at = Number(field.value)) {
    const graph = field.closest('.cr-graph'), says = JSON.parse(graph.dataset.crWords);
    field.setAttribute('aria-valuetext', says[at]);
    $('.cr-axis b', graph).textContent = says[at];
    $$('.cr-bar', graph).forEach((bar, index) => bar.classList.toggle('cr-on', index === at));
}
document.addEventListener('input', (event) => {
    if (event.target.matches?.(slider)) read(event.target);
    if (event.target.closest?.('.cr-desk, .pw-entry')) pass();
});
document.addEventListener('pointerout', (event) => event.target.matches?.(slider) && read(event.target));

/* Edges catch the light under the pointer */
let under = null, waiting = 0;
document.addEventListener('pointermove', (event) => {
    if (event.pointerType !== 'mouse') return;
    if (event.target.matches?.(slider)) {
        const field = event.target, box = field.getBoundingClientRect(), most = Number(field.max);
        read(field, Math.min(most, Math.max(0, Math.floor(((event.clientX - box.left) / box.width) * (most + 1)))));
    }
    if (waiting) return;
    waiting = requestAnimationFrame(() => {
        waiting = 0;
        const pane = level() === 'full' && allowed('crPointer') ? event.target.closest?.('.cr-pane') : null;
        if (pane !== under) under?.classList.remove('cr-lit-edge');
        under = pane;
        if (!pane) return;
        const box = pane.getBoundingClientRect();
        pane.classList.add('cr-lit-edge');
        pane.style.setProperty('--cr-lx', `${event.clientX - box.left}px`);
        pane.style.setProperty('--cr-ly', `${event.clientY - box.top}px`);
    });
}, { passive: true });

/* The pass: its edge is lit as far as the form is filled, and the name you write stands on it */
const boxes = 'input:not([type="hidden"], [type="submit"], [type="search"]), textarea, select';
function pass() {
    const card = $('.cr-pass'), form = $('.cr-form form') ?? $('.pw-entry form');
    if (!card?.offsetWidth) return;
    const [ground, lit, tip] = $$('.cr-edge path', card), line = outline(card.offsetWidth, card.offsetHeight, corner(card));
    [ground, lit, tip].forEach((path) => path.setAttribute('d', line));
    const fields = $$(boxes, form ?? undefined).filter((field) => form && field.offsetParent && (field.required || field.matches('[type="email"], [type="password"], [type="text"]')));
    const done = fields.filter((field) => (field.type === 'checkbox' ? field.checked : field.value.trim() !== '')).length, far = fields.length ? done / fields.length : 0;
    lit.style.strokeDasharray = `${far} 2`;
    lit.style.opacity = far ? 1 : 0;
    tip.style.strokeDasharray = '.018 2';
    tip.style.strokeDashoffset = -Math.max(0, far - 0.018);
    tip.style.opacity = far > 0 && far < 1 ? 1 : 0;
    const steps = $('[data-cr-steps]', card);
    if (steps.childElementCount !== fields.length) { steps.className = 'cr-cells'; steps.style.setProperty('--cr-c', Math.max(1, fields.length)); steps.replaceChildren(...fields.map(() => make('i'))); }
    [...steps.children].forEach((cell, index) => { cell.className = index < done ? 'cr-in' : index === done ? 'cr-now' : ''; });
    const typed = (part) => $(`[name*="${part}"], [id*="${part}"], [wire\\:model*="${part}"]`, form ?? card)?.value?.trim() ?? '';
    $('.cr-who', card).textContent = form ? [typed('first_name'), typed('last_name')].filter(Boolean).join(' ') || typed('email') : '';
}
/* The request and buy pages of the shop get the same pass, over their own form */
function entry() {
    const panel = $('.pw-entry[data-shop-access] .pw-entry-panel');
    if (!panel || $('.cr-pass')) return;
    const card = make('div', 'cr-pass'), line = draw('svg'), name = make('p', 'cr-hd'), foot = make('p', 'cr-kd');
    card.setAttribute('aria-hidden', 'true');
    line.setAttribute('class', 'cr-edge');
    ['cr-a', 'cr-b', 'cr-c'].forEach((part) => { const path = draw('path'); path.setAttribute('class', part); if (part !== 'cr-a') path.setAttribute('pathLength', 1); line.append(path); });
    name.append(make('b', '', shop()));
    const steps = make('span');
    steps.dataset.crSteps = '';
    foot.append(make('span', '', location.host), steps);
    card.append(line, name, make('p', 'cr-who'), foot);
    panel.before(card);
}
const shop = () => words($('.cr-brand a')) || $('.cr-brand img')?.alt || '';

/* From page to page: the new one comes a little closer */
let left = false, ready = false;
document.addEventListener('livewire:navigating', () => { unwatch(); left = true; ready = false; });
function arrive() {
    const main = $('.cr-main'), was = left;
    left = false;
    if (main && was && allowed('crPages')) main.animate(level() === 'calm' ? [{ opacity: 0 }, { opacity: 1 }] : [{ opacity: 0, transform: 'translateY(18px)' }, { opacity: 1, transform: 'none' }], { duration: level() === 'calm' ? 160 : 420, easing: glide });
    if (was || !ready) wake($('.cr-rack .cr-box:has(:checked) .cr-unit, .cr-rack .cr-unit'));
}

/*
 * A payment. The gateway's page asks the server and writes the answer in data-phase and <progress>; this only reads them.
 * The gate has one door for each confirmation the gateway asks for. They open from the middle, and light falls through.
 */
const watch = new MutationObserver(() => pay());
let shown = '', gate = null;
function unwatch() { watch.disconnect(); shown = ''; gate = null; }
function look(root) {
    const bar = $('progress', root), known = Boolean(bar?.hasAttribute('value')) && bar.max > 0, phase = root.dataset.phase;
    return { phase: phase === 'credited' ? 'paid' : ['confirming', 'verifying'].includes(phase) ? 'under way' : '', known, need: known ? bar.max : 0, count: known ? Math.min(bar.value, bar.max) : 0 };
}
function pay(first = false) {
    const root = $('.pw-crypto-checkout'), card = $('.pw-monero__card', root);
    if (!card) return;
    const now = look(root), key = `${root.dataset.phase} ${now.count}/${now.need}`;
    if (key === shown) return;
    shown = key;
    root.classList.toggle('cr-drawn', now.phase !== '');
    if (now.phase === '') { gate?.stage.remove(); gate = null; return; }
    // A payment that is recorded without a count (Lightning) opens the gate and gets no numbers.
    const paid = now.phase === 'paid', need = now.need || (paid && gate?.need) || 0, blind = !now.known && !paid;
    if (!gate || gate.need !== need || gate.blind !== blind) {
        gate?.stage.remove();
        gate = build(need, blind);
        card.prepend(gate.stage);
        show(first || !paid ? (paid ? gate.parts : now.count) : 0, true);
        if (!first) cut();
        if (first) return;
    }
    turn(paid ? gate.parts : now.count, root, paid && !first);
}
/* Two leaves for one confirmation, else a door for each, and never more than can be seen: then a door stands for several */
const doors = (need) => (need < 2 ? 2 : Math.min(need, 24));
const rank = (index, all) => { const middle = (all - 1) / 2, far = Math.abs(index - middle), right = index > middle ? 1 : 0; return all % 2 ? (far ? far * 2 - 1 + right : 0) : Math.floor(far) * 2 + right; };
function build(need, blind) {
    const count = doors(need), stage = make('div', `cr-stage${blind ? ' cr-blind' : ''}`), frame = make('div', `cr-gate${need < 2 ? (blind ? ' cr-ajar' : ' cr-shut') : ''}`), beyond = make('div', 'cr-beyond'), name = make('span', '', shop()), leaves = make('div', 'cr-lv'), floor = make('div', 'cr-floor'), sill = make('div', 'cr-sill'), says = make('p', 'cr-count'), figure = make('b', 'cr-num', '0');
    stage.setAttribute('aria-hidden', 'true');
    frame.style.setProperty('--cr-n', count);
    name.style.setProperty('--cr-c', Math.max(4, name.textContent.length));
    if (name.textContent.length > 14) name.className = 'cr-long';
    beyond.append(name);
    range(count).forEach((index) => {
        const leaf = make('i'), light = make('i'), wide = Math.min(1180, innerWidth);
        leaf.append(make('b'));
        leaf.style.setProperty('--cr-a', `${(Math.atan2(1400, ((index + 0.5) / count - 0.5) * wide) * 180) / Math.PI}deg`);
        light.style.setProperty('--cr-k', ((index + 0.5) / count - 0.5).toFixed(3));
        leaves.append(leaf);
        floor.append(light);
    });
    sill.append(make('i'));
    frame.append(beyond, leaves, floor, sill, make('i', 'cr-run'));
    if (need) says.append(figure, make('span', '', `/ ${need}`));
    stage.append(frame, says);
    return { stage, frame, leaves: [...leaves.children], floor: [...floor.children], sill: sill.firstChild, figure, need, blind, count, parts: need || 1, closed: 0, opened: false };
}
const turned = (count) => (gate.need < 2 ? (count ? gate.count : 0) : Math.floor((count / gate.need) * gate.count));
function show(count, still = false) {
    const { stage, leaves, floor, sill, parts } = gate, open = turned(count), all = leaves.length, order = range(all).filter((index) => rank(index, all) < open);
    if (still) stage.style.transition = 'none';
    gate.closed = count;
    gate.figure.textContent = count;
    stage.classList.toggle('cr-paid', count >= parts);
    stage.style.setProperty('--cr-e', count ? (count / parts) * 0.85 + 0.05 : 0);
    sill.style.setProperty('--cr-o', order.length ? order[0] / all : 0.5);
    sill.style.setProperty('--cr-s', open / all);
    if (still) { leaves.forEach((leaf, index) => { const is = rank(index, all) < open; leaf.classList.toggle('cr-in', is); floor[index].classList.toggle('cr-in', is); }); stage.getBoundingClientRect(); stage.style.transition = ''; }
}
/* The gateway has said how many it wants: the gate is cut into that many */
function cut() {
    if (!full()) return;
    const middle = (gate.count - 1) / 2;
    gate.stage.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 300 });
    gate.leaves.forEach((leaf, index) => leaf.firstChild.animate([{ filter: 'brightness(1)' }, { filter: 'brightness(2.1)', offset: 0.4 }, { filter: 'brightness(1)' }], { duration: 620, delay: 160 + Math.abs(index - middle) * 45, fill: 'backwards' }));
}
/* To another count: up, by several at once, or down again when the network reorganises. Then the page's own answer is shown at once. */
async function turn(count, root, paid) {
    const mine = gate, all = mine.count, from = turned(mine.closed), to = turned(count), here = () => mine === gate && mine.stage.isConnected;
    if (!full() || count <= mine.closed) { show(count, true); if (paid && full()) finale(root, mine); return; }
    mine.closed = count;
    const order = range(all).sort((one, two) => rank(one, all) - rank(two, all)), next = order[Math.min(from, all - 1)], wide = mine.stage.clientWidth, right = next >= all / 2, flip = right ? ' scaleX(-1)' : '', start = right ? wide : -120, end = right ? (wide * (next + 1)) / all : (wide * next) / all - 120;
    $('.cr-run', mine.stage).animate([{ opacity: 0, transform: `translateX(${start}px)${flip}` }, { opacity: 1, offset: 0.2 }, { opacity: 1, transform: `translateX(${end}px)${flip}`, offset: 0.85 }, { opacity: 0, transform: `translateX(${end}px)${flip}` }], { duration: 460, easing: 'cubic-bezier(.4,0,.2,1)' });
    await wait(330);
    if (!here()) return;
    show(mine.closed);
    for (let index = from; index < turned(mine.closed); index++) {
        const leaf = mine.leaves[order[index]];
        leaf.classList.add('cr-in', 'cr-hit');
        mine.floor[order[index]].classList.add('cr-in');
        await wait(Math.min(80, 900 / (to - from)));
        if (!here()) return;
    }
    if (paid) { await wait(900); if (here()) finale(root, mine); }
}
/* Recorded. While the visitor looks, they go through the gate: the doors pass on both sides, and the page's own words are behind it. Once. */
function finale(root, mine) {
    const box = mine.frame.getBoundingClientRect();
    if (mine.opened || !allowed('crUnlock') || root.dataset.phase !== 'credited' || box.bottom < 0 || box.top > innerHeight) return;
    mine.opened = true;
    const act = make('div', 'cr-finale'), scene = mine.frame.cloneNode(true), said = make('div', 'cr-said'), link = $('[data-paid]:not([hidden])', root), say = words($('[data-label], [data-stage-label]', root)), before = document.activeElement;
    scene.setAttribute('aria-hidden', 'true');
    $$('.cr-floor, .cr-sill, .cr-run, .cr-beyond span', scene).forEach((part) => part.remove());
    $$('.cr-hit', scene).forEach((leaf) => leaf.classList.remove('cr-hit'));
    said.append(make('h2', '', say), make('p', '', words($('.pw-monero__total', root))));
    act.setAttribute('role', 'dialog');
    act.setAttribute('aria-modal', 'true');
    act.setAttribute('aria-label', say);
    act.tabIndex = -1;
    if (link) { const go = make('a', 'cr-btn cr-lit', words(link)); go.href = link.href; said.append(go); }
    act.append(scene, said);
    shell().append(act);
    (link ? $('a', act) : act).focus({ preventScroll: true });
    // Only transform and opacity move, so it stays smooth without a graphics card.
    act.animate([{ clipPath: `inset(${Math.max(0, box.top)}px ${Math.max(0, innerWidth - box.right)}px ${Math.max(0, innerHeight - box.bottom)}px ${Math.max(0, box.left)}px round 12px)` }, { clipPath: 'inset(0 round 0)' }], { duration: 620, easing: 'cubic-bezier(.6,0,.2,1)' });
    $$('.cr-lv > i', scene).forEach((leaf, index, all) => { const side = ((index + 0.5) / all.length - 0.5) * 2; leaf.animate([{ transform: 'none', opacity: 1 }, { opacity: 1, offset: 0.7 }, { transform: `translateX(${side * 95}vw) scale(${1.5 + Math.abs(side)}, 2.1)`, opacity: 0 }], { duration: 1050, delay: 380, easing: 'cubic-bezier(.65,0,.6,1)', fill: 'both' }); });
    $('.cr-beyond', scene).animate([{ opacity: 1, transform: 'none' }, { opacity: 1, transform: 'scale(1.3)', offset: 0.5 }, { opacity: 0, transform: 'scale(1.8)' }], { duration: 1350, delay: 380, easing: 'cubic-bezier(.5,0,.3,1)', fill: 'both' });
    [...said.children].forEach((part, index) => part.animate([{ opacity: 0, transform: index ? 'translateY(12px)' : 'scale(.86)' }, { opacity: 1, transform: 'none' }], { duration: index ? 460 : 820, delay: 1050 + index * 240, easing: glide, fill: 'backwards' }));
    if (link) trace($('a', act), 1900, 700);
    let timer = 0;
    const key = (event) => { if (event.key === 'Escape') leave(); if (event.key === 'Tab') { clearTimeout(timer); event.preventDefault(); } };
    const leave = () => {
        clearTimeout(timer);
        removeEventListener('keydown', key);
        document.removeEventListener('livewire:navigating', leave);
        if (!act.isConnected) return;
        const held = act.contains(document.activeElement);
        act.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 260, easing: 'ease-in', fill: 'forwards' }).finished.catch(() => {}).then(() => act.remove());
        if (held) (before?.isConnected && before !== document.body ? before : link)?.focus({ preventScroll: true });
    };
    addEventListener('keydown', key);
    document.addEventListener('livewire:navigating', leave);
    act.addEventListener('pointerup', (event) => { if (!event.target.closest('a')) leave(); });
    timer = setTimeout(leave, 6500);
}

function start() {
    if (!shell()) return;
    unwatch();
    tick();
    $$('.cr-stage, .cr-act, .cr-tr, .pw-entry > .cr-pass').forEach((old) => old.remove()); // the page kept for "back" holds an old drawing
    $$('.pw-crypto-checkout').forEach((page) => page.classList.remove('cr-drawn'));
    const page = $('.pw-crypto-checkout'), bar = $('progress', page);
    if (page) {
        watch.observe(page, { attributes: true, attributeFilter: ['data-phase'] });
        if (bar) watch.observe(bar, { attributes: true, attributeFilter: ['value', 'max'] });
        pay(true);
    }
    entry();
    pass();
    openWidth();
    settle();
    arrive();
    requestAnimationFrame(() => { ready = true; });
}
let wide = innerWidth;
addEventListener('resize', () => { if (innerWidth === wide) return; wide = innerWidth; tick(true); openWidth(); settle(); pass(); });
document.fonts?.ready.then(() => { tick(true); settle(); pass(); });
document.addEventListener('livewire:navigated', start);
start(); // a module runs when the page is read, also when Livewire has already said so
