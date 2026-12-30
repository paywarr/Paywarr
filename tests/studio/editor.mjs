import test from 'node:test'
import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { badLink, clean, combine, compare, Workspace } from '../../public/paywarr/studio/workspace.mjs'
import { transport } from '../../public/paywarr/studio/editor.mjs'
import { Previews } from '../../public/paywarr/studio/frame.mjs'

const setup = JSON.parse(execFileSync('php', [fileURLToPath(new URL('setup.php', import.meta.url))]))
const open = document => new Workspace({ ...structuredClone(setup), ...(document ? { document } : {}) })
const order = w => w.doc.pages.dashboard.regions.main.map(node => node.id)

test('views, screens and modes never fork the draft or its history', () => {
    const w = open()
    w.add('core.text', 'main')
    const { doc, ui: { selected } } = w
    for (const view of ['pages', 'edit', 'customer']) Object.assign(w.ui, { view, device: 'mobile', mode: 'advanced', stage: 'unpaid' })
    assert.equal(w.doc, doc)
    w.undo()
    assert.equal(w.locate(selected), null)
    w.undo(1)
    assert.equal(w.locate(selected).node.type, 'core.text')
})

test('moving, duplicating and locking never damage a subtree', () => {
    const w = open()
    assert.throws(() => w.add('core.text', 'membership'))
    assert.throws(() => w.move('two', 'inner'))
    assert.throws(() => w.move('two', 'two'))
    w.duplicate('two')
    const copy = w.locate(w.ui.selected).node
    assert.notEqual(copy.children[0].id, 'inner')
    w.change('two', 'Lock', { locked: true })
    for (const act of [() => w.move('inner', 'main'), () => w.remove('inner'), () => w.remove('two'), () => w.setProp('inner', { id: 'title' }, 'x')]) assert.throws(act)
    w.change('two', 'Unlock', { locked: undefined })
    w.move('inner', 'main', 0)
    assert.equal(order(w)[0], 'inner')
    w.undo()
    assert.equal(w.locate('inner').parent, 'two')
})

test('the keys walk past, into and out of containers', () => {
    const w = open()
    w.nudge('three', 'up')
    assert.deepEqual(order(w), ['one', 'three', 'two'])
    w.nudge('three', 'in')
    assert.equal(w.locate('three').parent, 'two')
    w.nudge('three', 'out')
    assert.deepEqual(order(w), ['one', 'two', 'three'])
    assert.throws(() => w.nudge('three', 'out'))
})

test('a wrong place says why and leaves history and selection alone', () => {
    const w = open(), before = JSON.stringify([w.doc, w.index, w.ui])
    w.ui.page = 'login'
    assert.match(w.refusal({ type: 'shop.invoices' }, 'brand'), /signed-in/)
    assert.throws(() => w.add('shop.invoices', 'brand'))
    w.ui.page = 'dashboard'
    assert.equal(w.refusal({ type: 'core.text' }, 'main'), '')
    assert.equal(JSON.stringify([w.doc, w.index, w.ui]), before)
})

test('typing is one step, and undo names it', () => {
    const w = open(), field = { id: 'text', name: 'Text', type: 'text' }
    for (const text of ['a', 'ab', 'abc']) w.setProp('one', field, text)
    assert.ok(w.undoLabel)
    w.undo()
    assert.equal(w.locate('one').node.props.text, 'First')
    w.undo(1)
    assert.equal(w.locate('one').node.props.text, 'abc')
})

test('depth and size limits refuse the whole change', () => {
    const w = open()
    let parent = 'main'
    assert.throws(() => { for (let i = 0; i < 6; i++) { w.add('core.grid', parent); parent = w.ui.selected } })
    const { doc } = w
    assert.throws(() => { for (let i = 0; i < 20; i++) w.add('core.text', 'main') })
    assert.notEqual(w.doc, doc)
    assert.ok(w.doc.pages.dashboard.regions.main.length <= 12)
})

test('a stroke over the squares is one step, and nobody left is refused', () => {
    const w = open(), cells = visible => ['active', 'expired'].map(stage => ({ id: 'one', stage, visible }))
    w.paint(cells(false))
    assert.deepEqual(w.who(w.locate('one').node).now, ['new', 'many', 'unpaid'])
    w.undo()
    assert.equal(w.locate('one').node.when, undefined)
    w.undo(1)
    w.paint(cells(true))
    assert.equal(w.locate('one').node.when, undefined)
    assert.equal(w.count('dashboard', 'new'), 3)
})

test('values: theme, page, part and screen, each with its way back', () => {
    const w = open()
    w.setToken('theme', null, 'radius', 14)
    w.setToken('part', 'one', 'radius', 4)
    w.ui.device = 'mobile'
    w.ui.only = true
    w.setToken('theme', null, 'space', 12)
    assert.equal(w.token('theme', null, 'space').value, 12)
    w.ui.device = 'desktop'
    w.ui.only = false
    assert.notEqual(w.token('theme', null, 'space').value, 12)
    assert.deepEqual([w.token('part', 'one', 'radius').value, w.token('part', 'one', 'radius').below], [4, 14])
    w.setToken('part', 'one', 'radius', null)
    assert.equal(w.locate('one').node.style, undefined)
    assert.equal(w.token('part', 'one', 'radius').value, 14)
})

test('a copy and another base theme keep every change; undo goes all the way back', () => {
    const w = open(), { doc } = w
    w.setToken('theme', null, 'radius', 14)
    w.change('one', 'Look', { variant: 'strong' })
    w.theme('Harbor winter', 'paywarr-nova', true)
    const { id } = w.doc.child
    assert.match(id, /^[a-f0-9]{32}$/)
    assert.deepEqual([w.doc.parent, w.doc.tokens.radius, w.locate('one').node.variant, order(w)], ['paywarr-nova', 14, 'strong', ['one', 'two', 'three']])
    w.theme('Harbor winter', 'paywarr-default')
    assert.equal(w.doc.child.id, id)
    while (w.undoLabel) w.undo()
    assert.deepEqual(w.doc, doc)
})

test('reusable parts change everywhere, and can be made independent', () => {
    const w = open()
    w.reuse('one', 'Offer')
    const ref = Object.keys(w.doc.shared)[0], text = { id: 'text', name: 'Text', type: 'text' }
    w.ui.page = 'subscriptions'
    w.place({ type: 'core.shared', ref }, w.pages.subscriptions.layout.find(one => one.region).region)
    assert.deepEqual(w.uses(ref).sort(), ['dashboard', 'subscriptions'])
    w.setProp(w.doc.shared[ref].node.id, text, 'Everywhere')
    const here = w.entries().find(row => row.node.ref === ref).node.id
    w.detach(here)
    assert.deepEqual(w.uses(ref), ['dashboard'])
    assert.ok(w.entries().some(row => row.node.props?.text === 'Everywhere'))
})

test('the menu keeps what the shop needs', () => {
    const w = open(), kept = w.menu.find(item => w.required(item))
    assert.throws(() => w.menuRemove(kept.id))
    const count = w.menu.length, id = w.menuAdd({ link: '/tickets', label: 'Help', icon: 'link' })
    assert.equal(w.menu.length, count + 1)
    w.menuRemove(id)
    assert.equal(w.menu.length, count)
    w.menuPreset('mobile', 'bottom')
    assert.equal(w.doc.navigation.preset.mobile, 'bottom')
})

test('links that run code or leave https are refused where they are typed', () => {
    for (const link of ['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,x', 'http://example.com', '//example.com', '/admin', '/x"onclick=', 'example']) assert.ok(badLink(link, setup.places), link)
    for (const link of ['shop', '/products/plan', 'https://example.com/help', 'mailto:help@example.com']) if (link !== 'shop' || setup.places.shop) assert.equal(badLink(link, setup.places), '', link)
})

test('two people: what does not collide is kept, the rest is a choice', () => {
    const base = clean(setup.document), mine = structuredClone(base), theirs = structuredClone(base)
    mine.tokens = { radius: 4, space: 30 }
    theirs.tokens = { radius: 20 }
    theirs.pages.home = { regions: { hero: [{ id: 'x', type: 'core.text', version: 1 }] } }
    const both = compare(base, mine, theirs).filter(row => row.mine && row.theirs)
    assert.deepEqual(both.map(row => row.path), [['tokens', 'radius']])
    assert.deepEqual(combine(base, mine, theirs, [both[0].key]).tokens, { radius: 4, space: 30 })
    assert.deepEqual(combine(base, mine, theirs).tokens, { radius: 20, space: 30 })
    assert.ok(combine(base, mine, theirs).pages.home)
})

test('every idea and starting text fits where it is meant to go', () => {
    for (const idea of Object.values(setup.ideas)) {
        const w = open()
        w.ui.page = idea.page
        w.drop('Idea', structuredClone(idea.nodes), idea.region)
        assert.ok(w.undoLabel, idea.name)
    }
})

test('a drawing can be called off, a save cannot; answers are kept', async () => {
    let cancelled = 0, asked = 0
    const wire = { $interceptAction: (name, call) => { assert.equal(name, 'studioPreview'); call({ action: { cancel: () => cancelled++ }, onFinish() {} }); return () => {} }, studioPreview: () => new Promise(() => {}) }
    const stop = new AbortController(), wait = transport(wire).preview({}, 'home', 'guest', stop.signal)
    stop.abort()
    await assert.rejects(wait)
    assert.equal(cancelled, 1)
    const previews = new Previews(async () => { asked++; return { regions: {} } })
    await previews.get({ a: 1 }, 'home', 'guest')
    await previews.get({ a: 1 }, 'home', 'guest')
    assert.equal(asked, 1)
    await assert.rejects(new Previews(async () => ({ error: 'No' })).get({}, 'home', 'guest'), /No/)
})
