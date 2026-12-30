{{-- Theme Studio's own look and behaviour. Its colors are the console's where that is on, and the admin panel's otherwise. --}}
@assets
<style>
    html:has(.ts) { overflow: hidden; }
    .ts { --ts-ground: var(--c-canvas, #eceef2); --ts-paper: var(--c-paper, #fff); --ts-ink: var(--c-ink, #161a22); --ts-mut: var(--c-soft, #59606e); --ts-line: var(--c-line, #d9dce3); --ts-accent: var(--c-accent, var(--primary-600)); --ts-on: var(--c-on, #fff); --ts-hover: color-mix(in srgb, var(--ts-ink) 7%, transparent);
        position: fixed; z-index: 35; inset: 0; display: grid; grid-template: auto minmax(0, 1fr) / 352px minmax(0, 1fr); background: var(--ts-ground); color: var(--ts-ink); font-size: 14px; line-height: 1.45; }
    .dark .ts { --ts-ground: var(--c-canvas, #0d0f14); --ts-paper: var(--c-paper, #171a21); --ts-ink: var(--c-ink, #eceef3); --ts-mut: var(--c-soft, #a2a9b8); --ts-line: var(--c-line, #2b303b); --ts-accent: var(--c-accent, var(--primary-400)); --ts-on: var(--c-on, #0b0d12); }
    .ts .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .ts [x-cloak] { display: none !important; }
    .ts svg { width: 18px; height: 18px; flex: none; }
    .ts button:not(.ts-actions *, .ts-fields .fi-btn, .fi-modal *), .ts select, .ts a.ts-icon { cursor: pointer; }
    .ts :is(button, select, input, a):focus-visible { outline: 2px solid var(--ts-accent); outline-offset: 2px; }
    .ts-bar { grid-column: 1 / -1; display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 8px 16px; background: var(--ts-paper); border-bottom: 1px solid var(--ts-line); }
    .ts-bar h1 { font-size: 15px; font-weight: 650; white-space: nowrap; }
    .ts-gap { flex: 1; }
    .ts-icon { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 9px; color: var(--ts-mut); } .ts-icon:hover { background: var(--ts-hover); color: var(--ts-ink); }
    .ts-pick { display: flex; align-items: center; gap: 8px; color: var(--ts-mut); }
    .ts-pick select { height: 38px; padding: 0 34px 0 12px; border: 1px solid var(--ts-line); border-radius: 9px; background-color: var(--ts-paper); color: var(--ts-ink); font-size: 14px; font-weight: 550; }
    .ts-pick option { background: var(--ts-paper); color: var(--ts-ink); }
    .ts-state { display: flex; align-items: center; gap: 9px; min-width: 0; color: var(--ts-mut); white-space: nowrap; overflow: hidden; } .ts-state span { overflow: hidden; text-overflow: ellipsis; }
    .ts-state b { padding: 3px 10px; border-radius: 99px; background: #d9f2e4; color: #0b5c3f; font-size: 12.5px; font-weight: 650; }
    .ts-state:not([data-state="published"]) b, .ts-state b:first-child { background: #fde8c8; color: #7a4203; }
    .dark .ts-state b { background: #12382a; color: #8be4bd; } .dark .ts-state:not([data-state="published"]) b, .dark .ts-state b:first-child { background: #41290d; color: #fbc78a; }
    .ts-set { display: flex; gap: 2px; padding: 3px; border-radius: 11px; background: var(--ts-ground); }
    .ts-set button { display: grid; place-items: center; min-width: 36px; height: 32px; border-radius: 8px; color: var(--ts-mut); } .ts-set button:hover:not(:disabled) { color: var(--ts-ink); } .ts-set button:disabled { opacity: .38; cursor: default; }
    .ts-set [aria-pressed="true"] { background: var(--ts-paper); color: var(--ts-ink); box-shadow: 0 1px 3px rgb(0 0 0 / .18); } .ts-set.is-words button { padding: 0 13px; font-weight: 550; } .ts-view .ts-set { background: color-mix(in srgb, var(--ts-ink) 8%, transparent); }
    .ts-actions { display: flex; align-items: center; gap: 8px; }

    .ts-panel { display: flex; flex-direction: column; min-height: 0; background: var(--ts-paper); border-inline-end: 1px solid var(--ts-line); }
    .ts-tabs { display: grid; grid-template-columns: repeat(3, 1fr); padding: 0 12px; border-bottom: 1px solid var(--ts-line); }
    .ts-tabs button { display: flex; align-items: center; justify-content: center; gap: 7px; min-height: 46px; color: var(--ts-mut); font-weight: 550; box-shadow: inset 0 -2px transparent; } .ts-tabs [aria-pressed="true"] { color: var(--ts-ink); box-shadow: inset 0 -2px var(--ts-accent); }
    .ts i { display: inline-grid; place-items: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 99px; background: var(--ts-accent); color: var(--ts-on); font-size: 11.5px; font-style: normal; font-weight: 650; }
    .ts-body { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 14px 16px 40px; scrollbar-width: thin; }
    .ts-body h2 { font-size: 13px; font-weight: 600; color: var(--ts-mut); margin: 18px 4px 6px; }
    .ts-body > p { color: var(--ts-mut); margin-bottom: 14px; }
    .ts-search { position: relative; display: block; } .ts-search svg { position: absolute; inset: 11px auto auto 12px; color: var(--ts-mut); } .ts-search input { width: 100%; height: 40px; padding: 0 12px 0 38px; border: 1px solid var(--ts-line); border-radius: 10px; background: var(--ts-ground); color: var(--ts-ink); font-size: 14px; }
    .ts-groups button { display: flex; align-items: center; gap: 12px; width: 100%; min-height: 44px; padding: 0 10px; border-radius: 10px; text-align: start; font-weight: 520; } .ts-groups button:hover { background: var(--ts-hover); } .ts-groups svg { color: var(--ts-mut); } .ts-groups .ts-go { width: 16px; opacity: .7; } .ts-groups button > :nth-child(2) { margin-inline-start: auto; }
    .ts-groups [data-now="true"] { background: color-mix(in srgb, var(--ts-accent) 13%, transparent); } .ts-groups [data-now="true"] svg:first-child { color: var(--ts-accent); }
    .ts-head { display: flex; align-items: center; gap: 6px; margin: 12px 0 14px -8px; } .ts-head h2 { flex: 1; margin: 0; color: var(--ts-ink); font-size: 17px; outline: 0; }
    .ts-back { color: var(--ts-accent); font-size: 12.5px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
    .ts-none { padding: 22px 12px; text-align: center; color: var(--ts-mut); }
    .ts-note { color: var(--ts-mut); font-size: 12.5px; }
    .ts-warn { margin: 12px 16px 0; padding: 11px 13px; border-radius: 10px; background: #fde8c8; color: #6b3a02; font-size: 13px; } .dark .ts-warn { background: #41290d; color: #fbd3a2; } .ts-warn ul { margin-top: 5px; padding-inline-start: 18px; list-style: disc; }
    .ts-list { display: grid; gap: 6px; } .ts-list li { display: flex; align-items: center; justify-content: space-between; gap: 10px; border: 1px solid var(--ts-line); border-radius: 10px; padding: 9px 12px; } .ts-list :is(b, small) { display: block; } .ts-list b { font-weight: 560; } .ts-list small { color: var(--ts-mut); }
    .ts-list li > button:only-child { flex: 1; text-align: start; margin: -9px -12px; padding: 9px 12px; border-radius: 10px; } .ts-list li > button:hover { background: var(--ts-hover); } .ts-list span + button { min-height: 34px; padding: 0 13px; border-radius: 8px; border: 1px solid var(--ts-line); font-weight: 560; }

    /* The fields are Filament's own; here they stand in one narrow column, without boxes round the groups. */
    .ts .ts-group .fi-section { background: none !important; box-shadow: none !important; border: 0 !important; border-radius: 0; padding: 0 !important; } .ts .ts-group :is(.fi-section-content, .fi-section-content-ctn) { padding: 0 !important; border: 0 !important; }
    .ts-fields .fi-grid-col:has(> .fi-sc-component > :is([data-field], .ts-group)[style*="display: none"]) { display: none; }
    .ts-fields .fi-section-header { display: none; } .ts-body:has([type="search"]:not(:placeholder-shown)) .fi-section-header { display: flex; padding: 10px 0 6px !important; } .ts-fields .fi-section-header * { font-size: 13px !important; color: var(--ts-mut) !important; }
    .ts-fields .fi-fo-field-wrp-helper-text, .ts-fields .fi-sc-text { font-size: 12.5px; }
    .ts-field-now { border-radius: 8px; animation: ts-now 1.6s ease-out; } @keyframes ts-now { from { box-shadow: 0 0 0 8px color-mix(in srgb, var(--ts-accent) 26%, transparent); } to { box-shadow: 0 0 0 8px transparent; } }
    .ts-parts { display: grid; gap: 6px; } .ts-part { display: flex; align-items: center; gap: 2px; min-height: 44px; padding: 0 6px 0 4px; border: 1px solid var(--ts-line); border-radius: 10px; background: var(--ts-paper); } .ts-part-name { flex: 1; font-weight: 520; line-height: 1.25; } .ts-part.is-off .ts-part-name { color: var(--ts-mut); text-decoration: line-through; } .ts-part.is-pointed { border-color: var(--ts-accent); box-shadow: 0 0 0 1px var(--ts-accent); }
    .ts-part button { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 7px; color: var(--ts-mut); } .ts-part button:hover:not(:disabled) { background: var(--ts-hover); color: var(--ts-ink); } .ts-part button:disabled { opacity: .3; } .ts-grip { display: grid; place-items: center; width: 28px; height: 36px; color: var(--ts-mut); cursor: grab; }

    .ts-stage { display: grid; grid-template-rows: auto minmax(0, 1fr) auto; min-width: 0; min-height: 0; padding: 12px 20px 10px; gap: 12px; }
    .ts-view { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; } .ts-check { display: flex; align-items: center; gap: 8px; min-height: 32px; margin-inline-start: auto; color: var(--ts-mut); cursor: pointer; } .ts-check input { accent-color: var(--ts-accent); width: 17px; height: 17px; }
    .ts-desk { display: grid; justify-items: center; align-items: start; min-width: 0; min-height: 0; overflow: hidden; }
    .ts-frame { position: relative; overflow: hidden; border-radius: 14px; background: var(--ts-paper); box-shadow: 0 0 0 1px var(--ts-line), 0 24px 60px -30px rgb(0 0 0 / .5); transition: width .3s cubic-bezier(.2, .8, .2, 1), height .3s cubic-bezier(.2, .8, .2, 1); }
    .ts-frame[data-width="390"] { border-radius: 26px; }
    .ts-frame iframe { position: absolute; inset: 0 auto auto 0; max-width: none; border: 0; transform-origin: 0 0; } .ts-frame iframe[aria-hidden] { opacity: 0; pointer-events: none; }
    .ts-box { position: absolute; z-index: 2; pointer-events: none; border: 2px solid var(--ts-accent); border-radius: 6px; } .ts-box > span { position: absolute; inset: auto auto 100% -2px; display: flex; align-items: center; gap: 6px; min-height: 30px; padding: 2px 9px; border-radius: 7px 7px 0 0; background: var(--ts-accent); color: var(--ts-on); font-size: 12.5px; white-space: nowrap; pointer-events: auto; } .ts-box > span[data-under="true"] { inset: 0 auto auto 0; border-radius: 0 0 7px 0; } .ts-box b { font-weight: 620; }
    .ts-move { display: flex; } .ts-move button { display: grid; place-items: center; width: 28px; height: 26px; border-radius: 6px; } .ts-move button:hover { background: rgb(0 0 0 / .18); } .ts-move svg { width: 16px; height: 16px; }
    .ts-switch { display: none; }
    @media (max-width: 1180px) { .ts-state span, .ts-bar h1 { display: none; } }
    @media (max-width: 860px) {
        .ts { grid-template-columns: minmax(0, 1fr); } .ts-bar { flex-wrap: wrap; gap: 8px; padding: calc(8px + var(--c-safe-t, 0px)) 12px 8px; } .ts-bar .ts-set:first-of-type { display: none; } .ts-pick select { max-width: 44vw; height: 44px; font-size: 16px; } .ts-set button { min-width: 42px; height: 40px; }
        .ts-panel, .ts-stage { grid-area: 2 / 1; } .ts-panel { z-index: 3; visibility: hidden; padding-bottom: calc(60px + var(--c-safe-b, 0px)); border: 0; } .ts-panel.is-open { visibility: visible; } .ts-stage { padding: 10px 12px calc(66px + var(--c-safe-b, 0px)); }
        .ts-switch { display: block; position: fixed; z-index: 4; inset: auto auto calc(16px + var(--c-safe-b, 0px)) 50%; translate: -50% 0; min-height: 44px; padding: 0 24px; border-radius: 99px; background: var(--ts-ink); color: var(--ts-paper); font-weight: 600; box-shadow: 0 10px 30px -8px rgb(0 0 0 / .5); }
    }
    @media (prefers-reduced-motion: reduce) { .ts *, .ts *::before { transition: none !important; animation: none !important; } }
</style>
<script>
    // Reached from the menu, Alpine is already running and says nothing more. And no name here is one the window has too:
    // before the component is there, open('Front page') would be the browser's own, and open that as an address.
    const themeStudio = (setup) => ({
        ...setup, tab: 'design', group: null, part: null, search: '', pointed: null,
        page: 'home', width: innerWidth < 861 ? 390 : 1440, height: 800, scale: 1, compare: false, pointing: true, looking: false, box: null, shownFrame: null, nextFrame: null,

        init() {
            for (const what of ['page', 'compare', '$wire.previewed', '$wire.published']) this.$watch(what, () => this.paint());
            this.$watch('width', () => this.fit());
            this.$watch('looking', () => this.$nextTick(() => this.fit()));
            this.sizes = new ResizeObserver(() => this.fit());
            this.sizes.observe(this.$refs.desk);
            this.fit();
            this.paint();
        },
        destroy() { this.sizes?.disconnect(); },
        get dirty() { return this.$wire.previewed !== this.$wire.saved; },

        // The fields that are on screen
        shown(name) {
            const field = this.fields[name], words = this.search.trim().toLowerCase();
            if (words) return `${field.label} ${this.groups[field.group]}`.toLowerCase().includes(words);
            if (this.part) return field.parts.includes(this.part) && (!field.page || field.page === this.page);
            return field.group === this.group;
        },
        names() { return Object.keys(this.fields).filter((name) => this.shown(name)); },
        has(group) { return this.names().some((name) => this.fields[name].group === group); },
        label(part) { return this.parts.find((one) => one.part === part)?.label ?? ''; },
        enter(group, page) {
            Object.assign(this, { tab: 'design', group, part: null, search: '', pointed: null });
            if (page && this.pages[page]) this.page = page;
            this.$nextTick(() => this.$refs.heading.focus({ preventScroll: true }));
        },
        edit(name) {
            this.enter(this.fields[name].group, this.fields[name].page);
            this.looking = false;
            this.$nextTick(() => {
                const field = this.$refs.fields.querySelector(`[data-field="${CSS.escape(name)}"]`);
                field?.scrollIntoView({ block: 'center' });
                field?.classList.add('ts-field-now');
                setTimeout(() => field?.classList.remove('ts-field-now'), 1700);
            });
        },
        leave(event) {
            const to = event.target.value;
            event.target.value = this.design;
            location.href = `${location.pathname}?design=${encodeURIComponent(to)}`;
        },
        keys(event) {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || event.key.toLowerCase() !== 'z' || event.target.closest?.('input, textarea, select, [contenteditable], .fi-modal')) return;
            event.preventDefault();
            this.$wire.undo(event.shiftKey ? 1 : -1);
        },

        // The preview: the next page is drawn behind the one on screen, and takes its place when it is there
        fit() {
            const desk = this.$refs.desk;
            if (!desk.clientWidth || !desk.clientHeight) return;
            this.scale = Math.min(1, (desk.clientWidth - 4) / this.width);
            this.height = Math.min((desk.clientHeight - 4) / this.scale, this.width < 500 ? 860 : 1e4);
            if (this.width < 500 && desk.clientHeight < 780) { this.scale = Math.min(this.scale, Math.max(.75, (desk.clientHeight - 4) / 780)); this.height = (desk.clientHeight - 4) / this.scale; }
            this.box = null;
            for (const frame of [this.shownFrame, this.nextFrame]) if (frame) this.size(frame);
        },
        size(frame) { Object.assign(frame.style, { width: `${this.width}px`, height: `${this.height}px`, transform: `scale(${this.scale})` }); },
        paint() {
            const at = `${this.pages[this.page]}${this.pages[this.page].includes('?') ? '&' : '?'}${this.query}=${this.compare ? this.$wire.published : this.$wire.previewed}`;
            if ((this.nextFrame ?? this.shownFrame)?.getAttribute('src') === at) return;
            this.nextFrame?.remove();
            const frame = Object.assign(document.createElement('iframe'), { title: 'Next preview', src: at, tabIndex: -1 });
            frame.setAttribute('aria-hidden', 'true');
            this.size(frame);
            frame.addEventListener('load', () => {
                if (frame !== Alpine.raw(this.nextFrame)) return;
                // The same page keeps its place.
                const old = this.shownFrame?.contentWindow;
                if (old?.location.pathname === frame.contentWindow.location.pathname) frame.contentWindow.scrollTo({ top: old.scrollY, behavior: 'instant' });
                this.shownFrame?.remove();
                frame.title = 'Preview';
                frame.removeAttribute('aria-hidden');
                [this.shownFrame, this.nextFrame, this.box] = [frame, null, null];
                this.point(frame);
            }, { once: true });
            this.nextFrame = frame;
            this.$refs.frame.append(frame);
        },

        // Pointing at a part of the page. The page itself is inert, so its parts are found by where they stand.
        point(frame) {
            const page = frame.contentDocument;
            if (!page) return;
            let wait = 0;
            page.addEventListener('mousemove', (event) => { cancelAnimationFrame(wait); wait = requestAnimationFrame(() => this.hover(page, event)); });
            page.documentElement.addEventListener('mouseleave', () => { cancelAnimationFrame(wait); });
            page.addEventListener('scroll', () => { this.box = null; }, { passive: true });
            page.addEventListener('click', (event) => { this.hover(page, event); this.pick(); });
            this.$refs.frame.onmouseleave = () => { this.box = null; };
        },
        hover(page, { clientX: x, clientY: y }) {
            if (!this.pointing) { this.box = null; return; }
            const at = (selector) => { try { return [...page.querySelectorAll(selector)]; } catch { return []; } };
            const found = [];
            const add = (el, more) => {
                const r = el.getBoundingClientRect();
                if (r.width && r.height && x >= r.left && x <= r.right && y >= r.top && y <= r.bottom && el.checkVisibility()) found.push({ r, size: r.width * r.height, ...more });
            };
            for (const { part, selector, label } of this.parts) if (Object.values(this.fields).some((field) => field.parts.includes(part) && (!field.page || field.page === this.page))) at(selector).forEach((el) => add(el, { part, label }));
            const sections = Object.keys(this.fields).find((name) => this.fields[name].sections && this.fields[name].page === this.page);
            if (sections) at('[data-pw-block]').forEach((el) => add(el, { section: sections, block: el.dataset.pwBlock, label: this.fields[sections].label }));
            const best = found.sort((a, b) => a.size - b.size)[0];
            const s = this.scale;
            this.box = best ? { ...best, r: null, left: Math.max(0, best.r.left * s), top: Math.max(0, best.r.top * s), width: Math.min(best.r.width * s, this.width * s), height: best.r.height * s } : null;
            if (best?.section) this.box.label = this.$refs.fields.querySelector(`[data-part="${CSS.escape(best.block)}"] .ts-part-name`)?.textContent ?? best.label;
        },
        pick() {
            if (!this.box) return;
            if (this.box.section) {
                const block = this.box.block;
                this.edit(this.box.section);
                this.pointed = block;
            } else {
                Object.assign(this, { tab: 'design', group: null, search: '', part: this.box.part, looking: false });
            }
            this.$refs.fields.closest('.ts-body').scrollTop = 0;
        },
        move(by) {
            const list = [...this.$refs.fields.querySelectorAll(`[data-field="${CSS.escape(this.box.section)}"] [data-part]:not(.is-off)`)].map((el) => el.dataset.part);
            const at = list.indexOf(this.box.block);
            if (at < 0) return;
            if (by) { if (at + by < 0 || at + by >= list.length) return; [list[at], list[at + by]] = [list[at + by], list[at]]; } else list.splice(at, 1);
            this.$wire.arrange(this.box.section, list);
        },
    });
    window.Alpine ? Alpine.data('themeStudio', themeStudio) : document.addEventListener('alpine:init', () => Alpine.data('themeStudio', themeStudio));
</script>
@endassets
