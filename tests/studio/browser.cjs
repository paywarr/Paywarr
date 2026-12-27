// The editor in a real browser, with a stand-in for the shop: node browser.cjs [chromium|firefox|webkit] [the number of one group]
const { chromium, firefox, webkit } = require('playwright')
const assert = require('node:assert/strict')
const { execFileSync } = require('node:child_process')
const path = require('node:path')

const root = path.resolve(__dirname, '../..'), files = path.join(root, 'public/paywarr/studio')
const setup = JSON.parse(execFileSync('php', [path.join(__dirname, 'setup.php')]))

/** Runs in the page: draws a document the way the server answers, slowly the first time, with things that must never run. */
function start({ setup, more }) {
    Object.assign(window, { writes: [], asked: 0, called: 0, off: 0, answer: null })
    const node = one => `<section data-node="${one.id}" style="padding:12px;min-height:40px">${one.type} ${one.props?.text || one.props?.title || ''}${(one.children || []).map(node).join('')}</section>`
    const api = {
        preview: async (document, page, stage, signal, answers, data) => {
            asked++; window.answers = answers; window.previewData = data
            await new Promise((done, stop) => { setTimeout(done, asked === 1 ? 300 : 30); signal?.addEventListener('abort', () => { off++; stop(signal.reason) }) })
            if (window.broken) return { error: 'Preview not available' }
            const regions = {}
            for (const area of setup.pages[page].layout) {
                regions[area.region || area.slot] = area.slot ? `<div class="slot" data-slot="${area.slot}" style="padding:12px">${area.label}</div>` : `<div data-region="${area.region}">${(document.pages[page]?.regions?.[area.region] || []).map(node).join('')}</div>`
            }
            return { regions, bar: '', menu: '<nav class="pw-menu" onclick="parent.owned=1">Menu</nav><img src="/forbidden" onerror="parent.owned=1"><script>parent.owned=1</scr' + 'ipt>', head: { key: document.parent, html: '', dark: true, both: false }, css: '', closed: false }
        },
        review: async () => ({ problems: window.problems || [], away: 0 }),
        write: async (document, publish, note) => { writes.push({ document, publish, note }); if (window.answer) { const now = answer; answer = null; return now } return { saved: true, at: 1, ...(publish ? { live: document, version: 2 } : {}) } },
        versions: async () => [{ number: 1, at: 1, by: 'Sam', note: 'First', document: setup.live }],
        restore: async () => ({ document: setup.live }), discard: async () => ({}), remove: async () => ({}), export: async () => ({ file: '{}' }), raw: async () => ({ file: '{}' }),
        import: async text => text.includes('bad') ? { error: 'This file is not a Paywarr theme' } : { document: { ...setup.document, child: { id: 'a'.repeat(32), name: 'Imported' } } },
    }
    return import('/editor.mjs').then(({ mount }) => { window.editor = mount(document.querySelector('#studio-root'), { ...structuredClone(setup), ...more }, api) })
}

async function run(name) {
    const browser = await ({ chromium, firefox, webkit })[name].launch({ executablePath: process.env.CHROME && name === 'chromium' ? process.env.CHROME : undefined })
    const errors = []
    let failed = 0
    async function open(width, height, more = {}, options = {}) {
        const page = await (await browser.newContext({ viewport: { width, height }, reducedMotion: 'reduce', ...options })).newPage()
        page.setDefaultTimeout(5000)
        page.on('pageerror', error => errors.push(error.message))
        await page.route('https://studio.test/**', route => {
            const file = new URL(route.request().url()).pathname.slice(1)
            if (!file) return route.fulfill({ contentType: 'text/html', body: '<!doctype html><link rel="stylesheet" href="/editor.css"><style>button { transition: border-color .2s }</style><div id="studio-root"><p role="status"></p></div>' })
            if (!/^[a-z]+\.(m?js|css)$/.test(file)) return route.abort()
            return route.fulfill({ path: path.join(files, file), contentType: file.endsWith('css') ? 'text/css' : 'text/javascript' })
        })
        await page.goto('https://studio.test/')
        await page.evaluate(more.guide ? () => {} : () => localStorage.setItem('paywarr.studio.1.seen', 1))
        await page.evaluate(start, { setup, more })
        await page.frameLocator('.sheet iframe').locator('[data-region]').first().waitFor({ state: 'attached', timeout: 10000 })
        return page
    }
    const step = async (what, call) => {
        try { await call(); console.log('ok  ', name, what) } catch (error) { failed++; console.log('FAIL', name, what, '\n    ', error.stack.split('\n').slice(0, 12).join('\n     ')) }
    }
    const act = (page, line) => page.locator(`[data-do="${line}"]:visible`).first().click()
    const order = page => page.evaluate(() => editor.ws.doc.pages.dashboard.regions.main.map(node => node.id))
    const box = async (page, selector) => page.frameLocator('.sheet iframe').locator(selector).boundingBox()
    const middle = b => [b.x + b.width / 2, b.y + b.height / 2]
    const settle = page => page.evaluate(() => new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done))))
    /** Picks something up and carries it; how: let go or give up. */
    async function carry(page, from, to, end = 'up') {
        await page.mouse.move(...from)
        await page.mouse.down()
        await page.mouse.move(from[0] + 12, from[1] + 2, { steps: 3 })
        await page.mouse.move(...to, { steps: 6 })
        const said = await page.locator('#drop').innerText()
        end === 'up' ? await page.mouse.up() : await page.keyboard.press('Escape').then(() => page.mouse.up())
        await settle(page)
        return said
    }

    const parts = [
        async () => {
            const page = await open(1600, 1000)
            await step('the preview is closed off: no script, no handler, no way in', async () => {
                assert.equal(await page.locator('.sheet iframe').getAttribute('sandbox'), 'allow-same-origin')
                assert.equal(await page.evaluate(() => window.owned), undefined)
                assert.equal(await page.locator('.story button').first().evaluate(one => getComputedStyle(one).transitionDuration.replace('1e-05s', '0s').replace('0.00001s', '0s')), '0s')
            })
            await step('a press on the page chooses a part, and the frame is kept while typing', async () => {
                await page.mouse.click(...middle(await box(page, '[data-node=one]')))
                assert.equal(await page.evaluate(() => editor.ws.ui.selected), 'one')
                await page.evaluate(() => { window.before = document.querySelector('.sheet iframe') })
                await act(page, 'group content')
                const field = page.getByLabel('Text', { exact: true })
                await field.fill('')
                await field.pressSequentially('Hello you')
                await page.frameLocator('.sheet iframe').getByText('Hello you').waitFor()
                assert.ok(await page.evaluate(() => before === document.querySelector('.sheet iframe') && document.activeElement.id === 'p-text'))
            })
            await step('the draft saves itself, once', async () => {
                await page.waitForFunction(() => writes.length)
                await page.getByText(/Draft saved/).waitFor()
                assert.deepEqual(await page.evaluate(() => [writes.length, writes[0].publish, writes[0].document.pages.dashboard.regions.main[0].props.text]), [1, false, 'Hello you'])
                await act(page, 'undo')
                assert.equal(await page.evaluate(() => editor.ws.locate('one').node.props.text), 'First')
            })
            await step('a part is dragged on the page, refused on a fixed area, and let go with Escape', async () => {
                await act(page, 'view edit')
                const from = middle(await box(page, '[data-node=three]')), to = await box(page, '[data-node=one]')
                await carry(page, from, [to.x + 60, to.y + 4])
                assert.deepEqual(await order(page), ['three', 'one', 'two'])
                await act(page, 'undo')
                await page.waitForTimeout(250)
                assert.match(await carry(page, middle(await box(page, '[data-node=three]')), middle(await box(page, '[data-slot=membership]'))), /fixed/)
                assert.deepEqual(await order(page), ['one', 'two', 'three'])
                await carry(page, middle(await box(page, '[data-node=three]')), [to.x + 60, to.y + 4], 'escape')
                assert.deepEqual(await order(page), ['one', 'two', 'three'])
            })
            await step('a widget is dragged in, and one is pressed in', async () => {
                await act(page, 'low widgets')
                await page.waitForTimeout(150)
                await page.getByLabel('Search widgets').fill('text')
                await settle(page)
                const card = page.locator('[data-key="w-core.text"]'), to = await box(page, '[data-node=one]')
                await carry(page, middle(await card.boundingBox()), [to.x + 60, to.y + 4])
                assert.equal(await page.evaluate(() => editor.ws.doc.pages.dashboard.regions.main[0].type), 'core.text')
                await card.click()
                assert.equal((await order(page)).length, 5)
                await act(page, 'undo')
                await act(page, 'undo')
                assert.equal((await order(page)).length, 3)
            })
            await step('what a service can do is tried in the preview only', async () => {
                assert.equal(await page.getByText('Try what a service can do').count(), 0)
                await page.evaluate(() => { editor.ws.ui.selected = null; editor.ws.doc.pages.dashboard.regions.main.push({ id: 'four', type: 'media.added', version: 1 }) })
                await act(page, 'view customer')
                await act(page, 'lens story')
                await act(page, 'ui answers away')
                await page.waitForFunction(() => window.answers === 'away')
                await act(page, 'ui answers ready')
                assert.ok(!JSON.stringify(await page.evaluate(() => editor.ws.doc)).includes('away'))
                await page.evaluate(() => { editor.ws.doc.pages.dashboard.regions.main.pop() })
            })
            await step('the keys choose, move, copy, hide and remove', async () => {
                await page.locator('#canvas').focus()
                await page.keyboard.press('Escape')
                await act(page, 'view edit')
                await settle(page)
                await page.locator('#canvas').focus()
                for (const key of ['ArrowDown', 'Alt+ArrowDown']) { await page.keyboard.press(key); await settle(page) }
                assert.deepEqual(await order(page), ['two', 'one', 'three'])
                await page.keyboard.press('Alt+ArrowUp')
                await page.keyboard.press('Control+d')
                assert.equal((await order(page)).length, 4)
                await page.keyboard.press('h')
                assert.ok(await page.evaluate(() => editor.ws.locate(editor.ws.ui.selected).node.hidden))
                await page.keyboard.press('Delete')
                await settle(page)
                assert.deepEqual(await order(page), ['one', 'two', 'three'])
                await page.locator('#canvas').focus()
                for (let i = 0; i < 5; i++) await page.keyboard.press('Control+z')
                assert.deepEqual(await order(page), ['one', 'two', 'three'])
            })
            await step('a fixed area explains itself', async () => {
                await page.locator('.crumb select').selectOption('checkout')
                await page.frameLocator('.sheet iframe').locator('[data-slot=totals]').waitFor()
                await page.mouse.click(...middle(await box(page, '[data-slot=totals]')))
                assert.match(await page.locator('#toast').innerText(), /stays here/)
            })
            await page.context().close()
        },
        async () => {
            const page = await open(1600, 1000)
            await step('panel widths by key and mouse are remembered', async () => {
                for (const [hold, key, sign] of [['tools', 'ArrowLeft', [-1, 0]], ['strip', 'ArrowUp', [0, -1]]]) {
                    const grip = page.locator(`[data-hold=${hold}]`), now = () => settle(page).then(() => grip.getAttribute('aria-valuenow')).then(Number), was = await now()
                    await grip.press(key)
                    assert.equal(await now(), was + 10)
                    const at = middle(await grip.boundingBox())
                    await page.mouse.move(...at)
                    await page.mouse.down()
                    await page.mouse.move(at[0] + sign[0] * 20, at[1] + sign[1] * 20, { steps: 3 })
                    await page.mouse.up()
                    assert.equal(await now(), was + 30)
                    assert.equal(await page.evaluate(key => localStorage.getItem('paywarr.studio.1.' + key), hold), String(was + 30))
                    await grip.dblclick()
                    assert.equal(await now(), was)
                }
            })
            await step('another base theme makes a copy and keeps every change', async () => {
                await act(page, 'lens design')
                await page.locator('#t-theme-radius').fill('14')
                await act(page, 'open themes')
                await act(page, 'parent paywarr-nova')
                assert.deepEqual(await page.evaluate(() => [editor.ws.doc.parent, editor.ws.doc.tokens.radius, editor.ws.doc.child.name, editor.ws.doc.pages.dashboard.regions.main.length]), ['paywarr-nova', 14, 'Nova copy', 3])
                await page.keyboard.press('Escape')
                await page.waitForFunction(() => writes.at(-1)?.document.child && location.search.includes('copy='))
                await act(page, 'undo')
                assert.deepEqual(await page.evaluate(() => [editor.ws.doc.parent, editor.ws.doc.child, editor.ws.doc.tokens.radius]), ['paywarr-default', undefined, 14])
                await act(page, 'undo')
            })
            await step('drawing over the squares is one step', async () => {
                await act(page, 'view customer')
                await page.locator('.spine [data-do="sel one"]').click()
                const cell = stage => page.locator(`[data-paint="one ${stage}"]`).boundingBox().then(middle)
                await page.mouse.move(...await cell('active'))
                await page.mouse.down()
                await page.mouse.move(...await cell('unpaid'), { steps: 8 })
                await page.mouse.up()
                assert.deepEqual(await page.evaluate(() => editor.ws.locate('one').node.when.stages), ['new', 'expired'])
                await act(page, 'undo')
                assert.equal(await page.evaluate(() => editor.ws.locate('one').node.when), undefined)
                await page.locator('[data-paint="one new"]').click()
                assert.equal((await page.evaluate(() => editor.ws.locate('one').node.when.stages)).includes('new'), false)
                await act(page, 'undo')
            })
            await step('the three views keep customer, page, part and screen; the wall draws one page at a time', async () => {
                await act(page, 'ui stage unpaid')
                await act(page, 'ui device tablet')
                const now = () => page.evaluate(() => [editor.ws.ui.stage, editor.ws.ui.page, editor.ws.ui.selected, editor.ws.ui.device]), before = await now()
                await act(page, 'view edit')
                assert.deepEqual(await now(), before)
                await act(page, 'view pages')
                await page.mouse.move(800, 3)
                await page.locator('[data-tile]').first().waitFor()
                assert.equal(await page.locator('[data-tile]').count(), 8)
                assert.equal(await page.locator('.wall iframe').count(), 0)
                for (const tile of ['shop', 'home']) {
                    await page.locator(`[data-tile=${tile}]`).hover()
                    await page.frameLocator('.wall iframe').locator('[data-region]').first().waitFor({ state: 'attached' })
                    assert.equal(await page.locator('.wall iframe').count(), 1)
                }
                const asked = await page.evaluate(() => window.asked)
                await page.evaluate(() => {
                    for (const tile of ['checkout', 'billing', 'watch']) {
                        document.querySelector(`[data-tile=${tile}]`).dispatchEvent(new PointerEvent('pointerover', { bubbles: true }))
                    }
                    document.querySelector('.top').dispatchEvent(new PointerEvent('pointerover', { bubbles: true }))
                })
                await page.waitForTimeout(350)
                assert.equal(await page.evaluate(() => window.asked), asked)
                await act(page, 'view edit')
                assert.deepEqual(await now(), before)
                await page.goBack()
                assert.equal(await page.evaluate(() => editor.ws.ui.view), 'pages')
                await page.locator('.track [data-do="enter dashboard new"]').click()
                assert.deepEqual((await now()).slice(0, 2), ['new', 'dashboard'])
            })
            await step('find runs what it finds, and gives the focus back', async () => {
                await page.keyboard.press('Control+k')
                await page.keyboard.type('billing')
                await settle(page)
                await page.keyboard.press('Enter')
                assert.equal(await page.evaluate(() => editor.ws.ui.page), 'billing')
                assert.equal(await page.locator('dialog[open]').count(), 0)
            })
            await step('no answer keeps the picture and says so', async () => {
                await page.frameLocator('.sheet iframe').locator('[data-region]').first().waitFor({ state: 'attached' })
                await page.evaluate(() => { window.broken = true })
                await page.locator('.crumb select').selectOption('subscriptions')
                await page.getByText('Preview not available').first().waitFor()
                assert.ok(await page.frameLocator('.sheet iframe').locator('[data-region]').count())
                await page.evaluate(() => { window.broken = false })
            })
            await page.context().close()
        },
        async () => {
            const page = await open(1600, 1000)
            await step('two people: what fits is put together, what collides is a choice', async () => {
                await page.evaluate(() => { const theirs = structuredClone(editor.ws.base); theirs.tokens = { space: 40 }; answer = { conflict: true, theirs }; editor.ws.setToken('theme', null, 'radius', 5) })
                await page.locator('.top').click({ position: { x: 5, y: 5 } })
                await page.keyboard.press('Control+s')
                await page.locator('#toast').getByText('Both are in your draft').waitFor()
                assert.deepEqual(await page.evaluate(() => editor.ws.doc.tokens), { radius: 5, space: 40 })
                await page.waitForFunction(() => writes.length > 1 && !editor.ws.dirty)
                await page.evaluate(() => { const theirs = structuredClone(editor.ws.base); theirs.tokens = { space: 40, radius: 20 }; answer = { conflict: true, theirs }; editor.ws.setToken('theme', null, 'radius', 9) })
                await page.keyboard.press('Control+s')
                await page.getByRole('heading', { name: 'Someone else changed this while you worked' }).waitFor()
                const count = await page.evaluate(() => writes.length)
                await page.keyboard.press('Escape')
                await settle(page)
                assert.ok(await page.locator('dialog[open]').count())
                assert.equal(await page.evaluate(() => writes.length), count)
                await page.getByLabel('Theirs').check()
                await act(page, 'merge')
                assert.deepEqual(await page.evaluate(() => editor.ws.doc.tokens), { radius: 20, space: 40 })
            })
            await step('a problem stands in the way of publishing and leads to its place', async () => {
                await page.evaluate(() => { window.problems = [{ kind: 'css', where: 'global', id: '', line: 2, text: 'This cannot be used' }] })
                await act(page, 'open publish')
                await page.locator('[data-do="problem 0"]').waitFor()
                assert.equal(await page.locator('dialog [data-do=publish]').count(), 0)
                await act(page, 'problem 0')
                await page.locator('#css').waitFor()
                assert.equal(await page.locator('.ln .bad').innerText(), '2')
                await page.evaluate(() => { window.problems = [] })
                await page.locator('#css').fill('.card {\n  padding: 4px;\n}')
                await page.getByText('Shown in the preview').waitFor()
            })
            await step('publishing says what changes and becomes what is live', async () => {
                await act(page, 'open publish')
                await page.locator('.diff li').first().waitFor()
                await page.getByLabel('Note for the history').fill('Rounder')
                await page.locator('dialog [data-do=publish]').click()
                await page.locator('#toast').getByText('This is what customers see now').waitFor()
                assert.deepEqual(await page.evaluate(() => [writes.at(-1).publish, writes.at(-1).note, editor.changes().length]), [true, 'Rounder', 0])
            })
            await step('an old version comes back to the draft only', async () => {
                await act(page, 'open history')
                await page.locator('dialog [data-do^=restore]').click()
                await page.locator('#toast').getByText('Customers do not see it yet').waitFor()
                assert.equal(await page.evaluate(() => editor.ws.doc.tokens), undefined)
            })
            await step('a file that is no theme is refused, a good one becomes a copy', async () => {
                await act(page, 'open themes')
                await act(page, 'open import')
                const give = body => page.locator('input[type=file]').setInputFiles({ name: 'theme.json', mimeType: 'application/json', buffer: Buffer.from(body) })
                await give('bad')
                await page.getByText('This file is not a Paywarr theme').waitFor()
                await give('{}')
                await page.waitForFunction(() => editor.ws.doc.child?.name === 'Imported')
            })
            await step('a customer detail lands where the caret was', async () => {
                await page.locator('.spine [data-do="sel one"]').click()
                await page.evaluate(() => editor.ws.ui.view)
                await act(page, 'group content')
                const field = page.locator('#p-text')
                await field.fill('Hi , welcome')
                await field.evaluate(one => one.setSelectionRange(3, 3))
                await page.locator('.lens .var').click()
                await page.locator('.vars form').first().getByRole('button', { name: 'Insert' }).click()
                assert.match(await page.evaluate(() => editor.ws.locate('one').node.props.text), /^Hi \{\{[a-z_.]+\|[a-z_]*\|[^}]*\}\}, welcome$/)
            })
            await step('every button and field has a name, and text has contrast', async () => {
                for (const look of [0, 1]) {
                    if (look) await act(page, 'appearance')
                    for (const line of ['view customer', 'low widgets', 'view edit', 'view pages', 'lens nav', 'lens motion', 'lens design', 'open guide']) {
                        if (line === 'open guide') await act(page, 'lens story').then(() => act(page, 'guide')); else await act(page, line)
                        await page.waitForTimeout(260)
                        assert.deepEqual(await page.evaluate(audit), [], `${look ? 'light' : 'dark'} ${line}`)
                    }
                    await page.keyboard.press('Escape')
                }
            })
            await page.context().close()
        },
        async () => {
            await step('the first visit offers a guide, and it can be left', async () => {
                const page = await open(1280, 800, { guide: true })
                await page.getByRole('heading', { name: 'What would you like to do?' }).waitFor()
                await page.keyboard.press('Escape')
                assert.equal(await page.locator('dialog[open]').count(), 0)
                await page.context().close()
            })
            await step('a draft that cannot be read is never saved over by itself', async () => {
                const page = await open(1280, 800, { broken: true })
                await page.getByRole('heading', { name: 'This draft cannot be opened' }).waitFor()
                await page.keyboard.press('Escape')
                await page.waitForTimeout(150)
                await page.getByRole('heading', { name: 'This draft cannot be opened' }).waitFor()
                assert.equal(await page.evaluate(() => writes.length), 0)
                await act(page, 'fresh')
                await page.waitForFunction(() => writes.length === 1)
                await page.context().close()
            })
            await step('without the right to publish it says so', async () => {
                const page = await open(1280, 800, { may: { publish: false, restore: false, import: false } })
                await act(page, 'open publish')
                await page.getByText('Ask an owner to publish').waitFor()
                assert.equal(await page.locator('dialog [data-do=publish]').count(), 0)
                await page.context().close()
            })
            await step('leaving takes everything along', async () => {
                const page = await open(1280, 800)
                await page.evaluate(() => { document.querySelector('#studio-root').remove() })
                await page.mouse.move(300, 300)
                await page.setViewportSize({ width: 1000, height: 700 })
                await page.waitForTimeout(100)
                await page.context().close()
            })
        },
        async () => {
            await step('live data stays outside drafts and Exit Editor keeps the last saved draft', async () => {
                for (const choice of ['save', 'discard']) {
                    const page = await open(1280, 800, { leave: 'https://studio.test/eclipse' })
                    await page.route('https://studio.test/eclipse', route => route.fulfill({ contentType: 'text/html', body: 'Eclipse' }))
                    await act(page, 'previewData live')
                    await page.waitForFunction(() => window.previewData === 'live')
                    assert.deepEqual(await page.evaluate(() => [editor.ws.dirty, writes.length]), [false, 0])
                    await act(page, 'open exit')
                    await page.getByRole('button', { name: 'Continue editing' }).click()
                    await page.evaluate(() => {
                        editor.ws.add('core.text', 'main')
                        addEventListener('pagehide', () => sessionStorage.setItem('test-writes', JSON.stringify(writes.map(row => row.publish))))
                    })
                    await act(page, 'open exit')
                    await act(page, 'exit ' + choice)
                    await page.waitForURL('**/eclipse')
                    assert.deepEqual(await page.evaluate(() => JSON.parse(sessionStorage.getItem('test-writes'))), choice === 'save' ? [false] : [])
                    await page.context().close()
                }
            })
        },
        ...[[1280, 800], [1024, 768], [768, 1024], [390, 844], [320, 640]].map(([width, height]) => () => step(`everything fits at ${width} px`, async () => {
            const page = await open(width, height, {}, { hasTouch: width < 800 && name !== 'firefox' })
            const fits = async where => assert.deepEqual(await page.evaluate(() => [document.documentElement.scrollWidth - innerWidth, ...[...document.querySelectorAll('.story button,.story select,.story input')].filter(one => one.checkVisibility() && !one.closest('.tabs,.shelfrow,.menu,.tablebox')).filter(one => { const r = one.getBoundingClientRect(); return r.width > 1 && (r.right > innerWidth + 1 || r.left < -1) }).map(one => one.outerHTML.slice(0, 90))]), [0], where)
            await fits('customer')
            await page.mouse.click(...middle(await box(page, '[data-node=one]')))
            assert.equal(await page.evaluate(() => editor.ws.ui.selected), 'one')
            await settle(page)
            await fits('chosen')
            for (const line of ['view pages', 'view edit', 'low widgets', 'open publish']) { await act(page, line); await page.waitForTimeout(80); await fits(line) }
            await page.keyboard.press('Escape')
            if (width <= 900) {
                await act(page, 'set sheet true')
                assert.ok(await page.locator('.lens').evaluate(one => one.offsetHeight <= innerHeight * .75 && one.scrollWidth <= one.clientWidth + 1))
                await act(page, 'set sheet false')
                await settle(page)
                assert.equal(await page.locator('.lens').isVisible(), false)
            }
            if (width === 390 && name === 'chromium') {
                // Close the widget shelf so both the handle and the drop target fit on the phone.
                if (await page.evaluate(() => editor.low() === 'widgets')) await act(page, 'low widgets')
                await settle(page)
                await page.evaluate(() => { document.querySelector('#canvas').scrollTo(0, 0) })
                await page.mouse.click(...middle(await box(page, '[data-node=three]')))
                await settle(page)
                const touch = await page.context().newCDPSession(page), from = middle(await page.locator('.caps .grip').boundingBox()), one = await box(page, '[data-node=one]')
                for (const [type, at] of [['touchStart', from], ['touchMove', [from[0] + 9, from[1] + 9]], ['touchMove', [one.x + 40, one.y + 3]], ['touchEnd', null]]) await touch.send('Input.dispatchTouchEvent', { type, touchPoints: at ? [{ x: at[0], y: at[1] }] : [] })
                assert.deepEqual(await order(page), ['three', 'one', 'two'])
            }
            await page.context().close()
        })),
    ]
    if (process.argv[3]) parts.splice(0, parts.length, parts[process.argv[3]])
    try {
        // Three at a time, but not in Firefox: its pages share one pointer, so a press in one can hang or land in another.
        const line = async () => { for (let next; (next = parts.shift());) await next() }
        await Promise.all(name === 'firefox' ? [line()] : [line(), line(), line()])
        await step('no errors on any page', async () => assert.deepEqual([...new Set(errors)], []))
    } finally { await browser.close() }
    console.log(name, failed ? `${failed} failed` : 'passed')
    if (failed) process.exitCode = 1
}

/** Runs in the page: what has no name, and what is hard to read. */
function audit() {
    const seen = one => one.checkVisibility(), found = []
    for (const one of document.querySelectorAll('.story button,.story a,.story summary')) if (seen(one) && !(one.innerText.trim() || one.getAttribute('aria-label'))) found.push('no name: ' + one.outerHTML.slice(0, 90))
    for (const one of document.querySelectorAll('.story :is(input,select,textarea)')) if (seen(one) && !one.labels?.length && !one.getAttribute('aria-label')) found.push('no label: ' + one.outerHTML.slice(0, 90))
    const pen = document.createElement('canvas').getContext('2d', { willReadFrequently: true })
    const rgb = color => { pen.clearRect(0, 0, 1, 1); pen.fillStyle = color; pen.fillRect(0, 0, 1, 1); return [...pen.getImageData(0, 0, 1, 1).data] }
    const light = color => { const [r, g, b] = color.map(v => (v /= 255) <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b }
    for (const one of document.querySelectorAll('.story *')) {
        if (!seen(one) || ![...one.childNodes].some(node => node.nodeType === 3 && node.data.trim()) || one.closest('[aria-disabled=true],.dim,.far,.sr,.sketch,.edit,#sel,option')) continue
        let under = one, back
        while (under && (back = rgb(getComputedStyle(under).backgroundColor))[3] < 250) under = under.parentElement
        if (!under) continue
        const a = light(rgb(getComputedStyle(one).color)), b = light(back), ratio = (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
        if (ratio < 4.5) found.push(`${ratio.toFixed(2)} ${one.className || one.nodeName}: ${one.textContent.trim().slice(0, 30)}`)
    }
    return [...new Set(found)].slice(0, 8)
}

run(process.argv[2] || 'chromium').catch(error => { console.error(error); process.exitCode = 1 })
