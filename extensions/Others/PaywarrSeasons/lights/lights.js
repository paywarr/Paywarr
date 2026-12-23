/* The Northern Lights calendar. The server decides what a door gives and answers with it; this file only shows the answer. */
(() => {
    'use strict';
    const root = document.documentElement, body = document.body, $ = (q, at = document) => at.querySelector(q), $$ = (q, at = document) => [...at.querySelectorAll(q)];
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const mood = () => still.matches ? 'off' : root.dataset.motion;
    const keep = (key, value) => { try { if (value === undefined) return localStorage.getItem(key); localStorage.setItem(key, value); } catch (e) { return null; } };
    const preview = body.dataset.preview ? JSON.parse(body.dataset.preview) : null;
    const ART = { days: 'sun', requests: 'gift', discount: 'tag', code: 'key', friend: 'bird', note: 'candle' };
    const TONES = { common: [255, 226, 184], uncommon: [102, 227, 154], rare: [90, 170, 255], epic: [196, 120, 255], legendary: [255, 184, 60] };
    const pic = (name) => body.dataset.files + name + '.webp';
    const RANK = ['common', 'uncommon', 'rare', 'epic', 'legendary'];
    const rnd = (a, b) => a + Math.random() * (b - a);

    /* ---------- Sound: a music box, made here, off until someone turns it on ---------- */
    let ear = null;
    const loud = () => keep('paywarr-calendar-sound') === 'on';
    const pluck = (note, after = 0, level = .16) => {
        if (!loud()) return;
        ear ??= new AudioContext();
        ear.resume();
        const at = ear.currentTime + after, hz = 440 * 2 ** ((note - 69) / 12);
        [[1, level], [3.01, level * .3], [5.4, level * .12]].forEach(([times, gain]) => {
            const tone = ear.createOscillator(), vol = ear.createGain();
            tone.frequency.value = hz * times;
            vol.gain.setValueAtTime(0, at); vol.gain.linearRampToValueAtTime(gain, at + .004); vol.gain.exponentialRampToValueAtTime(.0001, at + 1.8 / times);
            tone.connect(vol).connect(ear.destination); tone.start(at); tone.stop(at + 2);
        });
    };
    const sweep = (after, long, from, to, level) => {
        if (!loud()) return;
        ear ??= new AudioContext(); ear.resume();
        const at = ear.currentTime + after, noise = ear.createBufferSource(), pass = ear.createBiquadFilter(), vol = ear.createGain(), data = ear.createBuffer(1, ear.sampleRate * long | 0, ear.sampleRate);
        const wave = data.getChannelData(0); for (let i = 0; i < wave.length; i++) wave[i] = Math.random() * 2 - 1;
        noise.buffer = data; pass.type = 'bandpass'; pass.Q.value = 1.4; pass.frequency.setValueAtTime(from, at); pass.frequency.exponentialRampToValueAtTime(to, at + long);
        vol.gain.setValueAtTime(.0001, at); vol.gain.exponentialRampToValueAtTime(level, at + long * (to > from ? .92 : .06)); vol.gain.exponentialRampToValueAtTime(.0001, at + long);
        noise.connect(pass).connect(vol).connect(ear.destination); noise.start(at);
    };
    const TUNES = { common: [72, 76, 79], uncommon: [72, 76, 79, 84], rare: [74, 77, 81, 86, 89], epic: [71, 74, 79, 83, 86, 91], legendary: [67, 72, 76, 79, 84, 88, 91, 96] };

    /* ---------- Snow: one canvas, asleep when nobody looks ---------- */
    const snow = (() => {
        const canvas = document.createElement('canvas'), g = canvas.getContext('2d');
        canvas.className = 'snowfall'; canvas.setAttribute('aria-hidden', 'true');
        let flakes = [], frame = 0, last = 0, w = 0, h = 0, stopped = false;
        const size = () => {
            const dpr = Math.min(devicePixelRatio || 1, 1.5), much = { calm: .5, normal: 1, lots: 1.8 }[body.dataset.snow] * (mood() === 'calm' ? .4 : 1);
            w = innerWidth; h = innerHeight; canvas.width = w * dpr; canvas.height = h * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
            flakes = Array.from({ length: Math.min(150, w * h / 13000) * much | 0 }, () => ({ x: rnd(0, w), y: rnd(0, h), r: rnd(1, 3.6), s: rnd(12, 40), a: rnd(0, 7), o: rnd(.35, .9) }));
        };
        const draw = (t) => {
            frame = requestAnimationFrame(draw);
            const dt = Math.min(.05, (t - last) / 1000 || 0); last = t;
            g.clearRect(0, 0, w, h); g.fillStyle = '#fff';
            for (const f of flakes) {
                f.y += f.s * dt * (.6 + f.r / 4); f.x += Math.sin(t / 1900 + f.a) * f.r * 6 * dt;
                if (f.y > h + 5) { f.y = -5; f.x = rnd(0, w); }
                g.globalAlpha = f.o; g.beginPath(); g.arc(f.x, f.y, f.r, 0, 7); g.fill();
            }
        };
        const set = () => {
            cancelAnimationFrame(frame); frame = 0;
            if (mood() === 'off' || document.hidden || stopped) { if (mood() === 'off') canvas.remove(); return; }
            if (!canvas.isConnected) body.append(canvas);
            size(); last = 0; frame = requestAnimationFrame(draw);
        };
        addEventListener('resize', set); document.addEventListener('visibilitychange', set);
        return { set, hold: (yes) => { stopped = yes; set(); } };
    })();

    /* ---------- The sky: northern lights, mountains and firs, drawn by the graphics card ---------- */
    const SKIES = {
        aurora: [[.012, .024, .075], [.07, .20, .34], [.10, .95, .58], [.46, .20, .95], [.50, .95, .85]],
        ember: [[.050, .012, .030], [.34, .10, .10], [1, .56, .20], [.86, .14, .30], [1, .76, .42]],
        frost: [[.008, .040, .090], [.10, .30, .44], [.40, .86, 1], [.32, .46, 1], [.75, .95, 1]],
    };
    const SHADER = `precision highp float; uniform vec2 S, M, A; uniform float T, P, B, E, Y; uniform vec3 c0, c1, c2, c3, c4, K;
float h(vec2 p) { p = fract(p * vec2(123.34, 456.21)); p += dot(p, p + 45.32); return fract(p.x * p.y); }
float n(vec2 p) { vec2 i = floor(p), f = fract(p); f = f * f * (3. - 2. * f); return mix(mix(h(i), h(i + vec2(1, 0)), f.x), mix(h(i + vec2(0, 1)), h(i + vec2(1, 1)), f.x), f.y); }
float f4(vec2 p) { float v = 0., a = .5; for (int i = 0; i < 4; i++) { v += a * n(p); p = p * 2.03 + 7.1; a *= .5; } return v / .9375; }
float ridge(float x, float s) { float v = 0., a = .5; for (int i = 0; i < 6; i++) { v += a * (1. - abs(2. * n(vec2(x, s)) - 1.)); x = x * 2.07 + 3.3; a *= .47; } return v; }
vec3 curtain(vec2 u, float i, vec3 a, vec3 b, float k) {
    float line = .50 + .11 * i + (f4(vec2(u.x * 1.15 + i * 9.7 + T * .022, T * .02 + i)) - .5) * .62, d = u.y - line;
    float fold = u.x * 13. + 5. * n(vec2(u.x * 2.3 + T * .05, i * 3. + T * .06)), ray = pow(f4(vec2(fold, T * .12 + i * 5.)), 2.2) * 2.9 + .16;
    float soft = d > 0. ? exp(-d * (3.4 + 1.5 * n(vec2(fold * .4, 2.)))) : exp(d * 26.);
    return mix(a, b, smoothstep(.02, .42, d)) * soft * ray * k * (.55 + .7 * n(vec2(u.x * .9 - T * .03, i + 4.)));
}
float firs(vec2 u, float f, float base, float tall, float s) {
    float m = 0.; for (int j = -1; j < 2; j++) { float c = floor(u.x * f) + float(j), r = h(vec2(c, s)), x = (u.x * f - c - .5 - (r - .5) * .7) / f, t = tall * (.45 + r * .75), y = (u.y - base) / t;
        if (y > -.6 && y < 1.) { float saw = fract(y * (6. + r * 3.)), w = t * (.225 * (1. - y) * (1.12 - .46 * saw) + .004); m = max(m, smoothstep(.0022, 0., abs(x) - w)); } } return m; }
void main() {
    vec2 q = gl_FragCoord.xy / S, u = vec2((q.x - .5) * S.x / S.y, q.y); float wide = S.x / S.y;
    vec3 c = mix(c1, c0, smoothstep(.15, .85, q.y)); vec2 g = u * 170.; float r = h(floor(g)); c += step(.988, r) * smoothstep(.42, .0, length(fract(g) - .5)) * (.35 + .65 * sin(T * (1. + r * 3.) + r * 90.)) * smoothstep(.3, .7, q.y) * .85;
    vec2 v = u + vec2(M.x * .012, 0.); vec3 glow = curtain(v, 0., c2, c3, .95) + curtain(v * vec2(1.25, 1.) + 3.1, 1., mix(c2, c4, .5), c3, .75) + curtain(v * vec2(.8, 1.) + 7.7, 2., c4, c3, .45);
    glow = mix(glow, vec3(1., .64, .24) * dot(glow, vec3(.30, .55, .35)) * 1.5 + glow * vec3(.35, .10, .22), E * .9); c += glow * (.62 + .25 * P + B * .7 + E * .5);
    vec2 sp = vec2(wide * .5 - (wide > 1. ? .56 : .11), .89); vec2 sd = u - sp; float far = length(sd), beam = exp(-abs(sd.x) * 210.) * exp(-abs(sd.y) * 15.) + exp(-abs(sd.y) * 210.) * exp(-abs(sd.x) * 15.);
    c += vec3(1., .86, .6) * (.0011 / (far * far + .00035) * .34 + beam * .9) * (.22 + P * .85 + E * 1.4) * (.93 + .07 * sin(T * 2.3));
    float up = Y * .10; vec3 air = c1 * 1.15 + (glow * .10);
    for (int i = 0; i < 3; i++) { float k = float(i), x = u.x * (2.1 + k * .5) + k * 5.3 + M.x * .02 * (k + 1.) + 11., s = k * 3.7 + 1., top = .235 - k * .062 + up * (k + 1.) * .5 + pow(ridge(x, s), 1.5) * (.34 - k * .07);
        if (u.y < top) { float depth = top - u.y, warp = f4(vec2(x * 5., u.y * 9. + k)) - .5, face = ridge(x + warp * .22 + depth * .9, s) - ridge(x + warp * .22 + depth * .9 - .05, s);
            float snow = smoothstep(.17, .015, depth + warp * .16), lit = smoothstep(-.05, .06, face); vec3 rock = mix(c0 * 1.6, c1 * .5, .5 - k * .16) * (.7 + .5 * lit);
            vec3 white = mix(c1 * .75, c1 * .8 + c2 * .22 + glow * .12 + .20, lit); c = mix(rock, white, snow * (.92 - k * .12)); c = mix(c, air, smoothstep(.03, .26, depth) * (.86 - k * .16)); } }
    vec3 dark = c0 * .55; float hill = .118 + up + .02 * sin(u.x * 3.1 + 1.);
    c = mix(c, mix(dark * 1.7, air, .30), firs(u + vec2(M.x * .035, 0.), 15., hill, .155, 1.)); c = mix(c, c1 * .55 + glow * .05, smoothstep(.10, -.02, u.y - hill) * .6);
    c = mix(c, dark, firs(u + vec2(M.x * .06, 0.), 8.5, hill - .055, .235, 5.)); float gr = hill - .055 + .013 * sin(u.x * 5.) + .008 * n(vec2(u.x * 9., 1.)); if (u.y < gr) { float d = gr - u.y; c = mix(c1 * .75 + c2 * .10 + .05, c0 * .9, smoothstep(0., .11, d)) * (.85 + .3 * n(vec2(u.x * 7., u.y * 40.))); }
    vec2 bd = u - vec2((A.x - .5) * wide, A.y); float bl = length(bd), an = atan(bd.y, bd.x); c += K * B * (exp(-bl * 3.2) * .85 + exp(-bl * 1.5) * .34 * pow(.5 + .5 * sin(an * 9. + T * .5) * sin(an * 5. - T * .33), 3.));
    c = c / (1. + max(max(c.r, c.g), c.b) * .32); c += (h(gl_FragCoord.xy + fract(T)) - .5) / 160.; gl_FragColor = vec4(c, 1.);
}`;
    const sky = (() => {
        const canvas = $('canvas.sky'), gl = canvas.getContext('webgl', { alpha: false, antialias: false, powerPreference: 'low-power' });
        const state = { burst: 0, eve: 0, at: [.5, .55], tint: [1, .7, .3], x: 0, lit: body.dataset.lit / 24 };
        let frame = 0, last = 0, at = {}, time = 40, lean = 0;
        if (!gl) { canvas.remove(); return { state, set() {}, to: () => Promise.resolve() }; }
        const make = (type, text) => { const it = gl.createShader(type); gl.shaderSource(it, text); gl.compileShader(it); return it; }, program = gl.createProgram();
        gl.attachShader(program, make(gl.VERTEX_SHADER, 'attribute vec2 p; void main() { gl_Position = vec4(p, 0, 1); }')); gl.attachShader(program, make(gl.FRAGMENT_SHADER, SHADER)); gl.linkProgram(program);
        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) { console.warn(gl.getShaderInfoLog(gl.getAttachedShaders(program)[1])); canvas.remove(); return { state, set() {} }; }
        gl.useProgram(program); gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW); gl.enableVertexAttribArray(0); gl.bindAttribLocation(program, 0, 'p'); gl.vertexAttribPointer(gl.getAttribLocation(program, 'p'), 2, gl.FLOAT, false, 0, 0);
        for (const name of ['S', 'M', 'A', 'T', 'P', 'B', 'E', 'Y', 'c0', 'c1', 'c2', 'c3', 'c4', 'K']) at[name] = gl.getUniformLocation(program, name);
        const paint = () => {
            lean += (state.x - lean) * .06;
            gl.uniform2f(at.S, canvas.width, canvas.height); gl.uniform2f(at.M, lean, 0); gl.uniform2f(at.A, state.at[0], 1 - state.at[1]); gl.uniform1f(at.T, time); gl.uniform1f(at.P, state.lit); gl.uniform1f(at.B, state.burst); gl.uniform1f(at.E, state.eve); gl.uniform1f(at.Y, Math.min(1, scrollY / 900)); gl.uniform3fv(at.K, state.tint);
            (SKIES[root.dataset.light] || SKIES.aurora).forEach((c, i) => gl.uniform3fv(at['c' + i], c)); gl.drawArrays(gl.TRIANGLES, 0, 3);
        };
        const tick = (t) => { frame = requestAnimationFrame(tick); const gap = mood() === 'calm' ? 80 : 30; if (t - last < gap) return; time += Math.min(.1, (t - last) / 1000) * (mood() === 'calm' ? .5 : 1); last = t; paint(); };
        const set = () => {
            cancelAnimationFrame(frame); const k = Math.min(1, 1280 / innerWidth) * (innerWidth < 700 ? 1.1 : .8); canvas.width = innerWidth * k; canvas.height = innerHeight * k; gl.viewport(0, 0, canvas.width, canvas.height);
            paint(); if (mood() !== 'off' && !document.hidden) frame = requestAnimationFrame(tick);
        };
        addEventListener('resize', set); document.addEventListener('visibilitychange', set); canvas.addEventListener('webglcontextlost', () => { cancelAnimationFrame(frame); canvas.remove(); });
        return { state, set, paint };
    })();
    /* A value of the sky glides to another. */
    const glide = (key, to, ms) => { const from = sky.state[key], begin = performance.now(), id = (glide[key] = (glide[key] || 0) + 1); if (mood() === 'off') { sky.state[key] = to; sky.paint?.(); return; } const step = (now) => { if (glide[key] !== id) return; const t = Math.min(1, (now - begin) / ms); sky.state[key] = from + (to - from) * (1 - (1 - t) ** 3); if (t < 1) requestAnimationFrame(step); }; requestAnimationFrame(step); };

    /* ---------- The pointer: the sky leans, a door turns to look ---------- */
    addEventListener('pointermove', (e) => {
        if (mood() !== 'full' || e.pointerType === 'touch') return;
        sky.state.x = e.clientX / innerWidth * 2 - 1;
        if (stage.open) { stage.style.setProperty('--x', sky.state.x.toFixed(3)); stage.style.setProperty('--y', (e.clientY / innerHeight * 2 - 1).toFixed(3)); return; }
        const door = e.target.closest?.('.door'); if (tilt.on && tilt.on !== door) { tilt.on.style.removeProperty('--x'); tilt.on.style.removeProperty('--y'); }
        tilt.on = door; if (!door) return;
        const box = door.getBoundingClientRect(); door.style.setProperty('--x', ((e.clientX - box.left) / box.width * 2 - 1).toFixed(2)); door.style.setProperty('--y', ((e.clientY - box.top) / box.height * 2 - 1).toFixed(2));
    }, { passive: true });
    const tilt = { on: null };

    /* ---------- The stage ---------- */
    const stage = $('.stage'), set = $('.set', stage), canvas = $('canvas', stage), g = canvas.getContext('2d');
    let bits = [], tone = TONES.common, frame = 0, hurry = null, run = 0, busy = false, rain = 0;
    /* One soft light, tinted once for each colour: cheap to draw by the hundred. */
    const glows = {};
    const glow = (rgb) => glows[rgb] ??= (() => { const c = document.createElement('canvas'), p = c.getContext('2d'); c.width = c.height = 64; const l = p.createRadialGradient(32, 32, 0, 32, 32, 32); l.addColorStop(0, '#fff'); l.addColorStop(.16, `rgba(${rgb},.95)`); l.addColorStop(.42, `rgba(${rgb},.26)`); l.addColorStop(1, `rgba(${rgb},0)`); p.fillStyle = l; p.fillRect(0, 0, 64, 64); return c; })();
    const heart = () => { const b = set.getBoundingClientRect(); return [b.left + b.width / 2, b.top + b.height * .46, b.width]; };
    const paint = () => {
        if (frame) return;
        const dpr = Math.min(devicePixelRatio || 1, 1.5), w = innerWidth, h = innerHeight; canvas.width = w * dpr; canvas.height = h * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
        let last = 0;
        const draw = (t) => {
            const dt = Math.min(.04, (t - last) / 1000 || .016); last = t; g.clearRect(0, 0, w, h); g.globalCompositeOperation = 'lighter';
            if (rain > 0) { rain -= dt; if (Math.random() < .7) bits.push({ x: rnd(0, w), y: -10, vx: rnd(-14, 14), vy: rnd(60, 190), r: rnd(3, 13), life: 6, full: 6, rgb: Math.random() < .3 ? [255, 244, 214] : tone, fall: 1, spin: rnd(2, 6) }); }
            for (const b of bits) {
                b.life -= dt;
                if (b.to) { const k = 1 - Math.max(0, b.life / b.full), e = k * k * k; b.px = b.x; b.py = b.y; b.x = b.fx + (b.to[0] - b.fx) * e + Math.cos(b.a + k * 4) * b.far * k * (1 - k) * 1.2; b.y = b.fy + (b.to[1] - b.fy) * e + Math.sin(b.a + k * 4) * b.far * k * (1 - k) * 1.2; }
                else { const drag = b.fall ? .1 : 1.9; b.vx *= 1 - drag * dt; b.vy *= 1 - drag * dt; if (!b.fall) b.vy += 58 * dt; b.px = b.x; b.py = b.y; b.x += (b.vx + Math.sin(t / 500 + b.r) * 12) * dt; b.y += b.vy * dt; }
                const fade = Math.min(1, b.life / b.full * 2.4) * (b.spin ? .55 + .45 * Math.sin(t / 1000 * b.spin + b.r * 9) : 1), speed = Math.hypot(b.x - b.px, b.y - b.py), tail = Math.min(2.6, 34 / speed); g.globalAlpha = Math.max(0, fade);
                if (speed > 5) { g.strokeStyle = `rgb(${b.rgb})`; g.lineWidth = b.r * .22; g.lineCap = 'round'; g.beginPath(); g.moveTo(b.x - (b.x - b.px) * tail, b.y - (b.y - b.py) * tail); g.lineTo(b.x, b.y); g.stroke(); }
                g.drawImage(glow(b.rgb), b.x - b.r, b.y - b.r, b.r * 2, b.r * 2);
            }
            bits = bits.filter((b) => b.life > 0 && b.y < h + 30);
            frame = bits.length || rain > 0 ? requestAnimationFrame(draw) : (g.clearRect(0, 0, w, h), 0);
        };
        frame = requestAnimationFrame(draw);
    };
    const few = innerWidth < 700 ? .55 : 1;
    const gather = (n, ms) => { const [x, y, w] = heart(); for (let i = 0; i < n * few; i++) { const a = rnd(0, 6.283), far = rnd(w * .7, w * 1.9), life = rnd(.45, 1) * ms / 1000; bits.push({ a, far, fx: x + Math.cos(a) * far, fy: y + Math.sin(a) * far, x: x + Math.cos(a) * far, y: y + Math.sin(a) * far, to: [x, y], r: rnd(3, 9), life, full: life, rgb: i % 3 ? tone : [255, 244, 214] }); } paint(); };
    const burst = (n, force) => { const [x, y, w] = heart(); for (let i = 0; i < n * few; i++) { const a = rnd(0, 6.283), v = rnd(.12, 1) ** 1.4 * force, life = rnd(.9, 2.8); bits.push({ x: x + Math.cos(a) * w * .08, y: y + Math.sin(a) * w * .1, vx: Math.cos(a) * v, vy: Math.sin(a) * v - 60, r: rnd(3, 14), life, full: life, rgb: i % 4 ? tone : [255, 246, 222], spin: i % 5 ? 0 : 7 }); } paint(); };

    /* A step that Skip can finish: every animation jumps to its end and every pause is over. */
    const wait = (ms) => new Promise((done) => { if (hurry.aborted) return done(); const id = setTimeout(done, ms); hurry.addEventListener('abort', () => { clearTimeout(id); done(); }, { once: true }); });
    const move = (el, frames, ms, more = {}) => {
        const play = el.animate(frames, { duration: ms, easing: 'cubic-bezier(.16,.84,.3,1)', fill: 'both', ...more });
        if (hurry.aborted) play.finish(); else hurry.addEventListener('abort', () => play.finish(), { once: true });
        return play.finished.catch(() => {});
    };

    const dress = (day) => {
        stage.getAnimations({ subtree: true }).forEach((a) => a.cancel());
        cancelAnimationFrame(frame); frame = 0; bits = []; rain = 0; g.clearRect(0, 0, innerWidth, innerHeight);
        delete stage.dataset.rarity; delete stage.dataset.gift; stage.dataset.day = day;
        $('.gate .frame').src = pic('frame-' + day); $$('.gate .leaf img').forEach((img) => { img.src = pic('leaf-' + day); }); stage.style.setProperty('--leaf', `url('${pic('leaf-' + day)}')`);
        $$('.told p:not(.rarity, .code, .more), .told h2, .rarity .name').forEach((el) => { el.textContent = ''; }); $$('.pips i').forEach((i) => i.classList.remove('on'));
        $('.told .code').hidden = $('.told .more').hidden = $('.next-door').hidden = true;
        stage.classList.remove('has-prize'); stage.classList.add('is-playing'); stage.classList.toggle('is-eve', +day === 24); body.classList.add('is-staged');
        if (!stage.open) stage.showModal();
        $('.pass').focus();
    };
    const tell = (card) => {
        stage.dataset.rarity = card.rarity; stage.dataset.gift = card.type; tone = TONES[card.rarity]; sky.state.tint = tone.map((v) => (v / 255) ** 1.6);
        $('.prize .rank').src = pic('rank-' + card.rarity); $$('.prize .icon').forEach((img) => { img.src = pic('gift-' + (ART[card.type] || 'gift')); }); $('.prize b').textContent = card.big === '1' ? '' : card.big;
        for (const [q, text] of [['.rarity .name', card.rarityName], ['h2', card.name], ['.value', card.value], ['.text', card.text], ['.got', card.got]]) $('.told ' + q).textContent = text;
        $$('.pips i').forEach((i, at) => i.classList.toggle('on', at <= RANK.indexOf(card.rarity)));
        $('.told .code').hidden = !card.code; $('.told code').textContent = card.code; $('.told [data-copy]').dataset.copy = card.code;
        $('.told .more').hidden = !card.link; if (card.link) { $('.told .more a').href = card.link; $('.told .more a').textContent = card.linkText; }
    };

    /* What each gift does as it comes out; the rarity decides how much happens round it. */
    const ENTER = {
        days: (icon) => move(icon, [{ transform: 'translateY(90%) rotate(-200deg) scale(.3)' }, { transform: 'rotate(18deg) scale(1.08)', offset: .72 }, { transform: 'none' }], 1300),
        requests: (icon) => move(icon, [{ transform: 'translateY(-150%) rotate(-14deg)' }, { transform: 'translateY(0) scaleY(.86)', offset: .5 }, { transform: 'translateY(-12%) rotate(3deg)', offset: .72 }, { transform: 'none' }], 1150),
        discount: (icon) => move(icon, [{ transform: 'translateY(-150%) rotate(50deg)' }, { transform: 'rotate(-24deg)', offset: .4 }, { transform: 'rotate(13deg)', offset: .62 }, { transform: 'rotate(-6deg)', offset: .82 }, { transform: 'none' }], 1600, { easing: 'ease-in-out' }),
        code: (icon) => move(icon, [{ transform: 'translateX(-170%) rotate(-90deg)' }, { transform: 'rotate(-90deg)', offset: .5 }, { transform: 'rotate(-90deg)', offset: .6 }, { transform: 'rotate(12deg)', offset: .84 }, { transform: 'none' }], 1500),
        friend: (icon, two) => Promise.all([move(icon, [{ transform: 'translate(-240%, -90%) rotate(28deg)' }, { transform: 'none' }], 1300), move(two, [{ transform: 'translate(240%, -120%) scaleX(-1) rotate(28deg)' }, { transform: 'scaleX(-1)' }], 1500)]),
        note: (icon) => move(icon, [{ opacity: 0, filter: 'brightness(.1)' }, { opacity: 1, filter: 'brightness(2.4)', offset: .5 }, { opacity: 1, filter: 'none' }], 1300),
    };

    const perform = async (day, answer, from) => {
        const mine = ++run, skip = new AbortController(), kind = mood(), eve = +day === 24;
        hurry = skip.signal; stage.skip = () => skip.abort();
        busy = true; dress(day);
        const gate = $('.gate'), [left, right] = $$('.gate .leaf'), halo = $('.gate .halo'), inside = $('.gate .in'), seam = $('.seam'), prize = $('.prize'), rank = $('.rank', prize), icons = $$('.icon', prize), big = $('.prize b'), told = $('.told'), flash = $('.flash'), rings = $$('.ring');
        const hide = (el) => move(el, [{ opacity: 0 }, { opacity: 0 }], 0);
        hide(prize); hide(told);
        let waiting = [];
        if (kind === 'full') {
            /* The door leaves its place in the hall and comes to you. */
            const to = set.getBoundingClientRect();
            sweep(0, .7, 300, 1400, .05); [36, 43].forEach((note, i) => pluck(note, i * .3, .14));
            await move(gate, [from ? { transform: `translate(${from.left + from.width / 2 - to.left - to.width / 2}px, ${from.top + from.height / 2 - to.top - to.height / 2}px) scale(${from.width / to.width})` } : { transform: 'scale(.6)', opacity: 0 }, { transform: 'none', opacity: 1 }], 820);
            waiting = [seam.animate([{ opacity: .12 }, { opacity: .55 }], { duration: 620, direction: 'alternate', iterations: Infinity, easing: 'ease-in-out' }), halo.animate([{ opacity: .15 }, { opacity: .5 }], { duration: 620, direction: 'alternate', iterations: Infinity, easing: 'ease-in-out' })];
        }
        let card;
        try { [card] = await Promise.all([answer, kind === 'full' ? wait(420) : null]); } catch (e) {
            waiting.forEach((a) => a.cancel()); if (mine !== run) return;
            /* It stays shut: a short refusal, then why. */
            if (kind === 'full') move(gate, [0, -9, 8, -5, 3, 0].map((x) => ({ transform: `translateX(${x}px)` })), 420, { easing: 'linear' });
            told.getAnimations().forEach((a) => a.cancel()); $('.told h2').textContent = e.message; stage.classList.remove('is-playing'); $('.done').focus(); busy = false;
            return;
        }
        if (mine !== run) return;
        tell(card); hide(told);
        const level = RANK.indexOf(card.rarity), grand = level >= 3 || eve, two = card.type === 'friend';
        const mid = heart(); sky.state.at = [mid[0] / innerWidth, mid[1] / innerHeight];
        waiting.forEach((a) => a.cancel());
        if (kind === 'off' || kind === 'calm') {
            const ms = kind === 'off' ? 0 : 900;
            if (two) move(icons[1], [{ transform: 'scaleX(-1)' }, { transform: 'scaleX(-1)' }], 0);
            glide('burst', .4, 1200); move(inside, [{ opacity: 0 }, { opacity: 1 }], ms); move(gate, [{ opacity: 1 }, { opacity: .16 }], ms, { delay: ms / 2 });
            move(left, [{ transform: 'none' }, { transform: 'rotateY(-104deg)' }], ms, { easing: 'ease-in-out' }); if (eve) move(right, [{ transform: 'none' }, { transform: 'rotateY(104deg)' }], ms, { easing: 'ease-in-out' });
            move(told, [{ opacity: 0 }, { opacity: 1 }], ms * .8, { delay: ms * .7 }); await move(prize, [{ opacity: 0 }, { opacity: 1 }], ms * .8, { delay: ms * .6 });
        } else {
            /* It gathers light: the rarer, the longer it holds its breath. */
            const charge = eve ? 2300 : [260, 480, 850, 1300, 1900][level];
            glide('burst', .16 + level * .09, charge); if (eve) glide('eve', 1, charge);
            gather(18 + level * 34 + (eve ? 110 : 0), charge + 250); sweep(0, charge / 1000 + .1, 180, 900 + level * 900, .03 + level * .014);
            move(seam, [{ opacity: .2 }, { opacity: 1 }], charge, { easing: 'ease-in' }); move(halo, [{ opacity: .3, transform: 'scale(.8)' }, { opacity: 1, transform: 'scale(1.1)' }], charge, { easing: 'ease-in' });
            if (level >= 2 || eve) for (let i = 0; i < 1 + level - 2 + (eve ? 1 : 0); i++) pluck(31 + i * 2, i * charge / 3400, .2);
            await move(gate, Array.from({ length: 13 }, (_, i) => ({ transform: `translate(${(i % 2 ? 1 : -1) * i * (.10 + level * .13)}px, ${(i % 3 - 1) * i * level * .06}px) scale(${1 + i * .0035 * (1 + level)})` })), charge, { easing: 'ease-in' });
            /* And gives way. */
            move(flash, [{ opacity: 0 }, { opacity: .22 + level * .13 + (eve ? .15 : 0), offset: .12 }, { opacity: 0 }], 800 + level * 130, { easing: 'ease-out' });
            rings.slice(0, level >= 1 || eve ? 2 : 1).forEach((ring, i) => move(ring, [{ opacity: .95, transform: 'scale(.3)' }, { opacity: 0, transform: `scale(${2.2 + level * .7})` }], 900 + i * 340, { delay: i * 130, easing: 'cubic-bezier(.1,.7,.3,1)' }));
            burst(40 + level * 75 + (eve ? 150 : 0), 520 + level * 210); sweep(0, .8 + level * .2, 2400, 140, .11 + level * .02); pluck(28, 0, .3);
            glide('burst', .75 + level * .2, 260); setTimeout(() => { if (mine === run) glide('burst', .20 + level * .11, 2200); }, 420);
            move(seam, [{ opacity: 1 }, { opacity: 0 }], 260); move(inside, [{ opacity: 1 }, { opacity: 1 }], 0);
            move(left, [{ transform: 'none' }, { transform: 'rotateY(-128deg)', offset: .6 }, { transform: 'rotateY(-112deg)' }], 900); if (eve) move(right, [{ transform: 'none' }, { transform: 'rotateY(128deg)', offset: .6 }, { transform: 'rotateY(112deg)' }], 900);
            if (level >= 2 || eve) move(set, [0, 9, -8, 6, -4, 2, 0].map((x, i) => ({ transform: `translate(${x * level * .45}px, ${(i % 2 ? -1 : 1) * x * level * .22}px)` })), 480, { easing: 'linear' });
            await wait(330);
            /* You go in through it; the gift comes the other way. */
            move(gate, [{ transform: `scale(${1 + .045 * (1 + level)})`, opacity: 1, filter: 'blur(0)' }, { transform: 'scale(2.5)', opacity: 0, filter: 'blur(7px)' }], 950, { easing: 'cubic-bezier(.5,.05,.4,1)' });
            [...icons, big].forEach(hide); stage.classList.add('has-prize');
            move(prize, [{ opacity: 0 }, { opacity: 1 }], 280, { delay: 170 });
            const turns = [0, 180, 360, 540, 720][level];
            await move(rank, [{ transform: `scale(.12) rotateY(${-turns}deg)` }, { transform: 'scale(1.09) rotateY(0)', offset: .74 }, { transform: 'none' }], 780 + level * 150, { delay: 170 });
            TUNES[eve ? 'legendary' : card.rarity].forEach((note, i) => pluck(note, i * .11, .15)); burst(16 + level * 26, 330 + level * 70);
            icons.forEach((icon) => { icon.getAnimations().forEach((a) => a.cancel()); }); const enter = (ENTER[card.type] || ENTER.requests)(icons[0], icons[1]);
            if (two) await wait(200);
            move(told, [{ opacity: 0, transform: 'translateY(22px)' }, { opacity: 1, transform: 'none' }], 620, { delay: 260 });
            move(big, [{ opacity: 0, transform: 'scale(2.6)' }, { opacity: 1, transform: 'scale(.93)', offset: .6 }, { opacity: 1, transform: 'none' }], 520, { delay: 620 });
            if (level === 4 || eve) { rain = eve ? 14 : 7; paint(); wait(520).then(() => { if (mine === run && !hurry.aborted) { burst(120, 900); move(rings[0], [{ opacity: .8, transform: 'scale(.5)' }, { opacity: 0, transform: 'scale(5)' }], 1300); } }); }
            await enter; await wait(420);
        }
        if (mine !== run) return;
        const next = $$('.door.is-ready button[data-day]').map((b) => +b.dataset.day).find((d) => d !== +day);
        if (next && !preview) { $('.next-door').hidden = false; $('.next-door').dataset.day = next; $('.next-door').textContent = stage.dataset.next.replace(':day', next); }
        stage.classList.remove('is-playing'); $('#gift-name').focus({ preventScroll: true });
        busy = false;
    };

    /* ---------- Opening ---------- */
    const ask = async (form, day) => {
        if (preview) return preview[day];
        let reply;
        try { reply = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': body.dataset.token }, credentials: 'same-origin' }); } catch (e) { throw new Error(stage.dataset.lost); }
        const told = await reply.json().catch(() => ({}));
        if (!reply.ok) throw new Error(told.message || stage.dataset.lost);
        return told;
    };
    /* The page as the server has it now: the door, the list and what is ready. */
    const refresh = async (day) => {
        if (preview) {
            const door = $('#door-' + day), card = preview[day]; door.classList.replace('is-ready', 'is-open'); door.dataset.rarity = card.rarity; $('.found', door).src = pic('gift-' + (ART[card.type] || 'gift')); $('form', door)?.remove(); $('.cap', door)?.remove();
            const lamp = $$('.track i')[day - 1]; lamp.classList.replace('is-ready', 'is-open'); lamp.dataset.rarity = card.rarity;
            $('.now').hidden = true; $('.stats dd').firstChild.data = $$('.door.is-open').length; return;
        }
        try {
            const page = new DOMParser().parseFromString(await (await fetch(location.pathname, { credentials: 'same-origin' })).text(), 'text/html');
            $$('[data-live]').forEach((el) => { const now = $(`[data-live="${el.dataset.live}"]`, page); if (now) el.replaceWith(now); });
            body.dataset.lit = page.body.dataset.lit; glide('lit', page.body.dataset.lit / 24, 1600); clock();
        } catch (e) { location.reload(); }
    };
    let fresh = Promise.resolve();
    const open = async (day) => {
        const door = $('#door-' + day), form = $('form', door);
        if (busy || !form) return;
        busy = true;
        const answer = ask(form, day); answer.catch(() => {});
        if (mood() === 'full') { const at = door.getBoundingClientRect(); if (at.bottom > innerHeight || at.top < 0) { door.scrollIntoView({ block: 'center', behavior: 'smooth' }); await new Promise((done) => setTimeout(done, 480)); } }
        await perform(day, answer, $('.art', door).getBoundingClientRect());
        fresh = answer.then(() => refresh(day), () => refresh(day));
    };
    /* Christmas Eve, afterwards: every door in the hall answers, one after the other, and the star burns full. */
    const finale = () => {
        const stop = new AbortController(), opened = $$('.door.is-open'); ['wheel', 'touchstart', 'keydown', 'pointerdown'].forEach((name) => addEventListener(name, () => stop.abort(), { signal: stop.signal, passive: true }));
        glide('eve', .75, 800);
        opened.forEach((door, i) => setTimeout(() => { if (stop.signal.aborted) return; door.classList.remove('just'); void door.offsetWidth; door.classList.add('just'); pluck([72, 76, 79, 84, 88, 91][i % 6], 0, .06); }, 350 + i * 95));
    };
    stage.addEventListener('close', () => {
        const day = stage.dataset.day, full = mood() === 'full';
        run++; busy = false; stage.skip?.(); cancelAnimationFrame(frame); frame = 0; bits = []; rain = 0; body.classList.remove('is-staged'); glide('burst', 0, 900); if (day !== '24') glide('eve', 0, 900);
        /* The page may still be fetching what changed: the door answers when it stands there. */
        fresh.then(() => {
            if (stage.open) return;
            const door = $('#door-' + day); if (!door) return;
            if (full) { door.classList.remove('just'); void door.offsetWidth; door.classList.add('just'); }
            $('button', door)?.focus({ preventScroll: true });
            if (day === '24' && full && door.matches('.is-open')) finale();
        });
    });
    stage.addEventListener('cancel', (e) => { if (stage.classList.contains('is-playing')) { e.preventDefault(); stage.skip(); } });

    document.addEventListener('submit', (e) => { const button = $('[data-day]', e.target); if (button && e.target.closest('.door')) { e.preventDefault(); open(+button.dataset.day); } });
    document.addEventListener('click', (e) => {
        const at = (q) => e.target.closest(q);
        let el;
        if ((el = at('[data-open]'))) { e.preventDefault(); open(+el.dataset.open); }
        else if ((el = at('[data-see]'))) { if (!busy) perform(+el.dataset.see, Promise.resolve(JSON.parse(el.dataset.card)), $('.art', el.closest('.door')).getBoundingClientRect()); }
        else if ((el = at('[data-copy]'))) navigator.clipboard?.writeText(el.dataset.copy).then(() => { const was = el.textContent; el.textContent = el.dataset.done; setTimeout(() => { el.textContent = was; }, 1600); });
        else if (at('.pass')) stage.skip();
        else if (at('.done')) stage.close();
        else if ((el = at('.next-door'))) { const day = +el.dataset.day; busy = false; open(day); }
        if (!at('.mood')) $('.mood').open = false;
    });

    /* ---------- The page ---------- */
    let ticking;
    function clock() {
        clearInterval(ticking);
        const time = $('.now time');
        if (!time || preview) return;
        const end = Date.now() + time.dataset.left * 1000, two = (n) => String(n).padStart(2, '0');
        const tick = () => { const s = Math.max(0, Math.round((end - Date.now()) / 1000)); time.textContent = `${two(s / 3600 | 0)}:${two(s % 3600 / 60 | 0)}:${two(s % 60)}`; if (!s) { clearInterval(ticking); setTimeout(() => { if (!stage.open) location.reload(); }, 1500 + rnd(0, 4000)); } };
        tick(); ticking = setInterval(tick, 1000);
    }
    $$('[name="motion"]').forEach((input) => { input.checked = input.value === root.dataset.motion; input.addEventListener('change', () => { root.dataset.motion = input.value; keep('paywarr-calendar-motion', input.value); snow.set(); sky.set(); }); });
    $('#sound').checked = loud(); $('#sound').addEventListener('change', (e) => { keep('paywarr-calendar-sound', e.target.checked ? 'on' : 'off'); [72, 76, 79].forEach((n, i) => pluck(n, i * .12)); });
    still.addEventListener('change', () => { still.matches ? root.dataset.still = '' : delete root.dataset.still; snow.set(); sky.set(); });
    clock(); snow.set(); sky.set(); if (+body.dataset.lit === 24) sky.state.eve = .6;
})();
