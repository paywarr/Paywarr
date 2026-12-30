{{-- The page Seasons: its look and the live preview. Its colors are the console's where that is on, and the admin panel's otherwise. --}}
@assets
<style>
    .se { --se-paper: var(--c-paper, #fff); --se-ink: var(--c-ink, #18181b); --se-mut: var(--c-soft, #5b6070); --se-line: var(--c-line, #dcdee5); --se-back: var(--c-side, #f1f2f5); --se-accent: var(--c-accent, var(--primary-600)); --se-r: var(--c-r, 12px);
        display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 380px); gap: 20px 24px; align-items: start; color: var(--se-ink); }
    .dark .se { --se-paper: var(--c-paper, #18181b); --se-ink: var(--c-ink, #f4f4f5); --se-mut: var(--c-soft, #a5a8b3); --se-line: var(--c-line, #30313a); --se-back: var(--c-side, #232429); --se-accent: var(--c-accent, var(--primary-400)); }
    .se [x-cloak] { display: none !important; }
    .se > .fi-tabs { grid-column: 1 / -1; margin: 0; justify-self: start; max-width: 100%; }
    .se-main, .se-panel { display: grid; gap: 20px; min-width: 0; grid-template-columns: minmax(0, 1fr); }
    .se :is(h2, h3) { font-weight: 650; line-height: 1.25; } .se h2 { font-size: 26px; letter-spacing: -.02em; } .se h3 { font-size: 16px; }
    .se-hint { color: var(--se-mut); max-width: 62ch; } .se small { font-size: 13px; color: var(--se-mut); }
    .se svg { width: 20px; height: 20px; flex: none; }
    .se-box { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; padding: 18px 20px; border-radius: var(--se-r); background: var(--se-paper); border: 1px solid var(--se-line); }
    .se-box > header, .se-row { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 20px; } .se-box > header > div, .se-row > div { flex: 1 1 280px; display: grid; gap: 4px; }
    .se-plain { padding: 0; border: 0; background: none; }
    .se-link { min-height: 32px; font-weight: 600; color: var(--se-accent); text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
    .se :is(button, a, input):focus-visible { outline: 2px solid var(--se-accent); outline-offset: 2px; }

    /* One color per effect: its tile, its days in the year and its key. */
    .se [data-effect] { --se-hue: transparent; --se-on: #fff; }
    .se [data-effect="newyear"] { --se-hue: #f2c14e; --se-on: #2b1d00; } .se [data-effect="winter"] { --se-hue: #6fb7e9; --se-on: #04243a; } .se [data-effect="valentine"] { --se-hue: #c93a68; --se-on: #fff; }
    .se [data-effect="easter"] { --se-hue: #b79be8; --se-on: #21103f; } .se [data-effect="spring"] { --se-hue: #a3cf6a; --se-on: #16260a; } .se [data-effect="summer"] { --se-hue: #2fb8a6; --se-on: #04241f; }
    .se [data-effect="autumn"] { --se-hue: #d9793a; --se-on: #2a1000; } .se [data-effect="halloween"] { --se-hue: #7446b8; --se-on: #fff; } .se [data-effect="christmas"] { --se-hue: #b3322b; --se-on: #fff; }
    .se-tile { flex: none; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 10px; background: color-mix(in srgb, var(--se-hue, transparent) 26%, var(--se-back)); font-size: 20px; line-height: 1; color: var(--se-mut); }

    .se-now { display: flex; align-items: center; gap: 18px; padding: 22px; border-radius: var(--se-r); background: color-mix(in srgb, var(--se-hue) 16%, var(--se-paper)); border: 1px solid color-mix(in srgb, var(--se-hue) 42%, var(--se-line)); }
    .se-now .se-tile { width: 68px; height: 68px; border-radius: 16px; font-size: 36px; background: color-mix(in srgb, var(--se-hue) 34%, var(--se-paper)); } .se-now p { color: var(--se-mut); }
    .se-order { display: grid; border: 1px solid var(--se-line); border-radius: 10px; counter-reset: se; } .se-order li { display: flex; align-items: center; gap: 14px; min-height: 60px; padding: 10px 14px; counter-increment: se; } .se-order li + li { border-top: 1px solid var(--se-line); }
    .se-order li::before { content: counter(se); flex: none; display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: var(--se-back); color: var(--se-mut); font-weight: 650; font-size: 13px; }
    .se-order .is-on::before { background: var(--se-accent); color: var(--c-on, #fff); } .dark .se-order .is-on::before { color: var(--c-on, #18181b); }
    .se-order div { flex: 1; min-width: 0; display: grid; } .se-order b { font-weight: 600; } .se-order span { color: var(--se-mut); } .se-order em { flex: none; font-style: normal; font-size: 13px; font-weight: 650; color: var(--se-accent); }
    .se-list { display: grid; margin: 0 -10px; } .se-list :is(button, a) { display: flex; align-items: center; gap: 14px; width: 100%; min-height: 56px; padding: 8px 10px; border-radius: 10px; text-align: start; cursor: pointer; } .se-list :is(button, a):hover { background: var(--se-back); }
    .se-list span:not(.se-tile) { flex: 1; min-width: 0; display: grid; } .se-list b { font-weight: 600; } .se-list time { color: var(--se-mut); font-variant-numeric: tabular-nums; } .se-list a > svg:last-child { color: var(--se-mut); }

    .se-modes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: 12px; min-width: 0; } .se-modes legend { margin-bottom: 10px; font-size: 16px; font-weight: 650; }
    .se-modes label { display: grid; grid-template-columns: auto 1fr; align-items: center; align-content: start; gap: 2px 10px; padding: 14px 16px; border-radius: var(--se-r); background: var(--se-paper); border: 1px solid var(--se-line); cursor: pointer; } .se-modes label > :is(small) { grid-column: 1 / -1; }
    .se-modes input { position: absolute; opacity: 0; } .se-modes label:has(:checked) { border-color: var(--se-accent); box-shadow: inset 0 0 0 1px var(--se-accent); } .se-modes label:has(:checked) svg { color: var(--se-accent); } .se-modes label:has(:focus-visible) { outline: 2px solid var(--se-accent); outline-offset: 2px; } .se-modes:disabled label { opacity: .6; cursor: default; }
    .se-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 172px), 1fr)); gap: 12px; } .se-gallery button { display: grid; justify-items: start; align-content: start; gap: 3px; width: 100%; height: 100%; padding: 16px; text-align: start; border-radius: var(--se-r); background: var(--se-paper); border: 1px solid var(--se-line); cursor: pointer; transition: border-color .14s; }
    .se-gallery button:hover { border-color: var(--se-hue); } .se-gallery [data-on="true"] button { border-color: var(--se-hue); box-shadow: inset 0 0 0 1px var(--se-hue); } .se-gallery .se-tile { width: 48px; height: 48px; margin-bottom: 8px; font-size: 26px; } .se-gallery b { font-weight: 650; }

    .se-date { display: grid; gap: 4px; color: var(--se-mut); font-size: 13px; } .se-date input { min-height: 40px; padding: 0 10px; border-radius: 9px; border: 1px solid var(--se-line); background: var(--se-paper); color: var(--se-ink); font-size: 15px; }
    .se-year { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 178px), 1fr)); gap: 18px 20px; } .se-year figcaption { margin-bottom: 6px; font-weight: 600; } .se-year figure > div { display: grid; grid-template-columns: repeat(7, 1fr); gap: 3px; }
    .se-year i { display: grid; place-items: center; aspect-ratio: 1; border-radius: 5px; font-style: normal; font-size: 11px; font-variant-numeric: tabular-nums; background: var(--se-hue); color: var(--se-on); cursor: pointer; } .se-year i[data-effect=""] { color: var(--se-mut); box-shadow: inset 0 0 0 1px var(--se-line); }
    .se-year i[data-planned] { border-radius: 50%; } .se-year i[data-past] { opacity: .38; } .se-year i[data-today] { outline: 2px solid var(--se-ink); outline-offset: 1px; } .se-year i[data-seen="true"] { outline: 2px solid var(--se-accent); outline-offset: 1px; }
    .se-key { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 13px; color: var(--se-mut); } .se-key li { display: flex; align-items: center; gap: 7px; } .se-key i { width: 12px; height: 12px; border-radius: 3px; background: var(--se-hue, var(--se-mut)); } .se-key i[data-planned] { border-radius: 50%; }

    .se-save { position: sticky; z-index: 5; bottom: calc(var(--c-dock, 0px) + 12px); display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 10px 12px 10px 16px; border-radius: var(--se-r); background: var(--se-paper); border: 1px solid var(--se-line); box-shadow: 0 14px 40px -12px rgb(0 0 0 / .4); } .se-save span:first-child { flex: 1 1 200px; font-weight: 550; }

    .se-look { position: sticky; top: calc(var(--c-top-h, 60px) + 12px); overflow: hidden; border-radius: 16px; background: var(--se-paper); border: 1px solid var(--se-line); } .se-look > :is(header, footer) { display: flex; align-items: center; gap: 10px; min-height: 52px; padding: 8px 14px; } .se-look header > div { flex: 1; min-width: 0; display: grid; line-height: 1.3; } .se-look header small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .se-desk { position: relative; height: min(560px, calc(100dvh - 260px)); min-height: 300px; overflow: hidden; background: var(--se-back); } .se-desk iframe { position: absolute; inset: 0 auto auto 0; max-width: none; border: 0; transform-origin: 0 0; pointer-events: none; }
    .se-look footer .se-link { margin-inline-start: auto; }
    .se-width { display: flex; padding: 3px; border-radius: 10px; background: var(--se-back); } .se-width button { display: grid; place-items: center; width: 40px; height: 32px; border-radius: 8px; color: var(--se-mut); cursor: pointer; } .se-width [aria-pressed="true"] { background: var(--se-paper); color: var(--se-ink); box-shadow: 0 1px 3px rgb(0 0 0 / .18); }

    @media (max-width: 1100px) {
        .se { grid-template-columns: minmax(0, 1fr); gap: 16px; } .se-look { order: 0; position: static; } .se-main { order: 1; } .se-desk { height: 220px; min-height: 0; }
        .se > .fi-tabs { justify-self: stretch; }
    }
    @media (max-width: 640px) {
        .se > .fi-tabs { display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px; padding: 4px; } .se > .fi-tabs .fi-tabs-item { flex-direction: column; justify-content: center; gap: 2px; min-width: 0; padding: 6px 2px; font-size: 12.5px; }
        .se-box:not(.se-plain) { padding: 16px; } .se-now { padding: 16px; gap: 14px; } .se-now .se-tile { width: 54px; height: 54px; font-size: 28px; } .se h2 { font-size: 22px; } .se-list time { max-width: 40%; text-align: end; font-size: 13px; }
        .se-modes label { padding: 12px 14px; } .se-gallery { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; } .se-gallery button { padding: 12px; } .se-link { min-height: 44px; } .se-width button { width: 46px; height: 38px; } .se-year { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 14px; } .se-year i { font-size: 10px; }
        .se-save .fi-btn { flex: 1; }
    }
    @media (prefers-reduced-motion: reduce) { .se * { transition: none !important; } }
</style>
<script>
    // Reached from the menu, Alpine is already running and says nothing more: then the component is registered at once.
    const seasonsArea = (setup, tab) => ({
        ...setup, tab, look: null, say: null, width: 390, box: [340, 300], loaded: null, first: '',
        // The preview starts by itself, except for someone who asks for less motion.
        playing: !matchMedia('(prefers-reduced-motion: reduce)').matches,

        init() {
            this.first = this.shown;
            this.sizes = new ResizeObserver(() => this.box = [this.$refs.desk.clientWidth, this.$refs.desk.clientHeight]);
            this.sizes.observe(this.$refs.desk);
            Alpine.effect(() => this.paint());
        },
        destroy() { this.sizes?.disconnect(); },

        get mode() { const effect = this.$wire.data.effect; return ['auto', 'off'].includes(effect) ? effect : 'one'; },
        get shown() { return this.look !== null ? this.look : this.planned ?? ({ auto: this.auto, off: '' })[this.mode] ?? this.$wire.data.effect; },
        get dirty() { return Object.keys(this.$wire.saved).some((key) => String(this.$wire.data[key]) !== String(this.$wire.saved[key])); },
        get size() { const scale = this.box[0] / this.width; return `width:${this.width}px;height:${Math.ceil(this.box[1] / scale)}px;transform:scale(${scale})`; },

        choose(mode) {
            this.$wire.data.effect = mode === 'one' ? this.shown || this.auto : mode;
            // What was chosen shows, also while a planned effect is on today.
            this.look = this.planned && mode !== 'off' ? (mode === 'auto' ? this.auto : this.$wire.data.effect) : null;
            this.say = null;
        },
        pick(effect) {
            if (this.mode === 'one' && !this.$root.querySelector('.se-modes').disabled) this.$wire.data.effect = effect;
            this.show(effect, '');
        },
        show(effect, say) { this.look = effect === 'none' ? '' : effect; this.say = say; },
        day(date) {
            const cell = this.$refs.year.querySelector(`[data-day="${date}"]`);
            if (!cell) return;
            this.$refs.year.querySelectorAll('[data-seen]').forEach((one) => one.removeAttribute('data-seen'));
            cell.dataset.seen = 'true';
            this.show(cell.dataset.effect || 'none', cell.dataset.say);
        },
        undo() { for (const key of Object.keys(this.$wire.saved)) this.$wire.data[key] = this.$wire.saved[key]; this.look = this.say = null; },
        plan() { this.tab = 'schedule'; this.$nextTick(() => this.$wire.mountAction('new', { effect: this.shown })); },

        // The same script customers get, told what to show: no new page for each change.
        paint() {
            const { amount, pile, sweeper } = this.$wire.data, effect = this.playing ? this.shown : '', shop = this.loaded;
            if (!shop?.__paywarrSeasons) return;
            shop.document.querySelectorAll('[data-paywarr-seasons]').forEach((mark) => mark.remove());
            if (effect) shop.document.body.insertAdjacentHTML('beforeend', '<span hidden data-paywarr-seasons></span>');
            shop.PaywarrSeasons = { ...shop.PaywarrSeasons, effect, amount, pile, sweeper };
            shop.__paywarrSeasons.ensure();
        },
    });
    window.Alpine ? Alpine.data('seasonsArea', seasonsArea) : document.addEventListener('alpine:init', () => Alpine.data('seasonsArea', seasonsArea));
</script>
@endassets
