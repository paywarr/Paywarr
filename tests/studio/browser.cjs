const { chromium, firefox, webkit } = require('playwright')
const assert = require('node:assert/strict')
const { execFileSync } = require('node:child_process')
const path = require('node:path')

const root = path.resolve(__dirname, '../..')
const setup = JSON.parse(execFileSync('php', ['-r', String.raw`
require 'themes/paywarr/data/studio/Layout.php';
use Paywarr\Studio\Layout;
echo json_encode(['pages'=>Layout::pages(),'document'=>Layout::blank('paywarr-default'),'widgets'=>Layout::widgets()]);
`], { cwd: root }))
async function run(name) {
    const browser = await ({ chromium, firefox, webkit })[name].launch({ executablePath: process.env.CHROME || undefined })
    try {
        const page = await browser.newPage({ hasTouch:name==='chromium', viewport: { width: 1440, height: 900 } })
        page.setDefaultTimeout(4000)
        const errors = []
        page.on('pageerror', e => errors.push(e.message))
        await page.route('https://studio.test/**', route => {
            const file = new URL(route.request().url()).pathname.slice(1)
            if (file==='forbidden') errors.push('Preview initiated a resource request')
            if (file.includes("woff2")) return route.abort()
            if (!file) return route.fulfill({ contentType: 'text/html', body: '<link rel="stylesheet" href="/editor.css"><div id="studio"></div>' })
            if (!/^[a-z]+\.(m?js|css)$/.test(file)) return route.abort()
            return route.fulfill({ path: path.join(root,'public/paywarr/studio',file), contentType: file.endsWith('css') ? 'text/css' : 'text/javascript' })
        })
        await page.goto('https://studio.test/')
        await page.evaluate(async setup => {
            const { mount } = await import('/editor.mjs')
            window.writes = []
            window.previews = 0
            window.aborts = 0
            window.editor = mount(document.querySelector('#studio'), {
                ...setup, design:'paywarr-default', user:1, canPublish:true,
                designs:{'paywarr-default':'Paywarr Default'},
                write: async d => { writes.push(d); return {saved:true} },
                preview: async (doc,page,stage,signal) => {
                    if (++previews===1) await new Promise(resolve=>signal?.addEventListener('abort',()=>{aborts++;resolve()}))
                    const parts=doc.pages[page]?.regions?.main || []
                    return '<div data-region="main">'+parts.map(n=>'<p data-node="'+n.id+'">'+n.type+' '+(n.props?.text || '')+'</p>').join('')+
                        '<img src="/forbidden"><script>parent.executed=true</script></div>'
                },
            })
        }, setup)
        const press = name => page.getByRole('button',{name,exact:true}).first().click()
        for (const [label,key,expected] of [['spine','ArrowRight',242],['tools','ArrowLeft',314],['strip','ArrowUp',150]]) {
            const grip = page.getByRole('separator',{name:'Resize '+label})
            await grip.press(key)
            assert.equal(await grip.getAttribute('aria-valuenow'),String(expected))
            const box = await grip.boundingBox()
            const x = box.x + box.width/2 - 4, y = box.y + box.height/2 - 4
            await page.mouse.move(x+4,y+4)
            await page.mouse.down()
            const dx = label==='spine' ? 20 : label==='tools' ? -20 : 0
            await page.mouse.move(x+4+dx,y+4+(label==='strip' ? -20 : 0),{steps:4})
            await page.mouse.up()
            assert.equal(await grip.getAttribute('aria-valuenow'),String(expected+20))
            assert.equal(await page.evaluate(k=>localStorage.getItem('paywarr.studio.1.'+k),label),String(expected+20))
            await grip.press('End')
            assert.equal(await grip.getAttribute('aria-valuenow'),await grip.getAttribute('aria-valuemax'))
            await grip.press('Home')
            assert.equal(await grip.getAttribute('aria-valuenow'),await grip.getAttribute('aria-valuemin'))
            await grip.dblclick()
        }
        await page.getByLabel('Find a widget').fill('Commerce')
        assert.equal(await page.locator('.widget:visible .miniature').count(),5)
        assert.equal(await page.locator('.widget:visible:disabled').count(),1)
        await page.getByLabel('Find a widget').fill('')
        await press('Add Text')
        await page.getByLabel('Text',{exact:true}).fill('Heading')
        await press('Unpaid')
        await press('Phone')
        await press('Pages')
        assert.equal(await page.locator('iframe').count(),0)
        assert.equal(await page.getByRole('button',{name:'Dashboard for Unpaid'}).innerText(),'1')
        assert(await page.getByRole('button',{name:'Dashboard for Guest'}).isDisabled())
        await page.locator('.tile').first().focus()
        await page.waitForFunction(()=>window.previews===1)
        await page.locator('.tile').last().focus()
        assert.equal(await page.evaluate(()=>window.aborts),1)
        await page.locator('iframe').waitFor()
        await page.waitForTimeout(320)
        assert.equal(await page.locator('iframe').count(),1)
        await press('Edit')
        assert.equal(await page.getByLabel('Text',{exact:true}).inputValue(),'Heading')
        await press('Undo')
        assert.equal(await page.getByLabel('Text',{exact:true}).inputValue(),'')
        await press('Redo')
        await press('Save draft')
        await page.waitForFunction(()=>window.writes.length>0)
        assert.equal(await page.evaluate(()=>editor.ui.stage),'unpaid')
        assert.equal(await page.evaluate(()=>editor.ui.device),'mobile')
        await press('Add Banner')
        await page.getByLabel('Text',{exact:true}).fill('Second')
        await page.locator('.sheet button').last().dragTo(page.locator('.sheet button').first())
        const order = () => page.evaluate(()=>editor.entries().map(row=>row.node.type))
        assert.deepEqual(await order(),['core.banner','core.text'])
        await press('Undo')
        await page.locator('.sheet button').last().focus()
        await page.keyboard.press('Alt+ArrowUp')
        assert.deepEqual(await order(),['core.banner','core.text'])
        await page.locator('.sheet button').first().focus()
        await page.keyboard.press('ArrowDown')
        assert.equal(await page.evaluate(()=>editor.locate(editor.ui.selected).node.type),'core.text')
        await press('Preview')
        await page.locator('iframe').waitFor()
        const frame = page.locator('iframe')
        assert.equal(await frame.count(),1)
        assert.equal(await frame.getAttribute('sandbox'),'allow-same-origin')
        const child=page.frameLocator('.story iframe')
        const banner=child.getByText('core.banner')
        await banner.waitFor()
        assert.equal(await child.locator('img,script').count(),0)
        const box=await banner.boundingBox()
        await page.mouse.click(box.x+8,box.y+6)
        await page.waitForFunction(()=>editor.locate(editor.ui.selected).node.type==='core.banner')
        await page.evaluate(()=>window.initialFrame=document.querySelector('.story iframe'))
        await page.getByLabel('Text',{exact:true}).fill('Updated')
        await child.getByText('core.banner Updated').waitFor()
        assert(await page.evaluate(()=>initialFrame===document.querySelector('.story iframe') && !window.executed))
        await press('Back to editing')
        assert.equal(await frame.count(),0)
        await press('Customer')
        await page.locator('.sheet [data-id]').last().click()
        await page.locator('.sheet [data-id]').last().focus()
        await page.keyboard.press('Control+k')
        assert(await page.getByLabel('Find a widget').evaluate(el=>el===document.activeElement))
        const square = page.getByRole('button',{name:'Text visibility for Unpaid'})
        await square.click()
        assert.equal(await page.locator('.sheet [data-id]').count(),1)
        await press('Undo')
        assert.equal(await page.locator('.sheet [data-id]').count(),2)
        for (const width of [1440,1024,768,390,320]) {
            await page.setViewportSize({width,height:800})
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
        }
        if (name==='chromium') {
            assert.deepEqual(await order(),['core.banner','core.text'])
            const touch = await page.context().newCDPSession(page)
            const handles = page.locator('.sheet .touch-grip')
            assert.equal(await handles.count(),2)
            await handles.last().scrollIntoViewIfNeeded()
            const from = await handles.last().boundingBox(), to = await handles.first().boundingBox()
            const point = b=>({x:b.x+20,y:b.y+20})
            for(const [type,touchPoints] of [['touchStart',[point(from)]],['touchMove',[point(to)]],['touchEnd',[]]]) {
                await touch.send('Input.dispatchTouchEvent',{type,touchPoints})
            }
            await page.waitForFunction(()=>editor.entries()[0].node.type==='core.text')
            assert.deepEqual(await order(),['core.text','core.banner'])
        }
        for (const label of ['Widgets','Tools','Audience','Menu']) {
            await press(label)
            const panel = page.getByRole('dialog',{name:label})
            await panel.waitFor()
            assert(await panel.evaluate(el=>el.offsetHeight<=innerHeight*.72+1 && el.scrollWidth<=el.clientWidth))
            await press('Done')
            assert.equal(await panel.count(),0)
        }
        await press('Widgets')
        await page.getByLabel('Find a widget').fill('Commerce')
        assert.equal(await page.locator('.widget:visible .miniature').count(),5)
        assert.equal(await page.locator('.widget:visible:disabled').count(),1)
        await page.getByLabel('Find a widget').fill('')
        await press('Add Text')
        await page.getByRole('dialog',{name:'Tools'}).waitFor()
        await page.keyboard.press('Escape')
        await page.setViewportSize({width:1440,height:900})
        await page.getByRole('button',{name:'Save draft'}).waitFor()
        await page.setViewportSize({width:320,height:700})
        await page.evaluate(async setup=>{
            const {mount}=await import('/editor.mjs')
            const root=document.createElement('div')
            document.getElementById('studio').replaceWith(root)
            window.editor=mount(root,{...setup,user:2,design:'paywarr-default',designs:{'paywarr-default':'Paywarr Default'}})
        },setup)
        assert.equal(await page.evaluate(()=>editor.ui.device),'mobile')
        assert.equal(await page.locator('.story footer').isVisible(),false)
        await press('Edit')
        await press('Customer')
        assert.equal(await page.evaluate(()=>editor.ui.view),'customer')
        assert.deepEqual(errors,[])
        console.log(name, 'workspace passed')
    } finally { await browser.close() }
}
run(process.argv[2] || 'chromium').catch(error=>{console.error(error);process.exitCode=1})
