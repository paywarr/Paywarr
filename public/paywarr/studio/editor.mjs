// Paywarr Studio: puts the draft (workspace.mjs), the screen (panels, fields, dialogs) and the shop's picture (frame.mjs) together, and talks to the server.
import { esc, icon, morph, speak, t } from './dom.mjs'
import { badLink, clean, combine, compare, stages, Workspace } from './workspace.mjs'
import { devices, Frame, Pictures, Previews } from './frame.mjs'
import { cellName, screen } from './panels.mjs'
import { dialog } from './dialogs.mjs'

/** The calls of the Livewire page. Only a drawing can be called off, so a save on its way is never lost. */
export function transport(wire) {
    return {
        preview: async (document, page, stage, signal, answers = 'ready', data = 'demo') => {
            signal?.throwIfAborted()
            const stop = signal && wire.$interceptAction('studioPreview', ({ action, onFinish }) => {
                const abort = () => action.cancel()
                signal.addEventListener('abort', abort, { once: true })
                onFinish(() => signal.removeEventListener('abort', abort))
            })
            let answer
            try { answer = wire.studioPreview(document, page, stage, answers, data) } finally { stop?.() }
            return signal ? Promise.race([answer, new Promise((_, no) => signal.addEventListener('abort', () => no(signal.reason), { once: true }))]) : answer
        },
        review: document => wire.reviewWorkspace(document), write: (document, publish, note) => wire.writeWorkspace(document, publish, note),
        versions: () => wire.workspaceVersions(), restore: number => wire.restoreWorkspace(number), discard: () => wire.discardWorkspace(), remove: id => wire.deleteWorkspaceCopy(id),
        export: document => wire.exportWorkspace(document), import: file => wire.importWorkspace(file), raw: () => wire.rawWorkspace(),
    }
}

const sizes = { spine: 260, tools: 352, strip: 206 }, limits = { spine: [48, 360], tools: [280, 520], strip: [120, 420] }
const value = text => text === 'true' ? true : text === 'false' ? false : text
/** What a new part says until the owner writes something. */
const words = {
    'core.hero': { title: 'A headline worth reading', text: 'One or two lines that say why.', button: 'See plans', link: 'shop' }, 'core.text': { title: 'A heading', text: 'Write something your customers need to know.' },
    'core.banner': { text: 'One message that should be seen.' }, 'core.button': { text: 'See plans', link: 'shop' }, 'core.faq': { title: 'A question people ask', text: 'And the answer.' },
}

export function mount(root, setup, api = setup) {
    speak(setup.words)
    // PHP writes an empty map as a list.
    for (const key of ['copies', 'capabilities', 'details', 'ideas']) if (Array.isArray(setup[key])) setup[key] = { ...setup[key] }
    setup.live = clean(setup.live || setup.document)
    const ws = new Workspace(setup), still = matchMedia('(prefers-reduced-motion: reduce)'), narrow = () => innerWidth <= 900, tall = () => !narrow() && innerHeight > 820
    const store = `paywarr.studio.${setup.user}.`
    const recall = (key, other) => { try { return localStorage.getItem(store + key) ?? other } catch { return other } }
    const remember = (key, what) => { try { localStorage.setItem(store + key, what) } catch { /* a private window */ } }
    const s = {
        ws, still, limits, found: [], sizes: Object.fromEntries(Object.entries(sizes).map(([key, size]) => [key, Number(recall(key, size)) || size])),
        ui: { look: recall('look', 'dark'), lens: 'story', group: null, low: '', spine: recall('spineOpen') === 'true', sheet: false, scope: 'theme', css: 'global', item: null, query: '', detail: '', find: '', hit: 0, words: '', dialog: null, bad: {}, problems: [], away: 0, note: '', full: false, live: false },
        leave: setup.leave || location.pathname,
        low: () => ws.ui.view === 'pages' ? s.ui.low && 'story' : s.ui.low === 'css' && ws.ui.mode !== 'advanced' ? '' : s.ui.low,
        drawer: () => s.low() === 'css',
        changes: () => ws.diff(setup.live, ws.doc),
        address: more => {
            const url = new URL(location.href)
            for (const key of ['copy', 'view']) url.searchParams.delete(key)
            for (const [key, one] of Object.entries(more)) url.searchParams.set(key, one)
            return url.href
        },
        liveLine: () => {
            const count = s.changes().length, version = Number(setup.version)
            return !version ? t('Nothing published from Studio yet') : !count ? t('Version :version is live, and your draft is the same', { version }) : t(count === 1 ? 'Version :version is live. 1 change waits here' : 'Version :version is live. :count changes wait here', { version, count })
        },
        saved: (retry = true) => {
            const clock = saving.at && new Date(saving.at * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
            const say = saving.state === 'failed' ? `${t('Could not save.')} ${esc(saving.why || '')}` : saving.state === 'saving' ? t('Saving…') : ws.dirty ? t('Not saved yet') : clock ? t('Draft saved :time', { time: clock }) : ''
            return `<span class="saved ${saving.state}" role="status">${say}${retry && saving.state === 'failed' ? `<button data-do="save">${t('Try again')}</button>` : ''}</span>`
        },
    }
    const { ui } = s, saving = { state: '', at: setup.savedAt, line: Promise.resolve(), paused: false }
    ui.previewData = 'demo'
    if (narrow()) ws.ui.device = 'mobile'
    if (recall('mode') === 'advanced') ws.ui.mode = 'advanced'

    const main = document.createElement('div'), extra = document.createElement('div')
    main.className = 'story'
    main.id = 'studio'
    extra.className = 'story-extra'
    extra.innerHTML = '<div id="ghost" hidden></div><div id="drop" hidden></div><div id="toast" popover="manual"></div><div id="say" class="sr" aria-live="polite"></div>'
    root.querySelector('[role=status]')?.remove()
    root.append(main, extra)
    const el = id => root.querySelector('#' + id)

    // Drawing

    let queued = 0
    const render = () => { queued ||= requestAnimationFrame(now) }
    function now() {
        cancelAnimationFrame(queued)
        queued = 0
        if (!root.isConnected) return
        Object.assign(main.dataset, { look: ui.look, stage: ws.ui.stage, view: ws.ui.view, mode: ws.ui.mode })
        main.classList.toggle('full', ui.full)
        for (const [key, size] of Object.entries(s.sizes)) main.style.setProperty('--' + key, size + 'px')
        morph(main, screen(s) + dialog(s))
        const open = el('dlg')
        if (open && !open.open) {
            // The one whose place it took is gone; what had the focus before the first is where it returns.
            open.showModal()
            if (!open.querySelector('[autofocus]')) open.querySelector('.body')?.focus()
        }
        fit()
        paint()
        pictures()
        comparing()
        place()
    }

    /** The page grows out of its tile, and back. */
    function zoom(apply) {
        if (still.matches || !document.startViewTransition || document.hidden) {
            apply()
            return render()
        }
        document.startViewTransition(() => { apply(); now() })
    }

    const say = text => { el('say').textContent = text }
    let hushing
    function toast(text, kind = 'ok', act) {
        const box = el('toast')
        box.className = kind
        box.innerHTML = `${icon(kind === 'warn' ? 'warn' : 'check')}<span>${esc(text)}</span>${act ? `<button data-do="${act[1]}">${esc(act[0])}</button>` : ''}<button data-do="hush" aria-label="${t('Close')}">${icon('close', 14)}</button>`
        // Shown again, so that it lies over a dialog that was opened later.
        if (box.matches(':popover-open')) box.hidePopover()
        box.showPopover()
        clearTimeout(hushing)
        hushing = setTimeout(function away() { box.matches(':hover,:focus-within') ? hushing = setTimeout(away, 2000) : act_.hush() }, 7000)
        say(text)
    }

    // The canvas

    const previews = new Previews(api.preview)
    let frame, drawing, wanted = '', revealing = null

    /** What the picture needs of the document: one page, and nothing kept for later. */
    function slim(document, page) {
        const { templates, pages, css, season, ...rest } = document, here = JSON.stringify([pages[page], document.shared])
        const node = Object.fromEntries(Object.entries(css?.node || {}).filter(([id]) => here.includes(`"${id}"`)))
        return JSON.parse(JSON.stringify({ ...rest, pages: { [page]: pages[page] || { regions: {} } }, css: css && { global: css.global, page: css.page?.[page] && { [page]: css.page[page] }, node } }))
    }

    function fit() {
        const canvas = el('canvas'), sheet = canvas?.querySelector('.sheet')
        if (!sheet) { frame = null; wanted = ''; return }
        if (frame?.host !== sheet) {
            frame = new Frame(sheet, t('Preview'))
            frame.onlength = long
            wanted = ''
            canvas.addEventListener('scroll', () => { frame?.scroll(canvas.scrollTop); place() }, { passive: true })
        }
        const [, width, height] = devices[ws.ui.device], pad = ui.full ? 0 : narrow() ? 8 : 20, desktop = ws.ui.device === 'desktop'
        const w = ui.full && desktop ? Math.max(320, canvas.clientWidth) : width, z = Math.min(1, (canvas.clientWidth - pad * 2) / w), free = Math.max(240, (canvas.clientHeight - pad * 2) / z)
        const h = Math.round(desktop ? free : Math.min(height, free))
        Object.assign(sheet.style, { width: w * z + 'px', height: h * z + 'px', top: pad + 'px' })
        if (frame.width !== w || frame.height !== h || frame.scale !== z) frame.fit(w, h, z)
        long()
    }
    function long() {
        const canvas = el('canvas'), run = canvas?.querySelector('.run')
        if (!run || !frame?.frame) return
        run.style.height = canvas.clientHeight + Math.max(0, frame.length - frame.height) * frame.scale + 'px'
        frame.scroll(canvas.scrollTop)
    }

    async function paint() {
        if (!frame || ws.ui.view === 'pages') return
        const { page, stage, night } = ws.ui, source = ui.full && ui.live ? setup.live : ws.doc, sent = slim(source, page), key = JSON.stringify([sent, page, stage, night, ws.ui.answers, ui.previewData]), into = frame
        if (key === wanted) return
        wanted = key
        drawing?.abort()
        const { signal } = drawing = new AbortController()
        try {
            await new Promise(done => setTimeout(done, 70))
            signal.throwIfAborted()
            const answer = await previews.get(sent, page, stage, signal, ws.ui.answers, ui.previewData)
            signal.throwIfAborted()
            if (into !== frame) return
            const other = into.page !== page
            await into.show(picture(answer, page), { layout: ws.pages[page].layout, page, theme: sent.parent, shop: setup.shop, night })
            if (other) el('canvas')?.scrollTo(0, 0)
            note('')
        } catch (error) {
            if (signal.aborted) return
            wanted = ''
            note(`${t('Preview not available')}. ${error.message === 'Preview not available' ? '' : error.message}`)
        }
        if (revealing) reveal(revealing)
        place()
        pictures()
    }
    const picture = (answer, page) => ({ ...answer, closed: answer.closed && t('Customers do not come here until the shop has: :what', { what: setup.capabilities[ws.pages[page].needs]?.name || '' }) })
    function note(text) {
        if (ui.note === text) return
        ui.note = text
        render()
    }

    function reveal(id) {
        const part = frame?.part(id), canvas = el('canvas')
        if (!part) { revealing = id; return }
        revealing = null
        const box = frame.box(part), area = canvas.getBoundingClientRect()
        if (box.top < area.top + 56 || box.top > area.bottom - 90) canvas.scrollBy({ top: box.top - area.top - 70, behavior: still.matches ? 'auto' : 'smooth' })
    }

    /** Puts the line around the chosen part, and its tools above it. */
    function place(over) {
        const line = el('sel'), caps = el('caps'), hov = el('hov'), canvas = el('canvas')
        if (!line) return
        const area = canvas.getBoundingClientRect(), part = !ui.full && !drag && frame?.part(ws.ui.selected)
        const put = (node, target, grow) => {
            node.hidden = !target
            if (!target) return null
            const r = frame.box(target)
            Object.assign(node.style, { left: r.left - area.left - grow + 'px', top: r.top - area.top - grow + 'px', width: r.width + grow * 2 + 'px', height: r.height + grow * 2 + 'px' })
            return r
        }
        const r = put(line, part, 6)
        put(hov, over && over !== part && !drag ? over : null, 5)
        caps.hidden = !r || r.bottom < area.top + 10 || r.top > area.bottom - 20
        if (caps.hidden) return
        const { offsetWidth: w, offsetHeight: h } = caps, above = r.top - area.top - h - 14
        caps.style.top = (above >= 4 ? above : Math.min(Math.max(6, r.top - area.top + 6), area.height - h - 6)) + 'px'
        caps.style.left = Math.max(6, Math.min(r.left - area.left - 6, area.width - w - 6)) + 'px'
        caps.classList.toggle('up', r.top - area.top > area.height * .55)
    }

    // One page of the wall at a time, for someone who rests on it.

    let resting, peeking
    function peek(page) {
        if (peeking?.page === page) return
        clearTimeout(resting)
        peeking?.stop.abort()
        peeking?.host.replaceChildren()
        peeking = null
        if (!page) return
        const stop = new AbortController()
        peeking = { page, stop, host: root.querySelector(`[data-key="peek-${page}"]`) }
        const { host } = peeking
        resting = setTimeout(async () => {
            try {
                const { stage, night } = ws.ui, sent = slim(ws.doc, page), answer = await previews.get(sent, page, stage, stop.signal, ws.ui.answers, ui.previewData)
                if (!host.isConnected || stop.signal.aborted) return
                const small = new Frame(host, ''), [, width] = devices[ws.ui.device], z = host.clientWidth / width
                small.fit(width, Math.ceil(host.clientHeight / z), z)
                await small.show(picture(answer, page), { layout: ws.pages[page].layout, page, theme: sent.parent, shop: setup.shop, night })
                if (stop.signal.aborted) host.replaceChildren()
            } catch {
                if (stop.signal.aborted) return
                ui.missed = page
                render()
            }
        }, 260)
    }

    // Small pictures of widgets and looks, in the shop's own style

    const kept = new Map()
    let picturing = 0
    async function pictures() {
        const turn = ++picturing
        for (const host of root.querySelectorAll('[data-thumbs]')) {
            const cards = [...host.querySelectorAll('[data-thumb]')], into = host.querySelector('.thumbs'), chosen = ws.locate(ws.ui.selected)?.node
            const { parent, tokens, at } = ws.doc, style = JSON.stringify([parent, tokens, at])
            const nodes = cards.map(card => {
                const [type, variant] = card.dataset.thumb.split('|'), base = host.dataset.thumbs === 'looks' && chosen?.type === type ? chosen : { type, version: ws.widgets[type].version, props: words[type] }
                return [card, { type, version: base.version, variant, props: base.props, style: base.style, children: base.children }]
            }).filter(([, node]) => !ws.widgets[node.type].children || node.children?.length)
            const ask = nodes.filter(([, node]) => !kept.has(style + JSON.stringify(node)))
            try {
                if (ask.length) {
                    // Not while the page itself is waiting to be drawn.
                    await new Promise(done => setTimeout(done, 350))
                    if (turn !== picturing) return
                    let count = 0
                    const fresh = node => ({ ...node, id: 'th' + count++, when: undefined, hidden: undefined, children: node.children?.map(fresh) })
                    const pages = { dashboard: [], home: [] }
                    for (const [, node] of ask) pages[ws.widgets[node.type].pages.includes('dashboard') ? 'dashboard' : 'home'].push([style + JSON.stringify(node), fresh(node)])
                    for (const [page, list] of Object.entries(pages)) {
                        for (let i = 0; i < list.length; i += 40) {
                            const some = list.slice(i, i + 40), main_ = []
                            for (let j = 0; j < some.length; j += 10) main_.push({ id: 'box' + j, type: 'core.section', version: 1, children: some.slice(j, j + 10).map(([, node]) => node) })
                            const answer = await previews.get(JSON.parse(JSON.stringify({ schema: 1, contract: 1, parent, tokens, at, child: ws.doc.child, pages: { [page]: { regions: { main: ws.widgets[some[0][1].type].root ? some.map(([, node]) => node) : main_ } } } })), page, 'active')
                            const found = document.createElement('template')
                            found.innerHTML = answer.regions.main
                            for (const [key, node] of some) kept.set(key, { html: found.content.querySelector(`[data-node="${node.id}"]`)?.outerHTML || '', answer })
                            if (kept.size > 200) kept.delete(kept.keys().next().value)
                        }
                    }
                }
                if (turn !== picturing || !host.isConnected) return
                const from = host.getBoundingClientRect(), cells = []
                let data
                for (const [card, node] of nodes) {
                    const one = kept.get(style + JSON.stringify(node))
                    card.classList.toggle('drawn', !!one?.html)
                    if (!one?.html) continue
                    data = one.answer
                    const r = card.getBoundingClientRect()
                    cells.push({ key: card.dataset.thumb, html: one.html, x: r.left - from.left + host.scrollLeft, y: r.top - from.top + host.scrollTop, w: r.width, h: r.height, z: host.dataset.thumbs === 'looks' ? .55 : .36 })
                }
                if (!data) continue
                into.pictures ??= new Pictures(into)
                await into.pictures.draw(data, parent, cells, host.scrollWidth, Math.max(...cells.map(one => one.y + one.h)), ws.ui.night)
            } catch { /* The icon stands there already. */ }
        }
    }

    async function comparing() {
        for (const host of root.querySelectorAll('[data-compare]')) {
            if (host.frame) continue
            const { page, stage, night } = ws.ui, sent = slim(host.dataset.compare === 'live' ? setup.live : ws.doc, page), small = host.frame = new Frame(host, '')
            try {
                const answer = await previews.get(sent, page, stage, undefined, ws.ui.answers, ui.previewData)
                small.fit(390, 700, Math.min(1, host.clientWidth / 390))
                await small.show(picture(answer, page), { layout: ws.pages[page].layout, page, theme: sent.parent, shop: setup.shop, night })
                small.fit(390, Math.max(700, small.length), small.scale)
                host.style.setProperty('--long', small.length * small.scale + 'px')
            } catch { host.textContent = t('Preview not available') }
        }
    }

    // Changing

    let autosave, reviewing
    function changed() {
        clearTimeout(autosave)
        clearTimeout(reviewing)
        ui.sure = ''
        if (saving.state === 'failed') saving.state = ''
        if (ws.dirty && ui.dialog?.[0] !== 'exit') autosave = setTimeout(save, 1100)
        reviewing = setTimeout(review, 500)
        render()
    }
    async function review() {
        const document = ws.doc
        try {
            const found = await api.review(document)
            if (document !== ws.doc) return
            ui.problems = found.problems
            ui.away = found.away
            render()
        } catch { /* The server checks again when it is published. */ }
    }
    /** Does it, or says why not. */
    function attempt(apply) {
        try {
            const did = apply()
            changed()
            return did !== false
        } catch (error) {
            if (!(error instanceof Error) || error instanceof TypeError) console.error(error)
            toast(error.message, 'warn')
            render()
            return false
        }
    }
    function told(id) {
        const row = ws.locate(id)
        if (row) say(t(':name is now number :at of :all in :where', { name: ws.nameOf(row.node), at: row.at + 1, all: row.list.length, where: ws.locate(row.parent) ? ws.nameOf(ws.locate(row.parent).node) : ws.pages[row.page].layout.find(one => one.region === row.region)?.name || '' }))
    }
    const place_ = (what, to) => attempt(() => ws.place(what, ...to)) && (what.id ? select(what.id) : reveal(ws.ui.selected), told(ws.ui.selected))
    function replace(label, document) {
        ws.edit(label, draft => {
            for (const key of Object.keys(draft)) delete draft[key]
            Object.assign(draft, structuredClone(clean(document)))
            return null
        })
    }
    function select(id) {
        const row = ws.locate(id)
        ws.ui.selected = row ? id : null
        if (row) {
            if (row.page !== ws.ui.page && !row.shared) ws.ui.page = row.page
            if (ws.ui.view === 'pages') view('edit')
            reveal(id)
        }
        render()
    }

    // Saving

    const save = () => saving.line = saving.line.then(() => write(false))
    async function write(publish, words_ = '', exiting = false) {
        clearTimeout(autosave)
        if (saving.paused || !root.isConnected || (!publish && !ws.dirty) || (!exiting && ui.dialog?.[0] === 'exit')) return
        const document = ws.doc
        saving.state = 'saving'
        render()
        try {
            const answer = await api.write(document, publish, words_)
            if (answer.conflict) {
                saving.state = ''
                return meet(answer.theirs, publish)
            }
            if (!answer.saved) throw Error(answer.error || '')
            Object.assign(saving, { state: 'saved', at: answer.at })
            ws.markSaved(document)
            if (document.child) {
                setup.copies[document.child.id] = document.child.name
                const url = new URL(location.href)
                if (url.searchParams.get('copy') !== document.child.id) {
                    url.searchParams.set('copy', document.child.id)
                    history.replaceState(history.state, '', url)
                }
            }
            if (publish) {
                setup.live = clean(answer.live)
                setup.version = answer.version
                setup.active = true
                ui.words = ''
                act_.close()
                toast(t('Published. This is what customers see now.'))
            }
            if (ws.dirty && ui.dialog?.[0] !== 'exit') autosave = setTimeout(save, 1100)
        } catch (error) {
            Object.assign(saving, { state: 'failed', why: error.message })
            if (publish) toast(error.message || t('Could not publish. Your draft is still here.'), 'warn')
        }
        render()
    }
    /** Someone else saved meanwhile. What does not collide is put together; for the rest the person chooses. */
    function meet(theirs, publishing) {
        const other = clean(theirs || ws.base), rows = compare(ws.base, ws.doc, other)
        if (rows.some(row => row.mine && row.theirs)) {
            saving.paused = true
            ui.theirs = other
            ui.clash = rows.map(row => ({ ...row, keep: true }))
            ui.dialog = ['conflict']
            return render()
        }
        together(other, [])
        toast(publishing ? t('Someone else changed the draft a moment ago. Both are in it now: look it over, then publish again.') : t('Someone else changed other things here. Both are in your draft.'), 'ok', [t('Undo'), 'undo'])
    }
    function together(theirs, keep) {
        const next = combine(ws.base, ws.doc, theirs, keep)
        replace(t('Put together'), next)
        ws.markSaved(theirs)
        saving.paused = false
        ui.clash = ui.theirs = null
        changed()
    }
    function file(name, text) {
        const link = document.createElement('a')
        link.href = URL.createObjectURL(new Blob([text], { type: 'application/json' }))
        link.download = name
        link.click()
        setTimeout(() => URL.revokeObjectURL(link.href), 1000)
    }
    /** Asks the server and shows what it refused. */
    async function ask(call) {
        try {
            const answer = await call()
            if (!answer?.error) return answer
            toast(answer.error, 'warn')
        } catch { toast(t('The shop did not answer. Try again.'), 'warn') }
        return null
    }

    // The three views of one draft

    function view(to, push = true) {
        const was = ws.ui.view
        ws.ui.view = to
        if (to === 'pages') { ui.kept = [ws.ui.page, ws.ui.selected]; ws.ui.selected = null; ui.lens = 'story' }
        else {
            if (was === 'pages' && ui.kept?.[0] === ws.ui.page && ws.locate(ui.kept[1])) ws.ui.selected = ui.kept[1]
            if (to === 'customer') { ui.lens = 'story'; ui.group = 'when' }
            else { if (ui.lens === 'story') ui.lens = 'design'; if (ui.group === 'when') ui.group = null }
        }
        ui.low = to === 'customer' ? 'story' : to === 'pages' && tall() ? 'story' : ''
        ui.sheet = false
        peek(null)
        if (was !== to) say(t({ customer: 'Customer', pages: 'Pages', edit: 'Edit' }[to]))
        if (!push) return
        const url = new URL(location.href)
        url.searchParams.set('view', to)
        if (url.href !== location.href) history.pushState(null, '', url)
    }
    const sheet = () => { ui.sheet = narrow() }

    /** What the buttons do: data-do="name and values". */
    const act_ = {
        hush: () => { if (el('toast').matches(':popover-open')) el('toast').hidePopover() },
        ui: (key, to) => { ws.ui[key] = value(to); if (key === 'device') ws.ui.only &&= ws.screen !== 'desktop'; if (key === 'mode') remember('mode', to); if (['stage', 'answers'].includes(key)) ui.previewData = 'demo'; render() },
        set: (key, to) => { ui[key] = value(to); render() },
        open: (...what) => {
            ui.dialog = what
            ui.sure = ui.failed = ''
            if (what[0] === 'find') Object.assign(ui, { find: '', hit: 0 })
            if (what[0] === 'details') ui.detail = ''
            if (what[0] === 'publish') review()
            if (what[0] === 'exit') clearTimeout(autosave)
            if (what[0] === 'history' && !what[1]) {
                ui.versions = null
                api.versions().then(list => { ui.versions = list; render() }, () => { ui.failed = t('The shop did not answer. Try again.'); render() })
            }
            // At once, so that what is typed next lands in it.
            now()
        },
        close: () => { const exiting = ui.dialog?.[0] === 'exit'; ui.dialog = null; el('dlg')?.close(); if (exiting && ws.dirty) changed(); else render() },
        previewData: data => { ui.previewData = data; render() },
        exit: async choice => {
            if (ui.exiting) return
            ui.exiting = true
            render()
            await saving.line
            if (choice === 'save' && ws.dirty && ui.dialog?.[0] === 'exit') await write(false, '', true)
            if (ui.dialog?.[0] === 'exit' && (choice === 'discard' || !ws.dirty)) {
                ui.leaving = true
                location.assign(s.leave)
                return
            }
            ui.exiting = false
            render()
        },
        view: to => { if (to !== ws.ui.view) (to === 'pages' || ws.ui.view === 'pages') ? zoom(() => view(to)) : (view(to), render()) },
        enter: (page, stage) => { act_.close(); zoom(() => { ws.ui.page = page; if (stage) { ws.ui.stage = stage; ui.previewData = 'demo' } view(stage ? 'customer' : 'edit') }) },
        go: page => { ws.ui.page = page; ws.ui.selected = null; if (ws.ui.view === 'pages') view('edit'); render() },
        sel: id => select(id), group: id => { ui.group = id; sheet(); render() },
        lens: id => { ui.lens = id; ws.ui.selected = null; if (id === 'css') ws.ui.mode = 'advanced'; sheet(); render() },
        low: id => {
            const closing = s.low() === id, pages = ws.ui.view === 'pages'
            ui.sheet = false
            if (id === 'story' && !pages) view(closing ? 'edit' : 'customer')
            else {
                if (!pages && ws.ui.view === 'customer') view('edit')
                ui.low = closing ? '' : id
            }
            render()
        },
        spine: () => { ui.spine = !ui.spine; remember('spineOpen', ui.spine); render() },
        appearance: () => { ui.look = ui.look === 'light' ? 'dark' : 'light'; remember('look', ui.look); render() },
        full: () => { ui.full = !ui.full; ui.live = false; render() },
        undo: () => { const what = ws.undo(-1); if (what) { say(t('Undone: :what', { what })); changed() } }, redo: () => { const what = ws.undo(1); if (what) { say(t('Done again: :what', { what })); changed() } },
        save: () => { saving.state = ''; save() },
        why: slot => { const area = ws.pages[ws.ui.page].layout.find(one => one.slot === slot); toast(`${t(':name stays here.', { name: area.label })} ${area.reason}`, 'warn') },

        add: type => { const what = { node: { ...ws.make(type), ...(words[type] ? { props: Object.fromEntries(Object.entries(words[type]).map(([k, v]) => [k, k === 'link' ? v : t(v)])) } : {}) } }; place_(what, ws.spot(what)) },
        addShared: ref => { act_.close(); const what = { type: 'core.shared', ref }; place_(what, ws.spot(what)) },
        up: id => nudge(id, 'up'), down: id => nudge(id, 'down'), in: id => nudge(id, 'in'), out: id => nudge(id, 'out'),
        place: (id, parent) => { act_.close(); place_({ id }, [parent]) },
        dup: id => attempt(() => ws.duplicate(id)) && reveal(ws.ui.selected),
        del: id => { const name = ws.nameOf(ws.locate(id).node); if (attempt(() => ws.remove(id))) toast(t(':name is removed', { name }), 'ok', [t('Undo'), 'undo']) },
        hide: id => { const { node } = ws.locate(id); attempt(() => ws.change(id, t(node.hidden ? 'Show :name' : 'Hide :name', { name: ws.nameOf(node) }), { hidden: node.hidden ? undefined : true })) },
        lock: id => { const { node } = ws.locate(id); attempt(() => ws.change(id, t(node.locked ? 'Unlock :name' : 'Lock :name', { name: ws.nameOf(node) }), { locked: node.locked ? undefined : true })) },
        reset: id => attempt(() => ws.reset(id)), detach: id => attempt(() => ws.detach(id)),
        variant: (id, variant) => attempt(() => ws.change(id, t('Look'), { variant })),
        effect: (id, effect) => { if (attempt(() => ws.change(id, t('Movement'), { effect: effect === 'none' ? undefined : effect }))) setTimeout(act_.replay, 500) },
        prop: (id, key, ...to) => attempt(() => ws.setProp(id, field(id, key), to.join(' '))),
        step: (id, key, by) => { const one = field(id, key), { node } = ws.locate(id); attempt(() => ws.setProp(id, one, Math.min(one.max, Math.max(one.min, Number(ws.prop(node, one)) + Number(by))))) },
        token: (scope, id, key, to) => attempt(() => ws.setToken(scope, id, key, to)), untoken: (scope, id, key) => attempt(() => ws.setToken(scope, id, key, null)),
        preset: key => attempt(() => ws.usePreset(key)),
        parent: key => attempt(() => {
            const child = ws.doc.child, name = child?.name || `${setup.parents[key].name} ${t('copy')}`
            if (key === ws.doc.parent) return false
            ws.theme(name, key, !child)
            if (!child) toast(t('You now work in a copy, “:name”. The theme you came from is untouched.', { name }), 'ok', [t('Undo'), 'undo'])
        }),
        level: motion => { attempt(() => ws.edit(t('Movement'), doc => { doc.motion = motion })); setTimeout(act_.replay, 500) },
        season: key => attempt(() => ws.edit(t('Season'), doc => { doc.season = key })),
        replay: () => frame?.replay(),
        when: (id, kind, one) => {
            const { node } = ws.locate(id)
            if (kind === 'stages') return attempt(() => ws.paint([{ id, stage: one, visible: !ws.who(node).now.includes(one) }]))
            const all = ['desktop', 'tablet', 'mobile'], had = node.when?.devices || all, next = all.filter(key => (key === one) !== had.includes(key))
            attempt(() => { if (!next.length) throw Error(t('Then nobody would see it. Use Hide instead')); return ws.setWhen(id, kind, next, next.length === 3) })
        },
        need: (id, kind, one) => {
            const had = (ws.locate(id).node.when?.[kind] || []).map(String), next = had.includes(one) ? had.filter(key => key !== one) : [...had, one]
            attempt(() => ws.setWhen(id, kind, kind === 'needs' ? next : next.map(Number)))
        },
        onlyFor: () => {
            const { stage } = ws.ui, text = { guest: 'Create an account and be ready in two minutes.', new: 'New here? Every plan starts at once.', unpaid: 'A payment is waiting. Pay, and nothing stops.', expired: 'Welcome back. Start again and keep your settings.' }[stage] || 'Thank you for being with us.'
            const what = { node: { ...ws.make('core.banner'), props: { text: t(text) }, when: { stages: [stage] } } }
            ui.group = 'content'
            place_(what, ws.spot(what))
        },
        idea: key => {
            const idea = setup.ideas[key], old = { page: ws.ui.page, stage: ws.ui.stage }
            act_.close()
            Object.assign(ws.ui, { page: idea.page, stage: idea.stage, selected: null })
            if (ws.ui.view === 'pages') view('customer')
            if (!attempt(() => { ws.drop(t(idea.name), idea.nodes, idea.region) })) return void Object.assign(ws.ui, old)
            reveal(ws.ui.selected)
            toast(t('Done. You now see it as: :name', { name: t(stages[idea.stage]) }), 'ok', [t('Undo'), 'undo'])
        },
        useTemplate: key => { act_.close(); let left = 0; if (attempt(() => { left = ws.drop(t('Use a template'), ws.doc.templates[key].nodes) }) && left) toast(t(':count parts do not fit on this page and were left out', { count: left }), 'warn') },
        forget: (kind, key) => attempt(() => ws.forget(kind, key)),

        menu: (what, id, one) => {
            const { item } = ws.menuItem(id) || {}, all = { devices: ['desktop', 'tablet', 'mobile'], stages: Object.keys(stages).filter(key => key !== 'guest') }[what]
            if (what === 'sel') { ui.item = ui.item === id ? null : id; return render() }
            if (what === 'preset') return attempt(() => ws.menuPreset(id, one))
            if (what === 'group') return attempt(() => { ui.item = ws.menuAdd({ label: t('New group'), children: [] }) })
            if (what === 'del') return attempt(() => ws.menuRemove(id))
            if (what === 'icon') return attempt(() => ws.menuEdit(t('Icon'), id, found => { found.item.icon = one }))
            if (all) { const had = item.when?.[what] || all, next = all.filter(key => (key === one) !== had.includes(key)); return attempt(() => ws.menuWhen(id, what, next, next.length === all.length)) }
            attempt(() => ws.menuMove(id, what))
        },

        css: scope => { ui.css = scope; ws.ui.mode = 'advanced'; if (ws.ui.view === 'pages') view('edit'); if (narrow()) { ui.lens = 'css'; ws.ui.selected = null; ui.sheet = true } else { if (ws.ui.view === 'customer') view('edit'); ui.low = 'css' } act_.close() },
        cssClear: () => { if (attempt(() => ws.setCss(ui.css, ''))) toast(t('The CSS here is cleared'), 'ok', [t('Undo'), 'undo']) },
        cssLine: line => { const area = el('css'), lines = area.value.split('\n'), from = lines.slice(0, line - 1).join('\n').length + (line > 1 ? 1 : 0); area.focus(); area.setSelectionRange(from, from + (lines[line - 1] || '').length) },
        goToken: key => { act_.close(); if (!setup.tokens[key].simple) ws.ui.mode = 'advanced'; ui.scope = 'theme'; act_.lens('design'); requestAnimationFrame(() => requestAnimationFrame(() => { const one = el('t-theme-' + key) || root.querySelector(`[data-key="t-theme-${key}"] button`); one?.scrollIntoView({ block: 'center' }); one?.focus() })) },
        problem: at => {
            const one = ui.problems[at]
            act_.close()
            if (one.page && ws.pages[one.page]) ws.ui.page = one.page
            if (one.kind === 'colour') return act_.goToken(one.token || 'ink')
            if (one.kind === 'css') return act_.css(one.where === 'global' ? 'global' : one.where === 'page' ? (ws.ui.page = one.id, 'page') : one.id)
            if (one.id) { ui.group = 'content'; select(one.id) }
        },

        publish: () => { saving.line = saving.line.then(() => write(true, ui.words)) },
        restore: async number => {
            // What waits is saved first, so the version comes back over the newest draft.
            await save()
            const answer = await ask(() => api.restore(number))
            if (!answer) return
            const { child } = ws.doc, document = clean({ ...answer.document, ...(child ? { child } : {}) })
            act_.close()
            replace(t('Bring a version back'), document)
            if (!child) ws.markSaved(ws.doc)
            changed()
            toast(t('Version :number is in your draft. Customers do not see it yet.', { number: Number(number) }), 'ok', [t('Undo'), 'undo'])
        },
        theirs: () => { const other = ui.theirs; act_.close(); replace(t('Use only theirs'), other); ws.markSaved(other); saving.paused = false; ui.clash = null; changed() },
        merge: () => { const { clash, theirs } = ui; ui.clash = clash; act_.close(); together(theirs, clash.filter(row => row.keep).map(row => row.key)) },
        discard: async () => {
            if (ui.sure !== 'draft') { ui.sure = 'draft'; return render() }
            await saving.line
            if (!await ask(api.discard)) return
            act_.close()
            replace(t('Back to what is live'), setup.live)
            ws.markSaved(ws.doc)
            changed()
            toast(t('Your draft is now the same as what is live'), 'ok', [t('Undo'), 'undo'])
        },
        deleteCopy: async id => {
            if (ui.sure !== id) { ui.sure = id; return render() }
            if (await ask(() => api.remove(id))) delete setup.copies[id]
            ui.sure = ''
            render()
        },
        export: async () => { const answer = await ask(() => api.export(ws.doc)); if (answer) file(`${(ws.doc.child?.name || setup.parents[ws.doc.parent].name).toLowerCase().replace(/[^a-z0-9]+/g, '-')}.json`, answer.file) },
        raw: async () => { const answer = await ask(api.raw); if (answer) file('draft.json', answer.file) },
        fresh: () => { saving.paused = setup.broken = false; act_.close(); ws.markSaved({}); save() },
        guide: () => act_.open('guide'),
        run: at => { const one = s.found[at]; act_.close(); act(one.act) },
    }
    const field = (id, key) => ws.widget(ws.locate(id).node).fields.find(one => one.id === key)
    function nudge(id, way) { if (attempt(() => ws.nudge(id, way))) { ws.ui.selected = id; reveal(id); told(id) } }
    const act = line => { const [name, ...rest] = line.split(' '); act_[name]?.(...rest.map(one => one === '-' ? null : one)) }

    /** What typing and choosing does: data-in="name and values". */
    const type = {
        page: to => act_.go(to), set: (to, key) => { ui[key] = to; render() }, find: to => { Object.assign(ui, { find: to, hit: 0 }); render() },
        prop: (to, id, key) => attempt(() => ws.setProp(id, field(id, key), to)),
        token: (to, scope, id, key) => attempt(() => ws.setToken(scope, id, key, setup.tokens[key].type === 'range' ? Number(to) : to)),
        hex: (to, scope, id, key) => { if (/^#[0-9a-f]{6}$/i.test(to)) attempt(() => ws.setToken(scope, id, key, to.toLowerCase())) },
        link: (to, id, key) => { const at = `${id} ${key}`; delete ui.bad[at]; ui.linkOpen = to === '…' ? at : ''; to === '…' ? render() : attempt(() => ws.setProp(id, field(id, key), to)) },
        url: (to, id, key) => address(`${id} ${key}`, to, () => ws.setProp(id, field(id, key), to)),
        menuLabel: (to, id) => attempt(() => ws.menuEdit(t('Text in the menu'), id, ({ item }) => { if (to || !item.place) item.label = to || t('Link'); else delete item.label }, 'menu' + id)),
        menuLink: (to, id) => address('menu ' + id, to, () => ws.menuEdit(t('Address'), id, ({ item }) => { item.link = to })),
        menuPlace: place => place && attempt(() => { ui.item = ws.menuAdd({ place }) }),
        css: to => attempt(() => ws.setCss(ui.css, to)),
        name: to => { if (to.trim()) attempt(() => ws.theme(to.trim(), ws.doc.parent)) },
        keep: (key, mine) => { ui.clash.find(row => row.key === key).keep = mine === '1'; render() },
        file: async (_, input) => {
            const chosen = input.files[0]
            if (!chosen) return
            ui.failed = ''
            try {
                const answer = chosen.size > setup.limits.bytes * 2 ? { error: t('This file is too large to be a theme.') } : await api.import(await chosen.text())
                if (answer.error) throw Error(answer.error)
                await save()
                act_.close()
                replace(t('Import a theme'), answer.document)
                changed()
                toast(t('The theme is a copy of its own now. Customers do not see it yet.'), 'ok', [t('Undo'), 'undo'])
            } catch (error) { ui.failed = error.message || t('The shop did not answer. Try again.'); input.value = ''; render() }
        },
    }
    function address(at, to, apply) {
        const why = badLink(to, setup.places)
        if (why) { ui.bad[at] = { value: to, why: t(why) }; return render() }
        delete ui.bad[at]
        attempt(apply)
    }

    let caret = null
    const forms = {
        address: ({ link }) => address('address', link, () => { ui.item = ws.menuAdd({ link, label: t('New link'), icon: 'link' }) }),
        copy: ({ name }) => { act_.close(); if (attempt(() => ws.theme(name.trim(), ws.doc.parent, true))) toast(t('You now work in “:name”. The theme you came from is untouched.', { name })) },
        reuse: ({ name }, id) => { if (attempt(() => ws.reuse(id, name.trim()))) act_.close() }, template: ({ name }) => attempt(() => ws.saveTemplate(name.trim())),
        detail: ({ format, missing }, id, key, detail) => {
            const one = field(id, key), was = String(ws.prop(ws.locate(id).node, one) ?? ''), at = caret?.[0] === `${id} ${key}` ? caret[1] : was.length
            act_.close()
            attempt(() => ws.setProp(id, one, `${was.slice(0, at)}{{${detail}|${format || ''}|${missing.replace(/[|{}]/g, '')}}}${was.slice(at)}`))
        },
    }

    // Listening

    const read = attribute => attribute.split(' ').map(one => one === '-' ? null : one)
    root.addEventListener('click', event => {
        if (swallow) { swallow = false; return event.preventDefault() }
        const canvas = event.target.closest('.canvas')
        if (canvas) return choose(event)
        for (const open of root.querySelectorAll('details.pop[open]')) if (!open.contains(event.target)) open.open = false
        const off = event.target.closest('[aria-disabled=true]')
        if (off) { const why = off.title || off.querySelector('small')?.textContent; return why ? toast(why, 'warn') : undefined }
        const button = event.target.closest('[data-do]')
        if (!button) return
        const pop = button.closest('details.pop')
        if (pop) pop.open = false
        act(button.dataset.do)
    })
    function choose(event) {
        if (ui.full) return
        const hit = frame?.at(event.clientX, event.clientY), part = hit?.closest('[data-node]'), slot = hit?.closest('[data-slot]')
        if (part) { ui.sheet = false; ws.ui.selected = part.dataset.node; if (!ws.locate(part.dataset.node)) ws.ui.selected = null; render() }
        else if (slot) act_.why(slot.dataset.slot)
        else if (hit?.closest('.pw-menu')) act_.lens('nav')
        else { ws.ui.selected = null; render() }
    }
    const late = ['url', 'menuLink', 'file', 'menuPlace', 'link', 'page', 'name', 'keep']
    const typed = event => {
        const line = event.target.dataset?.in
        if (!line) return
        const [name, ...rest] = read(line)
        if ((event.type === 'change') !== (late.includes(name) || event.target.nodeName === 'SELECT')) return
        type[name](event.target.value, ...rest, event.target)
    }
    root.addEventListener('input', typed)
    root.addEventListener('change', typed)
    root.addEventListener('focusout', event => { const line = event.target.dataset?.in; if (line?.startsWith('prop ')) caret = [line.slice(5), event.target.selectionStart] })
    root.addEventListener('submit', event => {
        event.preventDefault()
        const [name, ...rest] = event.target.dataset.form.split(' ')
        forms[name](Object.fromEntries(new FormData(event.target)), ...rest)
    })
    root.addEventListener('close', event => {
        if (event.target.id !== 'dlg' || !ui.dialog || event.target.dataset.key !== 'dlg-' + ui.dialog[0]) return
        if (ui.dialog[0] === 'exit') return act_.close()
        // These two have to be answered: until then nothing is saved.
        if (!(ui.dialog[0] === 'broken' && setup.broken) && !(ui.dialog[0] === 'conflict' && ui.clash)) ui.dialog = null
        remember('seen', 1)
        render()
    }, true)
    for (const kind of ['pointerover', 'focusin']) root.addEventListener(kind, event => {
        if (ws.ui.view !== 'pages' || event.pointerType === 'touch') return
        const tile = event.target.closest('[data-tile]')?.dataset.tile
        if (tile || kind === 'pointerover') peek(tile)
    })
    root.addEventListener('pointermove', event => {
        if (drag || ui.full || event.pointerType !== 'mouse') return
        place(event.target.closest('.canvas') ? frame?.at(event.clientX, event.clientY)?.closest('[data-node]') : null)
    }, { passive: true })

    const keys = event => {
        const command = event.ctrlKey || event.metaKey, key = event.key.toLowerCase(), hold = event.target.closest('[data-hold]'), stop = () => event.preventDefault()
        const writing = event.target.matches('input:not([type=range],[type=checkbox],[type=radio],[type=color]),textarea,select'), open = ui.dialog?.[0], id = ws.ui.selected
        if (open === 'find') {
            const count = s.found.length
            if (key === 'arrowdown' || key === 'arrowup') { stop(); ui.hit = count ? (ui.hit + (key === 'arrowdown' ? 1 : count - 1)) % count : 0; render(); return void requestAnimationFrame(() => requestAnimationFrame(() => el('hit' + ui.hit)?.scrollIntoView({ block: 'nearest' }))) }
            if (key === 'enter' && count) { stop(); return act_.run(ui.hit) }
        }
        if (command && key === 'k') { stop(); return act_.open('find') }
        if (command && key === 's') { stop(); return act_.save() }
        if (open) return
        if (hold && resize(hold.dataset.hold, event.key)) return stop()
        if (key === 'escape') {
            stop()
            if (drag) return drop(false)
            if (ui.full) return act_.full()
            if (ui.sheet) { ui.sheet = false; return render() }
            if (writing) return event.target.blur()
            if (id) return select(null)
            return ws.ui.view === 'pages' ? undefined : act_.view('pages')
        }
        if (command && !writing && (key === 'z' || key === 'y')) { stop(); return key === 'y' || event.shiftKey ? act_.redo() : act_.undo() }
        if (writing || ws.ui.view === 'pages' || ui.full && key !== 'f') return
        const way = { arrowup: 'up', arrowdown: 'down', arrowleft: 'out', arrowright: 'in' }[key]
        if (event.altKey && way && id) { stop(); return nudge(id, way) }
        if (command && key === 'd' && id) { stop(); return act_.dup(id) }
        if (command || event.altKey || !event.target.closest('.canvas,.spine')) return
        if ((key === 'arrowup' || key === 'arrowdown') && event.target.closest('.canvas')) {
            stop()
            const rows = ws.entries(), at = rows.findIndex(row => row.node.id === id), next = rows[key === 'arrowdown' ? Math.min(at + 1, rows.length - 1) : Math.max(at - 1, 0)]
            if (next) { select(next.node.id); say([ws.nameOf(next.node), ws.widget(next.node)?.name, ws.unseen(next.node)].filter(Boolean).join(', ')) }
            return
        }
        if (key === 'f') return act_.full()
        if (!id) return
        if (key === 'delete' || key === 'backspace') { stop(); act_.del(id) } else if (key === 'h') act_.hide(id); else if (key === 'm') act_.open('move', id)
    }

    // The handles between the panels

    function resize(name, key, to) {
        const sign = name === 'spine' ? 1 : -1, step = { ArrowRight: 10, ArrowDown: 10, ArrowLeft: -10, ArrowUp: -10 }[key], [least, most] = limits[name]
        const room = name === 'strip' ? innerHeight - 380 : innerWidth - 500 - (name === 'spine' ? s.sizes.tools : ui.spine ? s.sizes.spine : 48)
        const next = to ?? (key === 'Home' ? least : key === 'End' ? most : key === 'Enter' ? sizes[name] : step ? s.sizes[name] + step * sign : NaN)
        if (Number.isNaN(next)) return false
        s.sizes[name] = Math.round(Math.max(least, Math.min(most, Math.max(least, room), next)))
        remember(name, s.sizes[name])
        render()
        return true
    }
    root.addEventListener('dblclick', event => { const hold = event.target.closest('[data-hold]'); if (hold) resize(hold.dataset.hold, 'Enter') })

    // Dragging, with mouse, pen or finger; and drawing over the squares

    let drag = null, press = null, swallow = false, stroke = null
    root.addEventListener('pointerdown', event => {
        swallow = false
        if (event.button) return
        const hold = event.target.closest('[data-hold]'), cell = event.target.closest('[data-paint]'), handle = event.target.closest('[data-drag]')
        if (hold) {
            const name = hold.dataset.hold, from = name === 'strip' ? event.clientY : event.clientX, was = s.sizes[name]
            event.preventDefault()
            hold.focus()
            hold.setPointerCapture(event.pointerId)
            hold.onpointermove = move => resize(name, '', was + ((name === 'strip' ? move.clientY : move.clientX) - from) * (name === 'spine' ? 1 : -1))
            hold.onpointerup = hold.onpointercancel = () => { hold.onpointermove = null }
            return
        }
        if (cell) { stroke = { on: cell.getAttribute('aria-pressed') !== 'true', first: cell, cells: new Map() }; return }
        if (handle && (event.pointerType === 'mouse' || handle.classList.contains('grip'))) press = { what: handle.dataset.drag, x: event.clientX, y: event.clientY }
        else if (event.pointerType === 'mouse' && !ui.full && event.target.closest('.canvas')) {
            const part = frame?.at(event.clientX, event.clientY)?.closest('[data-node]')
            const row = part && ws.locate(part.dataset.node)
            if (row && !row.shared && !row.locked && !row.node.locked) press = { what: 'move ' + part.dataset.node, x: event.clientX, y: event.clientY }
        }
    })
    addEventListener('pointermove', moving, { passive: false })
    function moving(event) {
        if (stroke) {
            const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-paint]')
            if (cell && (cell !== stroke.first || stroke.cells.size)) for (const one of [stroke.first, cell]) {
                const [id, stage] = one.dataset.paint.split(' ')
                stroke.cells.set(one.dataset.paint, { id, stage, visible: stroke.on })
                one.setAttribute('aria-pressed', stroke.on)
            }
            return
        }
        if (!press && !drag) return
        if (!drag) {
            if (Math.hypot(event.clientX - press.x, event.clientY - press.y) < 6) return
            const [kind, id] = press.what.split(' '), node = kind === 'move' ? ws.locate(id).node : ws.make(kind === 'new' ? id : 'core.shared', kind === 'shared' ? id : undefined)
            drag = { inside: kind === 'move', what: kind === 'move' ? { id } : kind === 'new' ? { type: id } : { type: 'core.shared', ref: id }, kind, node }
            el('ghost').textContent = ws.nameOf(node)
            el('ghost').hidden = false
            document.documentElement.classList.add('studio-drag')
            frame?.doc?.documentElement.classList.add('drag')
            getSelection()?.removeAllRanges()
            place()
        }
        event.preventDefault()
        const { clientX: x, clientY: y } = event, canvas = el('canvas'), area = canvas?.getBoundingClientRect()
        el('ghost').style.translate = `${x + 14}px ${y + 12}px`
        if (area && x > area.left && x < area.right && y > area.top - 40 && y < area.bottom + 40) {
            const by = y < area.top + 40 ? -14 : y > area.bottom - 40 ? 14 : 0
            // Something carried in from the shelf passes the edge first; that is no wish to scroll.
            if (!by) drag.inside = true
            if (drag.inside) canvas.scrollBy(0, by)
        }
        aim(x, y)
    }
    function show(r, why, inside) {
        const line = el('drop'), area = el('canvas')?.getBoundingClientRect()
        let { left, top, width, height } = r
        if (inside && area && top < area.bottom && top + height > area.top && left > area.left - 9) { height = Math.min(top + height, area.bottom) - Math.max(top, area.top); top = Math.max(top, area.top) }
        line.hidden = false
        line.className = `${why ? 'no' : ''} ${inside ? 'fill' : ''}`
        Object.assign(line.style, { left: left + 'px', top: top + 'px', width: width + 'px', height: height + 'px' })
        line.textContent = why || ''
    }
    /** Where it would land, by the same rules as every other way of placing. */
    function aim(x, y) {
        const under = document.elementFromPoint(x, y), row = under?.closest?.('[data-row]'), head = under?.closest?.('[data-area]')
        const to = (parent, index, r, inside) => { drag.to = [parent, index]; drag.why = ws.refusal(drag.what, parent, settle(parent, index)); show(r, drag.why, inside) }
        el('drop').hidden = true
        drag.to = null
        if (head) { const r = head.getBoundingClientRect(); return to(head.dataset.area, 0, { left: r.left, top: r.bottom - 2, width: r.width, height: 3 }) }
        if (row) {
            const at = ws.locate(row.dataset.row), r = row.getBoundingClientRect(), part = (y - r.top) / r.height
            if (ws.widget(at.node)?.children && part > .3 && part < .8) return to(at.node.id, undefined, r, true)
            return to(at.parent, at.at + (part > .5 ? 1 : 0), { left: r.left, top: (part > .5 ? r.bottom : r.top) - 1, width: r.width, height: 3 })
        }
        const doc = frame?.doc
        if (!under?.closest?.('.canvas') || !doc) return
        const hit = frame.at(x, y), slot = hit?.closest('[data-slot]')
        if (slot) { const area = ws.pages[ws.ui.page].layout.find(one => one.slot === slot.dataset.slot); drag.to = []; drag.why = t(':name is fixed. Place it above or below', { name: area.label }); return show(frame.box(slot), drag.why, true) }
        const holds = node => node.dataset.region || (node.dataset.node !== drag.what.id && !ws.widget(drag.node)?.root && !ws.locate(node.dataset.node)?.shared && ws.widget(ws.locate(node.dataset.node)?.node || {})?.children)
        let box = hit?.closest('[data-node],[data-region]')
        while (box && !holds(box)) box = box.parentElement?.closest('[data-node],[data-region]')
        if (!box) {
            const middle = one => { const r = frame.box(one); return Math.max(r.top - y, y - r.bottom, 0) }
            box = [...doc.querySelectorAll('[data-region]')].sort((a, b) => middle(a) - middle(b))[0]
            if (!box) return
        }
        const parent = box.dataset.region || box.dataset.node, kids = [...box.querySelectorAll('[data-node]')].filter(one => one.parentElement.closest('[data-node],[data-region]') === box)
        const list = box.dataset.region ? ws.doc.pages[ws.ui.page]?.regions[parent] || [] : ws.locate(parent).node.children || [], r = frame.box(box)
        if (!kids.length) return to(parent, undefined, r, true)
        const beside = kids[0].parentElement === box && doc.defaultView.getComputedStyle(box).gridTemplateColumns.split(' ').length > 1
        const at = kids.findIndex(kid => { const k = frame.box(kid); return beside ? y < k.bottom && x < k.left + k.width / 2 : y < k.top + k.height / 2 })
        const next = kids[at], k = frame.box(next || kids.at(-1)), index = next ? list.findIndex(node => node.id === next.dataset.node) : list.findIndex(node => node.id === kids.at(-1).dataset.node) + 1
        to(parent, index, beside ? { left: (next ? k.left - 6 : k.right + 3) - 1, top: k.top, width: 3, height: k.height } : { left: r.left, top: (next ? k.top - 8 : k.bottom + 5) - 1, width: r.width, height: 3 })
    }
    /** Moving down in the same list: it leaves a gap behind first. */
    function settle(parent, index) {
        const row = drag.what.id && ws.locate(drag.what.id)
        return row && index !== undefined && row.parent === parent && row.at < index ? index - 1 : index
    }
    function drop(ok) {
        const { to, why, what, kind } = drag || {}
        for (const id of ['ghost', 'drop']) el(id).hidden = true
        document.documentElement.classList.remove('studio-drag')
        frame?.doc?.documentElement.classList.remove('drag')
        const index = to?.length && settle(...to)
        press = drag = null
        swallow = true
        setTimeout(() => { swallow = false })
        if (!ok || !to) return place()
        if (why) return toast(why, 'warn')
        if (kind === 'new') return place_({ node: { ...ws.make(what.type), ...(words[what.type] ? { props: Object.fromEntries(Object.entries(words[what.type]).map(([k, v]) => [k, k === 'link' ? v : t(v)])) } : {}) } }, [to[0], index])
        place_(what, [to[0], index])
    }
    const up = () => {
        if (stroke) {
            const cells = [...stroke.cells.values()]
            stroke = null
            if (cells.length) { swallow = true; setTimeout(() => { swallow = false }); attempt(() => ws.paint(cells)) }
            return
        }
        drag ? drop(true) : press = null
    }
    const cancel = () => { stroke = press = null; if (drag) drop(false) }
    const noselect = event => { if (drag) event.preventDefault() }

    // Coming and going

    const back = () => { const to = new URL(location.href).searchParams.get('view'); view(['customer', 'pages', 'edit'].includes(to) ? to : 'customer', false); render() }
    const leaving = event => { if (!ui.leaving && (ws.dirty || saving.state === 'saving')) event.preventDefault() }
    const listen = [['pointerup', up], ['pointercancel', cancel], ['resize', render], ['popstate', back], ['beforeunload', leaving]]
    listen.forEach(([name, call]) => addEventListener(name, call))
    document.addEventListener('selectstart', noselect)
    document.addEventListener('keydown', keys)
    still.addEventListener('change', render)
    const gone = new MutationObserver(() => {
        if (root.isConnected) return
        gone.disconnect()
        listen.forEach(([name, call]) => removeEventListener(name, call))
        removeEventListener('pointermove', moving)
        document.removeEventListener('selectstart', noselect)
        document.removeEventListener('keydown', keys)
        clearTimeout(autosave)
        drawing?.abort()
    })
    gone.observe(document.body, { childList: true, subtree: true })

    back()
    if (setup.broken) { saving.paused = true; ui.dialog = ['broken'] }
    else if (!recall('seen')) ui.dialog = ['guide']
    now()
    review()
    return s
}
export { cellName }
