/*
 * Nova's light and movement. Nothing here decides anything: every page works the same without it.
 * It is loaded once and lives through wire:navigate; what belongs to a page is set up again on "livewire:navigated".
 */
const $ = (query, from = document) => from.querySelector(query);
const shell = () => $('.nv-shell');
const less = matchMedia('(prefers-reduced-motion: reduce)');
const still = () => less.matches || (shell()?.dataset.nvEffects ?? 'off') === 'off';
const allowed = (part) => !still() && shell().dataset[part] !== 'off';

/* The color of the picture on the page: one pixel says enough. */
const tones = new Map();
function toneOf(img) {
    if (!img) return null;
    if (!img.complete || !img.naturalWidth) {
        img.addEventListener('load', wake, { once: true });
        return null;
    }
    if (!tones.has(img.src)) {
        let tone = null;
        try {
            const spot = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
            spot.drawImage(img, 0, 0, 1, 1);
            const [r, g, b] = spot.getImageData(0, 0, 1, 1).data;
            const top = Math.max(r, g, b, 1);
            tone = [r / top, g / top, b / top].map((part) => part * 0.9);
        } catch { /* a picture from another host may not be read: the accent is used */ }
        tones.set(img.src, tone);
    }
    return tones.get(img.src);
}

/* The light behind the pages */
const light = (() => {
    const canvas = document.createElement('canvas');
    const gl = canvas.getContext('webgl', { alpha: false, antialias: false, powerPreference: 'low-power' });
    if (!gl) return null;
    const program = gl.createProgram();
    const add = (type, source) => {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
    };
    add(gl.VERTEX_SHADER, 'attribute vec2 a;void main(){gl_Position=vec4(a,0,1);}');
    add(gl.FRAGMENT_SHADER, `precision highp float;
uniform vec2 size; uniform float time, warmth; uniform vec3 tone, page, dawn;
float grain(vec2 p) { return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }
float field(vec2 w, vec2 at, vec2 k) { vec2 d = (w - at) * k; return exp(-dot(d, d) * 2.); }
void main() {
    vec2 u = gl_FragCoord.xy / size; float s = time * .05;
    vec2 w = u + .1 * vec2(sin(u.y * 3.1 + s * 2.1), cos(u.x * 2.7 - s * 1.7));
    vec3 c = page * mix(.93, 1.1, u.y);
    c += tone * field(w, vec2(.8 + .1 * sin(s), .98), vec2(1.5, 1.7)) * .13;
    c += mix(tone, vec3(.36, .52, .86), .6) * field(w, vec2(.1 + .08 * cos(s * 1.3), .4), vec2(1.3, 1.9)) * .085;
    c += dawn * vec3(.86, .62, .98) * warmth * (field(w, vec2(.72 + .12 * sin(s * .8), -.06), vec2(1., 1.9)) * .17 + field(w, vec2(.95, .62 + .1 * cos(s)), vec2(2.4, 2.6)) * .09);
    gl_FragColor = vec4(c + (grain(gl_FragCoord.xy) - .5) / 190., 1);
}`);
    gl.bindAttribLocation(program, 0, 'a');
    gl.linkProgram(program);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) return null;
    gl.useProgram(program);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    canvas.addEventListener('webglcontextlost', () => canvas.remove());
    const at = Object.fromEntries(['size', 'time', 'warmth', 'tone', 'page', 'dawn'].map((name) => [name, gl.getUniformLocation(program, name)]));
    return { canvas, gl, at, tone: [0.64, 0.77, 1], goal: [0.64, 0.77, 1], page: [0.18, 0.24, 0.37], dawn: [1, 0.8, 0.64], warmth: 0.6, time: 4 };
})();

/* A color of the theme, as the shader wants it */
function color(name, style) {
    const [h, s, l] = (style.getPropertyValue(name).match(/[\d.]+/g) ?? [0, 0, 50]).map(Number);
    const a = (s / 100) * Math.min(l / 100, 1 - l / 100);
    return [0, 8, 4].map((n) => { const k = (n + h / 30) % 12; return l / 100 - a * Math.max(-1, Math.min(k - 3, 9 - k, 1)); });
}
function readTheme() {
    const style = getComputedStyle(document.body);
    light.page = color('--color-background', style);
    light.dawn = color('--color-secondary', style);
    light.warmth = { none: 0, soft: 0.3, strong: 1 }[shell()?.dataset.nvWarmth] ?? 0.6;
    light.goal = toneOf($('.nv-scene > .nv-art:not([hidden]) img')) ?? color('--color-primary', style);
}
function draw(jump) {
    const { gl, at, canvas } = light;
    // Half the size, stretched: it is a blur anyway.
    const width = Math.max(1, Math.round(innerWidth / 2)), height = Math.max(1, Math.round(innerHeight / 2));
    if (canvas.width !== width || canvas.height !== height) {
        Object.assign(canvas, { width, height });
        gl.viewport(0, 0, width, height);
    }
    light.tone = light.tone.map((part, i) => part + (light.goal[i] - part) * (jump ? 1 : 0.05));
    gl.uniform2f(at.size, width, height);
    gl.uniform1f(at.time, light.time);
    gl.uniform1f(at.warmth, light.warmth);
    gl.uniform3fv(at.tone, light.tone);
    gl.uniform3fv(at.page, light.page);
    gl.uniform3fv(at.dawn, light.dawn);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
}
let frame = 0, last = 0;
const moving = () => light?.canvas.isConnected && allowed('nvLight') && !document.hidden;
function run(now) {
    frame = 0;
    if (!moving()) return;
    if (now - last > 30) {
        light.time += (Math.min(now - last, 100) / 1000) * (shell().dataset.nvEffects === 'calm' ? 0.4 : 1);
        last = now;
        draw();
    }
    frame = requestAnimationFrame(run);
}
function wake() {
    const place = $('.nv-ambient');
    if (!light || !place || light.gl.isContextLost()) return;
    if (light.canvas.parentNode !== place) place.replaceChildren(light.canvas); // the page kept for "back" holds an empty copy
    readTheme();
    if (moving()) frame ||= requestAnimationFrame(run); else draw(true);
}
document.addEventListener('visibilitychange', wake);
addEventListener('resize', () => light?.canvas.isConnected && !moving() && draw(true));
less.addEventListener('change', wake);

/* The dashboard: the picture and the words follow the service in focus */
let wanted = 0;
function show(index) {
    const words = document.querySelectorAll('[data-nv-now]');
    if (!words[index] || !words[index].hidden) return;
    words.forEach((box, i) => { box.hidden = i !== index; });
    const scene = $('.nv-scene'), before = $('[data-nv-lay]:not([hidden])', scene), next = $(`[data-nv-lay="${index}"]`, scene);
    if (next) {
        before?.classList.remove('is-in');
        next.hidden = false;
        $('.nv-beam', scene).before(next);
        next.classList.add('is-in');
        // The old picture stays under the new one until that has faded in.
        setTimeout(() => scene.querySelectorAll('[data-nv-lay]:not([hidden])').forEach((lay) => { lay.hidden = lay !== scene.querySelector('.nv-beam').previousElementSibling; }), still() ? 0 : 1050);
        const img = $('img', next);
        img.loading = 'eager';
    }
    mark(index);
    wake();
}
const mark = (index) => document.querySelectorAll('[data-nv-mine]').forEach((card) => card.classList.toggle('is-on', Number(card.dataset.nvMine) === index));
function hint(event) {
    const card = event.target.closest?.('[data-nv-mine]');
    clearTimeout(wanted);
    if (card) wanted = setTimeout(() => show(Number(card.dataset.nvMine)), event.type === 'focusin' ? 0 : 220);
}
document.addEventListener('pointerover', (event) => event.pointerType === 'mouse' && hint(event));
document.addEventListener('focusin', hint);

/* Cards lean a little towards the pointer, and light follows it */
let leaning = null;
function rest() {
    leaning?.classList.remove('is-lean');
    leaning = null;
}
document.addEventListener('pointermove', (event) => {
    const able = event.pointerType === 'mouse' && allowed('nvCards') && shell().dataset.nvEffects === 'full';
    const card = able ? event.target.closest?.('a.nv-card, .nv-feat') : null;
    if (card !== leaning) {
        rest();
        leaning = card;
        card?.classList.add('is-lean');
    }
    const art = card && $('.nv-art', card);
    if (!art) return;
    const box = art.getBoundingClientRect(), x = Math.min(1, Math.max(0, (event.clientX - box.left) / box.width)), y = Math.min(1, Math.max(0, (event.clientY - box.top) / box.height));
    for (const [name, value] of [['mx', `${x * 100}%`], ['my', `${y * 100}%`], ['ry', `${(x - 0.5) * 7}deg`], ['rx', `${(0.5 - y) * 6}deg`]]) art.style.setProperty(`--nv-${name}`, value);
}, { passive: true });
document.addEventListener('pointerleave', rest);

/* From page to page. Livewire swaps the page at once, so the picture is carried over by a copy that flies to its new place. */
let from = null, carried = null, left = false;
document.addEventListener('click', (event) => { from = event.target.closest?.('a[wire\\:navigate]') ?? null; }, true);
document.addEventListener('livewire:navigating', () => {
    rest();
    left = true;
    const img = from && $('.nv-art img', from), box = img?.getBoundingClientRect();
    carried = img && allowed('nvPages') && box.width ? { src: img.src, box, radius: getComputedStyle(img.parentNode).borderRadius } : null;
    from = null;
});
function arrive() {
    const page = $('.nv-main');
    if (!page || !allowed('nvPages')) { carried = null; return; }
    const target = $('.nv-scene > .nv-art:not([hidden]) img, .nv-sum > .nv-art img', page), ease = 'cubic-bezier(.22,.8,.24,1)';
    for (const child of page.children) child.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 420, easing: 'ease' });
    if (carried && target?.src === carried.src) {
        const scene = target.closest('.nv-scene, .nv-sum'), to = scene.getBoundingClientRect(), copy = Object.assign(new Image(), { src: carried.src, alt: '' });
        const at = (box, radius, opacity) => ({ left: `${box.left}px`, top: `${box.top}px`, width: `${box.width}px`, height: `${box.height}px`, borderRadius: radius, opacity });
        Object.assign(copy.style, { position: 'fixed', objectFit: 'cover', maxWidth: 'none', zIndex: 15, pointerEvents: 'none' });
        shell().append(copy);
        const fly = copy.animate([at(carried.box, carried.radius, 1), { ...at(to, '0px', 1), offset: 0.7 }, at(to, '0px', 0)], { duration: 760, easing: ease });
        fly.finished.catch(() => {}).then(() => copy.remove());
    }
    carried = null;
}

/* The bar gets a ground of its own once the page is scrolled */
const bar = () => $('.nv-header')?.classList.toggle('is-on', scrollY > 30);
addEventListener('scroll', bar, { passive: true });

/* The visitor's "Stop movement" and Theme Studio's preview change the shell itself */
const watch = new MutationObserver(wake);
function start() {
    if (!shell()) return;
    watch.disconnect();
    watch.observe(shell(), { attributes: true, attributeFilter: ['data-nv-effects'] });
    bar();
    mark(0);
    wake();
    if (left) arrive();
    left = false;
}
document.addEventListener('livewire:navigated', start);
start(); // a module runs when the page is read, also when Livewire has already said so
