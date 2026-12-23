/* The Paper Town. The server decides what a door gives and answers with it; this file only shows the answer. */
(() => {
    'use strict';
    const root = document.documentElement, body = document.body, $ = (q, at = document) => at.querySelector(q), $$ = (q, at = document) => [...at.querySelectorAll(q)];
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const mood = () => still.matches ? 'off' : root.dataset.motion;
    const keep = (key, value) => { try { if (value === undefined) return localStorage.getItem(key); localStorage.setItem(key, value); } catch (e) { return null; } };
    const preview = body.dataset.preview ? JSON.parse(body.dataset.preview) : null;
    const ART = { days: 'sun', requests: 'gift', discount: 'tag', code: 'key', friend: 'bird', note: 'candle' };
    const TONES = { common: ['#f6f1e7', '#ffd489', '#c3cde4'], uncommon: ['#f6f1e7', '#9adbb4', '#ffd489'], rare: ['#fff', '#9ccbff', '#dcebff'], epic: ['#fff', '#f0a9d8', '#ffd489'], legendary: ['#fff6cf', '#ffd36b', '#f4a93f'] };
    const RANK = ['common', 'uncommon', 'rare', 'epic', 'legendary'];
    const rnd = (a, b) => a + Math.random() * (b - a);

    /* ---------- Sound: a music box, made here, off until someone turns it on ---------- */
    let ear = null;
    const loud = () => keep('paywarr-town-sound') === 'on';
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

    /* ---------- Depth: the layers lean with the pointer ---------- */
    const layers = $$('.ridge, .moon').map((el, i) => [el, [3, 9, 15][i] ?? 6]);
    let lean = 0;
    addEventListener('pointermove', (e) => {
        if (mood() !== 'full' || e.pointerType === 'touch' || lean) return;
        lean = requestAnimationFrame(() => {
            lean = 0;
            const x = e.clientX / innerWidth - .5;
            layers.forEach(([el, by]) => { el.style.transform = `translateX(${x * -by}px)`; });
            $$('.terrace').forEach((el, i) => { el.style.transform = `translateX(${x * -(4 + i * 5)}px)`; });
        });
    }, { passive: true });

    /* ---------- The stage ---------- */
    const stage = $('.stage'), set = $('.set', stage), canvas = $('canvas', stage), g = canvas.getContext('2d');
    let bits = [], rays = 0, tones = TONES.common, frame = 0, hurry = null, run = 0, busy = false;

    const paint = () => {
        const dpr = Math.min(devicePixelRatio || 1, 1.5), w = innerWidth, h = innerHeight;
        canvas.width = w * dpr; canvas.height = h * dpr; g.setTransform(dpr, 0, 0, dpr, 0, 0);
        let last = 0;
        const draw = (t) => {
            const dt = Math.min(.04, (t - last) / 1000 || 0); last = t;
            g.clearRect(0, 0, w, h);
            if (rays > 0) {
                const box = set.getBoundingClientRect(), x = box.left + box.width / 2, y = box.top + box.height * .45, far = Math.hypot(w, h) * .75;
                g.save(); g.translate(x, y); g.rotate(t / 14000); g.globalCompositeOperation = 'lighter';
                const light = g.createRadialGradient(0, 0, box.width * .3, 0, 0, far);
                light.addColorStop(0, tones[1] + '66'); light.addColorStop(1, tones[1] + '00'); g.fillStyle = light; g.globalAlpha = rays;
                for (let i = 0; i < 14; i++) { const a = i / 14 * 6.283, wide = .06 + (i % 3) * .035; g.beginPath(); g.moveTo(0, 0); g.lineTo(Math.cos(a - wide) * far, Math.sin(a - wide) * far); g.lineTo(Math.cos(a + wide) * far, Math.sin(a + wide) * far); g.fill(); }
                g.restore();
            }
            bits = bits.filter((b) => b.y < h + 30 && b.life > 0);
            for (const b of bits) {
                b.vx *= 1 - 1.5 * dt; b.vy += (b.vy < 60 ? 190 : -70) * dt; b.x += (b.vx + Math.sin(t / 420 + b.a) * 26) * dt; b.y += b.vy * dt; b.a += b.spin * dt; b.life -= dt;
                g.save(); g.translate(b.x, b.y); g.rotate(b.a); g.scale(1, Math.cos(t / 260 + b.a)); g.globalAlpha = Math.min(1, b.life); g.fillStyle = b.tone; g.beginPath();
                if (b.star) for (let i = 0; i < 8; i++) { const r = i % 2 ? b.r * .36 : b.r; g.lineTo(Math.cos(i * .785) * r, Math.sin(i * .785) * r); }
                else { g.moveTo(-b.r, -b.r * .5); g.lineTo(b.r * .8, -b.r * .7); g.lineTo(b.r, b.r * .5); g.lineTo(-b.r * .6, b.r * .6); }
                g.fill(); g.restore();
            }
            frame = rays > 0 || bits.length ? requestAnimationFrame(draw) : 0;
        };
        cancelAnimationFrame(frame); frame = requestAnimationFrame(draw);
    };
    const throwPaper = (n, star) => {
        const box = set.getBoundingClientRect();
        for (let i = 0; i < n; i++) { const a = rnd(-2.900, -.24), v = rnd(180, 760); bits.push({ x: box.left + box.width * rnd(.3, .7), y: box.top + box.height * .5, vx: Math.cos(a) * v, vy: Math.sin(a) * v, a: rnd(0, 7), spin: rnd(-3, 3), r: rnd(4, star ? 12 : 9), tone: tones[i % tones.length], star: Math.random() < star, life: rnd(3, 6) }); }
        paint();
    };

    /* A step that Skip can finish: every animation jumps to its end and every pause is over. */
    const wait = (ms) => new Promise((done) => { if (hurry.aborted) return done(); const id = setTimeout(done, ms); hurry.addEventListener('abort', () => { clearTimeout(id); done(); }, { once: true }); });
    const move = (el, frames, ms, more = {}) => {
        const play = el.animate(frames, { duration: ms, easing: 'cubic-bezier(.16,.84,.3,1)', fill: 'both', ...more });
        if (hurry.aborted) play.finish(); else hurry.addEventListener('abort', () => play.finish(), { once: true });
        return play.finished.catch(() => {});
    };

    const dress = (day, art) => {
        stage.getAnimations({ subtree: true }).forEach((a) => a.cancel());
        cancelAnimationFrame(frame); frame = 0; bits = []; rays = 0; g.clearRect(0, 0, innerWidth, innerHeight);
        delete stage.dataset.rarity; delete stage.dataset.gift;
        $('.seal use').setAttribute('href', art); $('.seal b').textContent = day;
        $$('.told p, .told h2').forEach((el) => { if (!el.matches('.code, .more')) el.textContent = ''; });
        $('.told .code').hidden = $('.told .more').hidden = $('.next-door').hidden = true;
        $('.told').style.opacity = 0;
        stage.classList.add('is-playing');
        stage.classList.toggle('is-eve', +day === 24);
        if (!stage.open) stage.showModal();
        $('.pass').focus();
    };
    const tell = (card) => {
        stage.dataset.rarity = card.rarity; stage.dataset.gift = card.type; tones = TONES[stage.matches('.is-eve') ? 'legendary' : card.rarity];
        const art = '#cut-' + (ART[card.type] || 'gift');
        $$('.hero use').forEach((use) => use.setAttribute('href', art)); $('.hero b').textContent = card.big;
        for (const [q, text] of [['.rarity', card.rarityName], ['h2', card.name], ['.value', card.value], ['.text', card.text], ['.got', card.got]]) $('.told ' + q).textContent = text;
        $('.told .code').hidden = !card.code; $('.told code').textContent = card.code; $('.told [data-copy]').dataset.copy = card.code;
        $('.told .more').hidden = !card.link; if (card.link) { $('.told .more a').href = card.link; $('.told .more a').textContent = card.linkText; }
        $('.told').style.opacity = '';
    };

    /* What each gift does once the doors are open. */
    const ENTER = {
        days: (icon, n) => move(icon, [{ transform: 'translateY(130%) rotate(-90deg)' }, { transform: 'translateY(-14%) rotate(20deg)', offset: .75 }, { transform: 'none' }], 1300 + Math.min(n, 7) * 120),
        requests: (icon) => move(icon, [{ transform: 'translateY(-190%) rotate(-10deg)' }, { transform: 'translateY(0) rotate(4deg)', offset: .6 }, { transform: 'translateY(-10%) rotate(-3deg)', offset: .78 }, { transform: 'none' }], 1300),
        discount: (icon) => move(icon, [{ transform: 'translateY(-170%) rotate(24deg)' }, { transform: 'translateY(0) rotate(-15deg)', offset: .45 }, { transform: 'rotate(9deg)', offset: .65 }, { transform: 'rotate(-4deg)', offset: .83 }, { transform: 'none' }], 1700, { easing: 'ease-in-out' }),
        code: (icon) => move(icon, [{ transform: 'translateX(-160%) rotate(-90deg)' }, { transform: 'translateX(0) rotate(-90deg)', offset: .5 }, { transform: 'rotate(-90deg)', offset: .62 }, { transform: 'none' }], 1600),
        friend: (icon, n, two) => Promise.all([move(icon, [{ transform: 'translate(-190%, -80%) rotate(24deg)' }, { transform: 'none' }], 1500), move(two, [{ transform: 'translate(190%, -110%) scaleX(-1) rotate(24deg)' }, { transform: 'scaleX(-1)' }], 1700)]),
        note: (icon) => move(icon, [{ opacity: 0, filter: 'brightness(0)' }, { opacity: 1, filter: 'brightness(2.4)', offset: .5 }, { opacity: 1, filter: 'none' }], 1500),
    };

    const perform = async (day, art, answer) => {
        const mine = ++run, skip = new AbortController(), kind = mood();
        hurry = skip.signal; stage.skip = () => skip.abort();
        busy = true; snow.hold(true);
        dress(day, art);
        const [left, right] = $$('.leaf'), seal = $('.seal'), light = $('.light'), wash = $('.wash'), [p1, hero, p2] = $$('.pop');
        let waiting, glow;
        if (kind === 'full') {
            [.5, 1, 1].forEach((v, i) => pluck(60, .15 + i * .32, .05 * v));
            await move(set, [{ transform: 'scale(.72)', opacity: 0 }, { transform: 'none', opacity: 1 }], 800);
            /* Someone is coming: light swells behind the paper until the server has answered. */
            waiting = light.animate([{ opacity: .12, transform: 'scale(.5)' }, { opacity: .4, transform: 'scale(.62)' }], { duration: 700, direction: 'alternate', iterations: Infinity, easing: 'ease-in-out' });
            glow = wash.animate([{ filter: 'brightness(.42)' }, { filter: 'brightness(1)' }], { duration: 700, direction: 'alternate', iterations: Infinity, easing: 'ease-in-out' });
        }
        let card;
        try { [card] = await Promise.all([answer, kind === 'full' ? wait(650) : null]); } catch (e) {
            waiting?.cancel(); glow?.cancel();
            if (mine !== run) return;
            $('.told h2').textContent = e.message; $('.told').style.opacity = ''; stage.classList.remove('is-playing'); $('.done').focus();
            busy = false;
            return;
        }
        if (mine !== run) return;
        tell(card);
        const rank = RANK.indexOf(card.rarity), grand = rank >= 3 || day === 24, icons = $$('.hero .icon');
        const opened = [{ transform: 'rotateY(-112deg)' }, { transform: 'rotateY(112deg)' }];
        waiting?.cancel(); glow?.cancel();
        if (kind === 'off') {
            [[left, opened[0]], [right, opened[1]]].forEach(([el, to]) => move(el, [to, to], 0)); move(seal, [{ opacity: 0 }, { opacity: 0 }], 0); move(light, [{ opacity: .55 }, { opacity: .55 }], 0);
            if (card.type === 'friend') move(icons[1], [{ transform: 'scaleX(-1)' }, { transform: 'scaleX(-1)' }], 0);
        } else if (kind === 'calm') {
            if (card.type === 'friend') move(icons[1], [{ transform: 'scaleX(-1)' }, { transform: 'scaleX(-1)' }], 0);
            move(seal, [{ opacity: 1 }, { opacity: 0 }], 350); move(light, [{ opacity: 0 }, { opacity: .55 }], 900); move($('.told'), [{ opacity: 0 }, { opacity: 1 }], 700, { delay: 400 });
            await Promise.all([move(left, [{ transform: 'none' }, opened[0]], 900, { easing: 'ease-in-out' }), move(right, [{ transform: 'none' }, opened[1]], 900, { easing: 'ease-in-out' })]);
        } else {
            move($('.told'), [{ opacity: 0 }, { opacity: 0 }], 1);
            if (grand) {
                /* A rare one holds its breath: the light leaks through the cut before the doors give way. */
                move(light, [{ opacity: .1, transform: 'scale(.4)' }, { opacity: .9, transform: 'scale(.75)' }], 1100, { easing: 'ease-in' });
                move(wash, [{ filter: 'brightness(.35)' }, { filter: 'brightness(1.35)' }], 1100, { easing: 'ease-in' });
                await move(set, [0, -3, 3, -4, 4, -3, 2, 0].map((x) => ({ transform: `translateX(${x}px)` })), 1000, { easing: 'linear' });
            }
            move(wash, [{ filter: `brightness(${grand ? 1.35 : .6})` }, { filter: 'brightness(1.7)', offset: .3 }, { filter: 'brightness(1)' }], 1400);
            pluck(48, 0, .12);
            move(seal, [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(1.5)' }], 380);
            [p1, hero, p2].forEach((el) => move(el, [{ transform: 'rotateX(-88deg)' }, { transform: 'rotateX(-88deg)' }], 1));
            move(light, [{ opacity: .35, transform: 'scale(.6)' }, { opacity: 1, transform: 'scale(1.15)', offset: .4 }, { opacity: .6 + rank * .08, transform: 'scale(1)' }], 1700);
            rays = .5 + rank * .12; throwPaper(14 + rank * 16, rank * .2); 
            const swing = Promise.all([move(left, [{ transform: 'none' }, { transform: 'rotateY(-128deg)', offset: .7 }, opened[0]], 1250), move(right, [{ transform: 'none' }, { transform: 'rotateY(128deg)', offset: .7 }, opened[1]], 1250)]);
            await wait(380);
            /* The scene folds up out of the box, sheet by sheet. */
            const fold = (el, delay) => move(el, [{ transform: 'rotateX(-88deg)' }, { transform: 'rotateX(9deg)', offset: .7 }, { transform: 'none' }], 800, { delay });
            fold(p1, 0); fold(p2, 260); fold(hero, 130);
            [...icons, $('.hero b')].forEach((el) => move(el, [{ opacity: 0 }, { opacity: 0 }], 1));
            await swing; await wait(80);
            icons.forEach((icon) => move(icon, [{ opacity: 1 }, { opacity: 1 }], 1));
            TUNES[card.rarity].forEach((note, i) => pluck(note, i * .13));
            move($('.hero b'), [{ transform: 'scale(.3)', opacity: 0 }, { transform: 'scale(1.12)', opacity: 1, offset: .7 }, { transform: 'none', opacity: 1 }], 700, { delay: 650 });
            const enter = (ENTER[card.type] || ENTER.requests)(icons[0], parseInt(card.big, 10) || 1, icons[1]);
            if (card.rarity === 'legendary' || day === 24) move($('.wash'), [{ transform: 'scale(1.6) rotate(0)' }, { transform: 'scale(1.6) rotate(360deg)' }], 9000, { easing: 'linear' });
            await wait(700);
            if (grand) throwPaper(day === 24 ? 110 : 70, .8);
            move($('.told'), [{ opacity: 0, transform: 'translateY(18px)' }, { opacity: 1, transform: 'none' }], 700);
            await enter;
        }
        if (mine !== run) return;
        const next = $$('.house.is-ready button[data-day]').map((b) => +b.dataset.day).find((d) => d !== day);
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
        if (preview) { const house = $('#door-' + day); house.classList.replace('is-ready', 'is-open'); $('.found', house).setAttribute('href', '#cut-' + (ART[preview[day].type] || 'gift')); $('form', house)?.remove(); return; }
        try {
            const page = new DOMParser().parseFromString(await (await fetch(location.pathname, { credentials: 'same-origin' })).text(), 'text/html');
            $$('[data-live]').forEach((el) => { const now = $(`[data-live="${el.dataset.live}"]`, page); if (now) el.replaceWith(now); });
            body.style.cssText = page.body.style.cssText; clock();
        } catch (e) { location.reload(); }
    };
    const toward = (house) => {
        if (mood() !== 'full' || !house) return;
        const town = $('.town'), a = town.getBoundingClientRect(), b = house.getBoundingClientRect();
        town.style.transformOrigin = `${b.left + b.width / 2 - a.left}px ${b.top + b.height * .7 - a.top}px`; town.style.transform = 'scale(1.9)';
    };
    const open = async (day) => {
        const house = $('#door-' + day), form = $('form', house);
        if (busy || !form) return;
        busy = true;
        const answer = ask(form, day); answer.catch(() => {});
        if (mood() === 'full') {
            const at = house.getBoundingClientRect();
            if (at.bottom > innerHeight || at.top < 0) { house.scrollIntoView({ block: 'center', behavior: 'smooth' }); await new Promise((done) => setTimeout(done, 650)); }
            toward(house);
            await new Promise((done) => setTimeout(done, 520));
        }
        await perform(day, $('.flap use', house).getAttribute('href'), answer);
        answer.then(() => refresh(day), () => refresh(day)).then(() => { stage.dataset.back = day; });
    };
    /* Christmas Eve: from the harbour up to the star, house by house. Any touch of the page ends it. */
    const finale = () => {
        /* From the scene, which stays put: the town itself is still zooming out. */
        const scene = $('.scene').getBoundingClientRect(), from = Math.max(0, scrollY + scene.bottom - innerHeight), to = Math.max(0, scrollY + scene.top + $('.town').offsetTop - innerHeight * .35);
        const houses = $$('.house.is-open').sort((a, b) => a.id.slice(5) - b.id.slice(5)), stop = new AbortController(), begin = performance.now();
        ['wheel', 'touchstart', 'keydown', 'pointerdown'].forEach((name) => addEventListener(name, () => stop.abort(), { signal: stop.signal, passive: true }));
        let lit = 0;
        const step = (now) => {
            if (stop.signal.aborted) return;
            const t = Math.min(1, (now - begin) / 4200), ease = t < .5 ? 2 * t * t : 1 - (2 - 2 * t) ** 2 / 2;
            scrollTo({ top: from + (to - from) * ease, behavior: 'instant' });
            while (lit < houses.length && lit / houses.length <= ease) { const el = houses[lit]; el.classList.remove('just'); void el.offsetWidth; el.classList.add('just'); pluck([72, 76, 79, 84][lit % 4], 0, .06); lit++; }
            t < 1 ? requestAnimationFrame(step) : stop.abort();
        };
        requestAnimationFrame(step);
    };
    stage.addEventListener('close', () => {
        run++; busy = false; stage.skip?.(); cancelAnimationFrame(frame); frame = 0; rays = 0; snow.hold(false);
        const town = $('.town'), house = $('#door-' + $('.seal b').textContent); town.style.transform = '';
        if (house) { if (mood() === 'full') house.classList.add('just'); $('button', house)?.focus({ preventScroll: mood() !== 'full' }); }
        if ($('.seal b').textContent === '24' && mood() === 'full') finale();
    });
    stage.addEventListener('cancel', (e) => { if (stage.classList.contains('is-playing')) { e.preventDefault(); stage.skip(); } });

    document.addEventListener('submit', (e) => { const button = $('[data-day]', e.target); if (button && e.target.closest('.house')) { e.preventDefault(); open(+button.dataset.day); } });
    document.addEventListener('click', (e) => {
        const at = (q) => e.target.closest(q);
        let el;
        if ((el = at('[data-open]'))) { e.preventDefault(); open(+el.dataset.open); }
        else if ((el = at('[data-see]'))) { if (!busy) perform(+el.dataset.see, $('.flap use', el.closest('.house')).getAttribute('href'), Promise.resolve(JSON.parse(el.dataset.card))); }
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
        const time = $('.next time');
        if (!time || preview) return;
        const end = Date.now() + time.dataset.left * 1000, two = (n) => String(n).padStart(2, '0');
        const tick = () => { const s = Math.max(0, Math.round((end - Date.now()) / 1000)); time.textContent = `${two(s / 3600 | 0)}:${two(s % 3600 / 60 | 0)}:${two(s % 60)}`; if (!s) { clearInterval(ticking); setTimeout(() => { if (!stage.open) location.reload(); }, 1500 + rnd(0, 4000)); } };
        tick(); ticking = setInterval(tick, 1000);
    }
    $$('[name="motion"]').forEach((input) => { input.checked = input.value === root.dataset.motion; input.addEventListener('change', () => { root.dataset.motion = input.value; keep('paywarr-town-motion', input.value); snow.set(); }); });
    $('#sound').checked = loud(); $('#sound').addEventListener('change', (e) => { keep('paywarr-town-sound', e.target.checked ? 'on' : 'off'); [72, 76, 79].forEach((n, i) => pluck(n, i * .12)); });
    still.addEventListener('change', () => { still.matches ? root.dataset.still = '' : delete root.dataset.still; snow.set(); });
    clock(); snow.set();
})();
