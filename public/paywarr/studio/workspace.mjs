// The draft and everything that can be done to it. No page, no network: the server judges the whole result when it is saved.
import { t } from './dom.mjs'

export const stages = { guest: 'Guest', new: 'New', active: 'Active', many: 'Several', unpaid: 'Unpaid', expired: 'Expired' }
export const screens = ['desktop', 'tablet', 'mobile']
const uid = () => 'n' + crypto.randomUUID().replaceAll('-', '')
const MAPS = ['pages', 'regions', 'props', 'tokens', 'at', 'style', 'shared', 'templates', 'css', 'page', 'node', 'preset', 'when', 'tablet', 'mobile', 'dark']

const sorted = value => Array.isArray(value) ? value.map(sorted) : value && typeof value === 'object'
    ? Object.fromEntries(Object.keys(value).sort().map(key => [key, sorted(value[key])])) : value
export const same = (a, b) => JSON.stringify(sorted(a)) === JSON.stringify(sorted(b))

/** One way to write the same thing: PHP's empty lists become maps, and what says nothing is left out. */
export function clean(document) {
    const walk = (value, key) => {
        if (Array.isArray(value)) return value.length || !MAPS.includes(key) ? value.map(one => walk(one)) : {}
        if (!value || typeof value !== 'object') return value
        const next = {}
        for (const [name, one] of Object.entries(value)) {
            const made = walk(one, name)
            const empty = made && typeof made === 'object' && !Object.keys(made).length
            if (one === undefined || (empty && (name === 'children' || MAPS.includes(name) || key === 'regions' || key === 'pages')) || (key === 'css' && made === '') || ((key === 'page' || key === 'node') && made === '')
                || (made === false && ['hidden', 'locked'].includes(name))) continue
            next[name] = made
        }
        return next
    }
    const next = walk(document)
    next.pages ??= {}
    for (const page of Object.values(next.pages)) page.regions ??= {}
    return next
}

/** The parts of a document two people can change without being in each other's way. */
function units(document) {
    const found = new Map()
    const add = (path, value) => found.set(JSON.stringify(path), { path, value })
    for (const key of ['parent', 'motion', 'season']) add([key], document[key])
    add(['child', 'name'], document.child?.name)
    for (const [key, value] of Object.entries(document.tokens || {})) add(['tokens', key], value)
    for (const [screen, own] of Object.entries(document.at || {})) for (const [key, value] of Object.entries(own.tokens || {})) add(['at', screen, 'tokens', key], value)
    for (const [key, value] of Object.entries(document.navigation?.preset || {})) add(['navigation', 'preset', key], value)
    add(['navigation', 'items'], document.navigation?.items)
    add(['css', 'global'], document.css?.global)
    for (const kind of ['page', 'node']) for (const [key, value] of Object.entries(document.css?.[kind] || {})) add(['css', kind, key], value)
    for (const kind of ['pages', 'shared', 'templates']) for (const [key, value] of Object.entries(document[kind] || {})) add([kind, key], value)
    return found
}

const put = (document, path, value) => {
    let at = document
    for (const key of path.slice(0, -1)) at = at[key] ??= {}
    if (value === undefined) delete at[path.at(-1)]
    else at[path.at(-1)] = structuredClone(value)
}

/** What each of two people changed since the version both started from. */
export function compare(base, mine, theirs) {
    const [a, b, c] = [base, mine, theirs].map(units)
    const rows = []
    for (const key of new Set([...a.keys(), ...b.keys(), ...c.keys()])) {
        const [before, ours, other] = [a, b, c].map(map => map.get(key)?.value)
        const row = { key, path: (a.get(key) || b.get(key) || c.get(key)).path, mine: !same(before, ours), theirs: !same(before, other) }
        if ((row.mine || row.theirs) && !same(ours, other)) rows.push(row)
    }
    return rows
}

/** Their document with my changes in it. "keep": the keys where both changed something and mine is chosen. */
export function combine(base, mine, theirs, keep = []) {
    const next = structuredClone(theirs), ours = units(mine)
    for (const row of compare(base, mine, theirs)) if (row.mine && (!row.theirs || keep.includes(row.key))) put(next, row.path, ours.get(row.key)?.value)
    // A page of mine may use a reusable part they took away.
    for (const [ref, part] of Object.entries(mine.shared || {})) if (!next.shared?.[ref] && JSON.stringify(next.pages).includes(`"${ref}"`)) (next.shared ??= {})[ref] = structuredClone(part)
    return next
}

/** Why a link would be refused; '' when it is fine. The same answers as Links::refusal, so a wrong one is told about where it is typed. */
export function badLink(link, places) {
    if (!link || link.length > 500 || /[\x00-\x20\x7f\\<>"'`{}]/.test(link)) return 'Write a page of the shop, such as /products, or an address that starts with https://'
    if (places[link] || /^[a-z][a-z0-9]*[.-][a-z0-9_-]+$/.test(link)) return ''
    if (link[0] === '/') {
        if (!/^\/(?:[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*)?\/?$/.test(link)) return 'Write only the page\'s path, such as /products'
        return /^\/(?:admin|logout|livewire|api|oauth|extensions|webhook)(?:\/|$)/i.test(link) ? 'This page is not for customers' : ''
    }
    if (/^mailto:[a-z0-9._+-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+$/i.test(link)) return ''
    if (/^[a-z][a-z0-9+.-]*:/i.test(link) && !/^https:/i.test(link)) return 'Only addresses that start with https:// are safe. Others may run code or show the page unprotected'
    return /^https:\/\/[a-z0-9-]+(?:\.[a-z0-9-]+)+(?::\d{2,5})?(?:[/?#]\S*)?$/i.test(link) ? '' : 'Write the whole address, such as https://example.com/page'
}

export class Workspace {
    constructor(setup) {
        this.setup = setup
        this.pages = setup.pages
        this.widgets = setup.widgets
        this.ui = { view: 'customer', page: setup.pages.dashboard ? 'dashboard' : Object.keys(setup.pages)[0], stage: 'active', device: 'desktop', answers: 'ready', mode: 'simple', only: false, night: false, selected: null }
        this.open(setup.document)
    }

    /** A document from the server: nothing to undo, nothing to save. */
    open(document) {
        this.history = [{ doc: clean(document), label: '', page: this.ui.page }]
        this.index = 0
        this.group = null
        this.base = this.doc
    }

    get doc() { return this.history[this.index].doc }
    get dirty() { return !same(this.doc, this.base) }
    get screen() { return this.ui.device === 'small' ? 'mobile' : this.ui.device }
    get undoLabel() { return this.index ? this.history[this.index].label : '' }
    get redoLabel() { return this.history[this.index + 1]?.label || '' }

    markSaved(document) { this.base = document }

    // Reading

    widget(node) { return this.widgets[node.type] }
    real(node) { return node?.type === 'core.shared' ? this.doc.shared?.[node.ref]?.node : node }

    /** Every part of a page in reading order. */
    entries(page = this.ui.page, doc = this.doc) {
        const rows = []
        for (const area of this.pages[page]?.layout || []) if (area.region) this.walk(doc.pages[page]?.regions?.[area.region] || [], { page, region: area.region, parent: area.region }, rows)
        return rows
    }

    walk(list, where, rows, depth = 1, locked = false) {
        list.forEach((node, at) => {
            rows.push({ ...where, node, list, at, depth, locked })
            this.walk(node.children || [], { ...where, parent: node.id }, rows, depth + 1, locked || !!node.locked)
        })
        return rows
    }

    /** A part wherever it is: this page first, then the others, then inside what is reusable ("shared" is its name). */
    locate(id, doc = this.doc) {
        if (!id) return null
        const has = rows => rows.find(row => row.node.id === id)
        let row = has(this.entries(this.ui.page, doc))
        for (const page of Object.keys(doc.pages)) row ||= has(this.entries(page, doc))
        for (const [ref, part] of Object.entries(doc.shared || {})) row ||= has(this.walk([part.node], { page: this.ui.page, region: null, parent: null, shared: ref }, []))
        return row || null
    }

    uses(ref) {
        return Object.keys(this.pages).filter(page => this.entries(page).some(({ node }) => node.ref === ref))
    }

    nameOf(node) {
        if (node.type === 'core.shared') return this.doc.shared?.[node.ref]?.name || t('Reusable part')
        const said = node.name || (node.props?.title || '').replace(/\{\{([^|}]+)[^}]*\}\}/g, (_, id) => (this.setup.details?.[id]?.name || id).toLowerCase())
        return said || this.widget(node)?.name || t('Unknown part')
    }

    lacks(type) { return (this.widgets[type]?.capabilities || []).find(need => !this.setup.capabilities?.[need]?.has) }

    /** Why this customer does not see a part here; '' when they do. */
    unseen(node, stage = this.ui.stage, screen = this.screen) {
        const widget = this.widget(this.real(node) || {}), when = node.when || {}
        if (node.hidden) return t('Hidden')
        if (!widget) return t('Its extension is off')
        if (when.stages && !when.stages.includes(stage)) return t('Not for: :who', { who: t(stages[stage]) })
        if (when.devices && !when.devices.includes(screen)) return t('Not on this screen')
        if (stage === 'guest' && widget.policy === 'owner') return t('Needs a signed-in customer')
        if ((when.products || when.categories) && !['active', 'many', 'unpaid'].includes(stage)) return t('Only with certain products')
        const need = this.lacks(widget === this.widget(node) ? node.type : this.real(node).type) || (when.needs || []).find(one => !this.setup.capabilities?.[one]?.has)
        return need ? t('Needs :what', { what: this.setup.capabilities[need].name }) : ''
    }

    reaches(page, stage) {
        const who = this.pages[page].audience
        return who === 'all' || (who === 'guest') === (stage === 'guest')
    }

    /** Parts with something to see, not the boxes around them. */
    count(page, stage) {
        const tally = list => list.reduce((sum, node) => this.unseen(node, stage) ? sum : sum + (node.children?.length || this.widget(node)?.children ? tally(node.children || []) : 1), 0)
        return Object.values(this.doc.pages[page]?.regions || {}).reduce((sum, list) => sum + tally(list), 0)
    }

    // Changing

    edit(label, apply, group = null) {
        const next = structuredClone(this.doc), selected = apply(next)
        this.check(next)
        const made = clean(next)
        if (same(this.doc, made)) {
            if (selected !== undefined) this.ui.selected = selected
            return false
        }
        const now = performance.now()
        const typing = group && group === this.group && now - this.last < 900 && this.index
        this.history.splice(this.index + (typing ? 0 : 1), Infinity, { doc: made, label, page: this.ui.page })
        if (this.history.length > 61) this.history.shift()
        this.index = this.history.length - 1
        this.group = group
        this.last = now
        if (selected !== undefined) this.ui.selected = selected
        return true
    }

    check(doc) {
        const { deep, parts, bytes } = this.setup.limits
        const ids = new Set()
        for (const page of Object.keys(doc.pages)) {
            const rows = this.entries(page, doc)
            if (rows.length > parts || rows.some(row => row.depth > deep)) throw Error(t('There is room for :parts parts on a page, :deep levels deep', { parts, deep }))
            rows.forEach(row => ids.add(row.node.id))
        }
        for (const part of Object.values(doc.shared || {})) this.walk([part.node], {}, []).forEach(row => ids.add(row.node.id))
        for (const id of Object.keys(doc.css?.node || {})) if (!ids.has(id)) delete doc.css.node[id]
        if (new TextEncoder().encode(JSON.stringify(doc)).length > bytes) throw Error(t('This theme is larger than 400 kB'))
    }

    undo(direction = -1) {
        const to = this.index + direction
        if (!this.history[to]) return ''
        const step = this.history[direction < 0 ? this.index : to]
        this.index = to
        this.group = null
        if (step.page && this.pages[step.page]) this.ui.page = step.page
        if (!this.locate(this.ui.selected)) this.ui.selected = null
        return step.label
    }

    editable(doc, id, unlocking = false) {
        const row = this.locate(id, doc)
        if (!row) throw Error(t('Choose a part first'))
        if (row.locked || (row.node.locked && !unlocking)) throw Error(t('Unlock this part first'))
        return row
    }

    // Placing

    /** Puts a part in a place, or says why it cannot be there. The same rules as Layout::nodes. */
    insert(doc, node, parent, index, page = this.ui.page) {
        const layout = this.pages[page].layout
        const area = layout.find(one => one.region && one.region === parent)
        let list, limit, only
        if (area) {
            list = ((doc.pages[page] ??= {}).regions ??= {})[parent] ??= []
            ;({ limit, only } = area)
        } else {
            if (this.widget(node)?.root) throw Error(t('A section lies directly on the page, not inside another part'))
            const row = this.editable(doc, parent)
            limit = this.widget(row.node)?.children
            if (!limit) throw Error(t(':name cannot hold other parts', { name: this.nameOf(row.node) }))
            list = row.node.children ??= []
            only = row.shared ? Object.keys(this.widgets).filter(type => type !== 'core.shared') : this.pages[row.page].layout.find(one => one.region === row.region).only
        }
        for (const { node: part } of this.walk([node], {}, [])) {
            if (!only.includes(part.type)) throw Error(this.refused(part, area?.name || layout.find(one => one.region)?.name, page))
            const inside = part.type === 'core.shared' && doc.shared?.[part.ref]?.node
            if (inside && !only.includes(inside.type)) throw Error(this.refused(inside, area?.name, page))
        }
        if (list.length >= limit) throw Error(t('There is room for :count parts here', { count: limit }))
        list.splice(index ?? list.length, 0, node)
        return node.id
    }

    refused(node, area, page) {
        return this.widget(node)?.policy === 'owner' && this.pages[page].audience === 'guest'
            ? t(':name needs a signed-in customer', { name: this.nameOf(node) }) : t(':name cannot be used on this part of :page', { name: this.nameOf(node), page: this.pages[page].name })
    }

    make(type, ref) {
        const widget = this.widgets[type]
        return { id: uid(), type, version: widget.version, ...(ref ? { ref } : {}) }
    }

    /** what: { id } to move, { type, ref } for a new one, { node } for a finished one. */
    place(what, parent, index) {
        const name = this.nameOf(what.id ? this.locate(what.id)?.node || {} : what.node || { type: what.type, ref: what.ref })
        return this.edit(t(what.id ? 'Move :name' : 'Add :name', { name }), doc => this.arrange(doc, what, parent, index))
    }

    arrange(doc, what, parent, index) {
        if (!what.id) return this.insert(doc, what.node ? this.renew(structuredClone(what.node)) : this.make(what.type, what.ref), parent, index)
        const { list, at, node, shared } = this.editable(doc, what.id)
        if (shared && !this.locate(what.id, doc).parent) throw Error(t('Choose the reusable part itself to move or remove it'))
        list.splice(at, 1)
        if (!this.pages[this.ui.page].layout.some(area => area.region === parent) && !this.locate(parent, doc)) throw Error(t('A part cannot lie inside itself'))
        return this.insert(doc, node, parent, index)
    }

    refusal(what, parent, index) {
        try {
            const next = structuredClone(this.doc)
            this.arrange(next, what, parent, index)
            this.check(next)
            return ''
        } catch (error) { return error.message }
    }

    add(type, parent, index) { return this.place({ type }, parent, index) }
    move(id, parent, index) { return this.place({ id }, parent, index) }

    /** Where a new part goes without being dragged: into the chosen container, after the chosen part, or the first area that takes it. */
    spot(what) {
        const row = this.locate(this.ui.selected), tries = []
        if (row && row.page === this.ui.page && !row.shared) {
            if (this.widget(row.node)?.children) tries.push([row.node.id])
            tries.push([row.parent, row.at + 1])
        }
        const areas = this.pages[this.ui.page].layout.filter(area => area.region)
        for (const area of [...areas.filter(one => one.region === 'main'), ...areas]) tries.push([area.region])
        return tries.find(to => !this.refusal(what, ...to)) || tries.at(-1)
    }

    /** Every place on this page, with the reason for the ones that are closed. */
    places(what) {
        const list = []
        const inside = (nodes, depth) => {
            for (const node of nodes) {
                if (!this.widget(node)?.children) continue
                list.push({ parent: node.id, name: this.nameOf(node), depth, why: this.refusal(what, node.id) })
                inside(node.children || [], depth + 1)
            }
        }
        for (const area of this.pages[this.ui.page].layout) {
            if (area.slot) list.push({ name: area.label, depth: 0, fixed: true, why: area.reason })
            else {
                list.push({ parent: area.region, name: area.name, depth: 0, why: this.refusal(what, area.region) })
                inside(this.doc.pages[this.ui.page]?.regions?.[area.region] || [], 1)
            }
        }
        return list
    }

    /** One step with the keys: past its neighbour, out of or into a container, on to the next area. */
    nudge(id, way) {
        const row = this.locate(id)
        if (!row) return false
        const up = this.locate(row.parent)
        if (way === 'up' || way === 'down') {
            const to = row.at + (way === 'up' ? -1 : 1)
            if (to >= 0 && to < row.list.length) return this.move(id, row.parent, to)
            if (up) return this.move(id, up.parent, up.at + (way === 'up' ? 0 : 1))
            const areas = this.pages[row.page].layout.filter(area => area.region).map(area => area.region)
            const next = areas[areas.indexOf(row.region) + (way === 'up' ? -1 : 1)]
            if (!next) throw Error(t(way === 'up' ? 'This is the top of the page' : 'This is the bottom of the page'))
            return this.move(id, next, way === 'up' ? undefined : 0)
        }
        if (way === 'out') {
            if (!up) throw Error(t('It already lies directly on the page'))
            return this.move(id, up.parent, up.at + 1)
        }
        const near = [row.list[row.at - 1], row.list[row.at + 1]].find(node => node && this.widget(node)?.children)
        if (!near) throw Error(t('There is no container beside it to move into'))
        return this.move(id, near.id)
    }

    renew(node) {
        node.id = uid()
        node.children?.forEach(child => this.renew(child))
        return node
    }

    duplicate(id) {
        return this.edit(t('Duplicate :name', { name: this.nameOf(this.locate(id).node) }), doc => {
            const { node, parent, at, page } = this.editable(doc, id), copy = structuredClone(node), css = doc.css?.node || {}
            const before = this.walk([copy], {}, []).map(row => row.node.id)
            this.renew(copy)
            this.walk([copy], {}, []).forEach((row, i) => { if (css[before[i]]) css[row.node.id] = css[before[i]] })
            if (!parent) throw Error(t('Choose the reusable part itself to move or remove it'))
            return this.insert(doc, copy, parent, at + 1, page)
        })
    }

    remove(id) {
        return this.edit(t('Remove :name', { name: this.nameOf(this.locate(id).node) }), doc => {
            const { list, at, parent } = this.editable(doc, id)
            if (!parent) throw Error(t('Choose the reusable part itself to move or remove it'))
            if (this.walk([list[at]], {}, []).some(row => row.node.locked)) throw Error(t('Unlock the parts inside first'))
            list.splice(at, 1)
            return (list[at] || list[at - 1])?.id || (this.locate(parent, doc) ? parent : null)
        })
    }

    change(id, label, patch, group) {
        return this.edit(label, doc => {
            const { node } = this.editable(doc, id, 'locked' in patch)
            for (const [key, value] of Object.entries(patch)) {
                if (value === undefined) delete node[key]
                else node[key] = value
            }
        }, group && id + group)
    }

    reset(id) {
        return this.change(id, t('Reset :name', { name: this.nameOf(this.locate(id).node) }), { props: undefined, style: undefined, at: undefined, variant: undefined, effect: undefined })
    }

    // Values: what a part, a page or the theme has here, and where it comes from

    /** On a tablet or phone a change is for every screen, until "only this screen" is chosen or the value already differs there. */
    target(own, key, field) {
        return this.screen !== 'desktop' && (this.ui.only || own?.at?.[this.screen]?.[field]?.[key] !== undefined) ? this.screen : 'desktop'
    }

    holder(doc, scope, id) {
        if (scope === 'theme') return doc
        return scope === 'page' ? doc.pages[this.ui.page] ??= { regions: {} } : this.editable(doc, id).node
    }

    /** { value, own, from, below }: undefined where only the design knows it. */
    token(scope, id, key) {
        const doc = this.doc, parent = this.setup.parents[doc.parent], color = this.setup.tokens[key].type === 'color', night = color && scope === 'theme' && this.ui.night
        const found = [{ value: (night || (this.ui.night && parent.dark) ? parent.dark : parent.base)?.[key], from: parent.name }]
        const add = (values, from, level, screen) => { if (values?.[key] !== undefined) found.push({ value: values[key], from, level, screen }) }
        if (night) add(doc.at?.dark?.tokens, t('Your theme, dark'), 'theme', 'dark')
        else add(doc.tokens, t('Your theme'), 'theme', 'desktop')
        const here = this.screen === 'desktop' ? null : this.screen
        if (here) add(doc.at?.[here]?.tokens, t('Your theme on this screen'), 'theme', here)
        const row = scope === 'part' ? this.locate(id) : null
        if (scope !== 'theme') {
            const page = doc.pages[row?.page || this.ui.page]
            add(page?.tokens, t('This page'), 'page', 'desktop')
            if (here) add(page?.at?.[here]?.tokens, t('This page on this screen'), 'page', here)
        }
        if (row) {
            add(row.node.style, t('Only this part'), 'part', 'desktop')
            if (here) add(row.node.at?.[here]?.style, t('Only this part, on this screen'), 'part', here)
        }
        const top = found.at(-1), below = found.at(-2)
        return { value: top.value, own: top.level === scope && (!this.ui.only || top.screen === this.screen || top.screen === 'dark'), from: top.from, below: below?.value, belowFrom: below?.from }
    }

    /** null: as it is below. */
    setToken(scope, id, key, value) {
        const rule = this.setup.tokens[key], field = scope === 'part' ? 'style' : 'tokens'
        return this.edit(value === null ? t('Reset :name', { name: rule.name.toLowerCase() }) : rule.name, doc => {
            const own = this.holder(doc, scope, id)
            const screen = rule.type === 'color' && scope === 'theme' && this.ui.night ? 'dark' : this.target(own, key, field)
            const at = screen === 'desktop' ? own : (own.at ??= {})[screen] ??= {}
            const values = at[field] ??= {}
            if (value === null) delete values[key]
            else values[key] = value
        }, value === null ? null : [scope, id, key, this.screen].join())
    }

    prop(node, field) { return node.at?.[this.screen]?.props?.[field.id] ?? node.props?.[field.id] ?? field.default }

    setProp(id, field, value) {
        return this.edit(field.name, doc => {
            const node = this.editable(doc, id).node, screen = field.screen ? this.target(node, field.id, 'props') : 'desktop'
            const at = screen === 'desktop' ? node : (node.at ??= {})[screen] ??= {}
            at.props = { ...at.props, [field.id]: value }
        }, id + field.id)
    }

    preset() {
        const shape = Object.fromEntries(Object.entries(this.doc.tokens || {}).filter(([key]) => this.setup.tokens[key]?.type !== 'color'))
        return Object.keys(this.setup.presets).find(key => same(clean({ tokens: this.setup.presets[key].tokens }).tokens || {}, shape))
    }

    usePreset(key) {
        return this.edit(this.setup.presets[key].name, doc => {
            const colors = Object.fromEntries(Object.entries(doc.tokens || {}).filter(([name]) => this.setup.tokens[name].type === 'color'))
            doc.tokens = { ...colors, ...this.setup.presets[key].tokens }
        })
    }

    // Who sees it

    /** all: the customers who come to this page and can see such a part; now: the ones who do. */
    who(node) {
        const all = Object.keys(stages).filter(stage => this.reaches(this.ui.page, stage) && (stage !== 'guest' || this.widget(this.real(node) || {})?.policy !== 'owner'))
        return { all, now: node.when?.stages?.filter(stage => all.includes(stage)) || all }
    }

    when(doc, id, kind, values, everyone) {
        const { node } = this.editable(doc, id)
        node.when = { ...node.when }
        if (!values.length || everyone) delete node.when[kind]
        else node.when[kind] = values
    }

    setWhen(id, kind, values, everyone = false) {
        return this.edit(t('Who sees :name', { name: this.nameOf(this.locate(id).node) }), doc => this.when(doc, id, kind, values, everyone))
    }

    /** One stroke across the squares is one step. */
    paint(stroke) {
        return this.edit(t('Who sees it'), doc => {
            for (const { id, stage, visible } of stroke) {
                const { node } = this.editable(doc, id), { all, now } = this.who(node)
                const next = all.filter(key => key === stage ? visible : now.includes(key))
                if (!next.length) throw Error(t('Then nobody would see it. Use Hide instead'))
                this.when(doc, id, 'stages', next, next.length === all.length)
            }
        })
    }

    // Reusable parts, page templates and ready-made ideas

    reuse(id, name) {
        return this.edit(t('Save “:name” for reuse', { name }), doc => {
            const { node, list, at, shared } = this.editable(doc, id)
            if (shared || this.walk([node], {}, []).some(row => row.node.type === 'core.shared')) throw Error(t('A reusable part cannot lie in another one'))
            const ref = uid(), { when, hidden, ...kept } = structuredClone(node)
            ;(doc.shared ??= {})[ref] = { name, node: kept }
            const css = doc.css?.node?.[id]
            const fresh = uid()
            list[at] = { id: fresh, type: 'core.shared', version: 1, ref, ...(when ? { when } : {}), ...(hidden ? { hidden } : {}) }
            if (css) doc.css.node[id] = css
            return fresh
        })
    }

    detach(id) {
        return this.edit(t('Make it independent'), doc => {
            const { node, list, at } = this.editable(doc, id)
            const { when, hidden } = node
            list[at] = { ...this.renew(structuredClone(doc.shared[node.ref].node)), ...(when ? { when } : {}), ...(hidden ? { hidden } : {}) }
            return list[at].id
        })
    }

    forget(kind, key) {
        return this.edit(t('Remove :name', { name: this.doc[kind][key].name }), doc => {
            if (kind === 'shared' && this.uses(key).length) throw Error(t('It is still used. Remove it from the pages first'))
            delete doc[kind][key]
        })
    }

    saveTemplate(name) {
        const nodes = this.entries().filter(row => row.depth === 1).map(row => row.node)
        if (!nodes.length) throw Error(t('This page has no parts of your own yet'))
        return this.edit(t('Save “:name” as a template', { name }), doc => { (doc.templates ??= {})[uid()] = { name, nodes: structuredClone(nodes) } })
    }

    /** Puts finished parts on the page in one step; what this page cannot hold is left out and counted. */
    drop(label, nodes, region) {
        let left = 0
        this.edit(label, doc => {
            let first
            for (const node of nodes) {
                const what = { node }, areas = this.pages[this.ui.page].layout.filter(area => area.region).map(area => area.region)
                const to = [region, 'main', ...areas].find(area => areas.includes(area) && (() => { try { this.arrange(structuredClone(doc), what, area); return true } catch { return false } })())
                if (to) first ??= this.arrange(doc, what, to)
                else left++
            }
            if (!first) throw Error(t('This page cannot hold any of it'))
            return first
        })
        return left
    }

    // The theme itself

    theme(name, parent, duplicate) {
        return this.edit(duplicate ? t('Duplicate the theme') : t('Theme'), doc => {
            if (duplicate || !doc.child) doc.child = { id: uid().slice(1), name }
            else doc.child.name = name
            if (parent === doc.parent) return
            doc.parent = parent
            const lists = [...Object.values(doc.pages).flatMap(page => Object.values(page.regions)), ...Object.values(doc.shared || {}).map(part => [part.node])]
            for (const { node } of lists.flatMap(list => this.walk(list, {}, []))) {
                const allowed = this.widget(node)?.designs?.[node.variant]
                if (allowed && !allowed.includes(parent)) node.variant = this.widget(node).variants[0]
            }
        })
    }

    // The menu

    get menu() { return this.doc.navigation?.items || this.setup.menu }

    /** The kind of menu on a screen, and what "As the theme" stands for. */
    menuOn(screen = this.screen) {
        const preset = this.doc.navigation?.preset?.[screen] || 'theme'
        return { preset, shape: preset === 'theme' ? this.setup.parents[this.doc.parent].menu?.[screen] || 'top' : preset }
    }

    menuItem(id, items = this.menu) {
        for (const [at, item] of items.entries()) {
            if (item.id === id) return { item, list: items, at, group: null }
            const inside = item.children?.findIndex(child => child.id === id) ?? -1
            if (inside >= 0) return { item: item.children[inside], list: item.children, at: inside, group: { item, list: items, at } }
        }
        return null
    }

    required(item) { return this.setup.places[item.place]?.required || item.children?.map(child => this.required(child)).find(Boolean) || '' }
    menuName(item) { return item.label || this.setup.places[item.place]?.name || item.place || t('Link') }

    menuPreset(screen, preset) {
        return this.edit(this.setup.menus[preset].name, doc => {
            const chosen = (doc.navigation ??= {}).preset ??= {}
            if (preset === 'theme') delete chosen[screen]
            else chosen[screen] = preset
        })
    }

    menuEdit(label, id, apply, group) {
        return this.edit(label, doc => {
            const items = (doc.navigation ??= {}).items ??= structuredClone(this.setup.menu)
            apply(id ? this.menuItem(id, items) : { list: items }, items)
            if (items.reduce((sum, item) => sum + 1 + (item.children?.length || 0), 0) > this.setup.menuLimit) throw Error(t('A menu has room for :count links', { count: this.setup.menuLimit }))
        }, group)
    }

    menuAdd(item) {
        const id = uid()
        this.menuEdit(t('Add to the menu'), null, ({ list }) => list.push({ id, ...item }))
        return id
    }

    menuMove(id, way) {
        const found = this.menuItem(id)
        return this.menuEdit(t('Move :name', { name: this.menuName(found.item) }), id, ({ item, list, at, group }) => {
            list.splice(at, 1)
            if (way === 'out' && group) return group.list.splice(group.at + 1, 0, item)
            if (way === 'in') {
                const near = [list[at - 1], list[at]].find(one => one?.children)
                if (!near || item.children) throw Error(t('Place it beside a group first'))
                if (near.when && this.required(item)) throw Error(t('That group is not shown to everyone'))
                return near.children.push(item)
            }
            list.splice(Math.max(0, at + (way === 'up' ? -1 : 1)), 0, item)
        })
    }

    menuRemove(id) {
        const { item } = this.menuItem(id), why = this.required(item)
        if (why) throw Error(t(':name stays in the menu', { name: this.menuName(item) }) + '. ' + why)
        return this.menuEdit(t('Remove :name', { name: this.menuName(item) }), id, ({ list, at }) => list.splice(at, 1))
    }

    menuWhen(id, kind, values, everyone) {
        const { item } = this.menuItem(id), why = this.required(item)
        if (why) throw Error(t(':name is always shown', { name: this.menuName(item) }) + '. ' + why)
        if (!values.length) throw Error(t('Then nobody would see it. Remove it instead'))
        return this.menuEdit(t('Who sees :name', { name: this.menuName(item) }), id, ({ item: one }) => {
            one.when = { ...one.when }
            if (everyone) delete one.when[kind]
            else one.when[kind] = values
            if (!Object.keys(one.when).length) delete one.when
        })
    }

    // CSS: scope is "global", "page" or a part's id

    css(scope) { return (scope === 'global' ? this.doc.css?.global : scope === 'page' ? this.doc.css?.page?.[this.ui.page] : this.doc.css?.node?.[scope]) || '' }

    setCss(scope, text) {
        return this.edit('CSS', doc => {
            const css = doc.css ??= {}
            if (scope === 'global') css.global = text
            else (css[scope === 'page' ? 'page' : 'node'] ??= {})[scope === 'page' ? this.ui.page : scope] = text
        }, 'css' + scope)
    }

    // Differences in words

    diff(before, after) {
        const rows = [], add = (where, text, kind = 'changed') => rows.push({ where, text, kind }), { tokens, presets: _, pages, parents, menus, places } = this.setup
        const said = (key, value) => value === undefined ? t('as the theme') : tokens[key].choices?.[value] || value + (tokens[key].unit || '')
        if (before.parent !== after.parent) add(t('Theme'), t('Built on :now, was :before', { now: parents[after.parent]?.name || after.parent, before: parents[before.parent]?.name || before.parent }))
        for (const [screen, x, y] of [['', before.tokens, after.tokens], ...['tablet', 'mobile', 'dark'].map(name => [name, before.at?.[name]?.tokens, after.at?.[name]?.tokens])]) {
            for (const key of Object.keys(tokens)) if (x?.[key] !== y?.[key]) add(t('Design'), `${tokens[key].name}${screen ? ` (${t({ tablet: 'tablet', mobile: 'phone', dark: 'dark' }[screen])})` : ''}: ${said(key, x?.[key])} → ${said(key, y?.[key])}`)
        }
        if ((before.motion || 'full') !== (after.motion || 'full')) add(t('Movement'), t({ full: 'Full', calm: 'Calm', off: 'Off' }[after.motion || 'full']))
        if ((before.season || '') !== (after.season || '') && after.season) add(t('Movement'), t('Season: :name', { name: this.setup.season?.choices[after.season] || after.season }))
        for (const screen of screens) {
            const [x, y] = [before, after].map(doc => doc.navigation?.preset?.[screen] || 'theme')
            if (x !== y) add(t('Menu'), `${t({ desktop: 'Desktop', tablet: 'Tablet', mobile: 'Phone' }[screen])}: ${menus[y].name}`)
        }
        const [old, now] = [before, after].map(doc => doc.navigation?.items || this.setup.menu)
        if (!same(old, now)) {
            const names = list => new Set(list.flatMap(item => [item, ...(item.children || [])]).map(item => item.label || places[item.place]?.name || item.place))
            const [x, y] = [names(old), names(now)], more = [...y].filter(name => !x.has(name)), less = [...x].filter(name => !y.has(name))
            if (more.length) add(t('Menu'), t('Added: :names', { names: more.join(', ') }), 'added')
            if (less.length) add(t('Menu'), t('Removed: :names', { names: less.join(', ') }), 'removed')
            if (!more.length && !less.length) add(t('Menu'), t('New order or settings'), 'moved')
        }
        for (const page of Object.keys(pages)) {
            const [x, y] = [before, after].map(doc => new Map(this.entries(page, doc).map(row => [row.node.id, row]))), name = pages[page].name
            const bare = ({ node: { children, ...node } }) => node
            for (const [id, row] of y) {
                const was = x.get(id), part = this.nameOf(row.node)
                if (!was) add(name, t(':name added', { name: part }), 'added')
                else if (!same(bare(was), bare(row))) add(name, t(row.node.hidden && !was.node.hidden ? ':name hidden' : was.node.hidden && !row.node.hidden ? ':name shown again' : same({ ...bare(was), when: 0 }, { ...bare(row), when: 0 }) ? ':name is for other customers' : ':name changed', { name: part }))
                else if (was.parent !== row.parent) add(name, t(':name moved', { name: part }), 'moved')
            }
            for (const [id, row] of x) if (!y.has(id)) add(name, t(':name removed', { name: this.nameOf(row.node) }), 'removed')
            const order = (own, other) => [...own.keys()].filter(id => other.has(id)).join()
            if (order(x, y) !== order(y, x) && !rows.some(row => row.where === name && row.kind === 'moved')) add(name, t('New order'), 'moved')
            if (!same([before.pages[page]?.tokens || {}, before.pages[page]?.at || {}], [after.pages[page]?.tokens || {}, after.pages[page]?.at || {}])) add(name, t('Design of this page'))
        }
        for (const ref of new Set([...Object.keys(before.shared || {}), ...Object.keys(after.shared || {})])) {
            const [x, y] = [before.shared?.[ref], after.shared?.[ref]]
            if (x && y && !same(x, y)) add(t('Reusable part'), t(':name changed', { name: y.name }))
        }
        if (!same(before.css || {}, after.css || {})) add('CSS', t('Your own CSS'))
        return rows
    }
}
