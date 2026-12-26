import test from 'node:test'
import assert from 'node:assert/strict'
import { Workspace } from '../../public/paywarr/studio/workspace.mjs'

const pages = { home: {layout: [{slot:'access'}, ...['main','end'].map(region=>({region,limit:12,only:['text','grid']}))]} }
const widgets = {text:{version:1,children:0},grid:{version:1,children:12}}
const open = () => new Workspace({pages,widgets,document:{pages:[]}})

test('view, device and experience switches never fork the draft or its undo stack', () => {
    const w=open()
    w.ui.device='mobile'
    w.ui.stage='unpaid'
    w.add('text','main')
    const id=w.ui.selected
    for (const view of ['customer','pages','edit','pages','customer']) {
        w.switchView(view)
        assert.deepEqual([w.ui.stage,w.ui.device,w.ui.page,w.ui.selected],['unpaid','mobile','home',id])
    }
    w.undo()
    assert.equal(w.locate(id),null)
    w.undo(1)
    assert.equal(w.locate(id).node.type,'text')
})

test('moving, duplicating and locking never damage a subtree', () => {
    const w=open()
    assert.throws(()=>w.add('text','access'))
    w.add('grid','main')
    const box=w.ui.selected
    w.add('text',box)
    const child=w.ui.selected
    assert.throws(()=>w.move(box,child))
    w.duplicate(box)
    const copy=w.locate(w.ui.selected).node
    assert.notEqual(copy.children[0].id,child)
    w.change(box,{locked:true})
    assert.throws(()=>w.move(child,'end'))
    assert.throws(()=>w.remove(child))
    w.change(box,{locked:false})
    w.move(child,'end')
    assert.equal(w.locate(child).parent,'end')
    w.undo()
    assert.equal(w.locate(child).parent,box)
})

test('wrong places never enter history and typing coalesces', () => {
    const w=open()
    w.add('text','end')
    const id=w.ui.selected
    for(const text of ['a','ab','abc']) w.change(id,{props:{text}},'text')
    assert.throws(()=>w.add('text',id))
    w.undo()
    assert.equal(w.locate(id).node.props.text,undefined)
    w.undo(1)
    assert.equal(w.locate(id).node.props.text,'abc')
})

test('oversized trees and locked descendants fail atomically', () => {
    const w=open()
    let parent='main'
    for (let i=0;i<4;i++) {
        w.add('grid',parent)
        parent=w.ui.selected
    }
    const last=w.doc
    assert.throws(()=>w.add('text',parent))
    assert.equal(w.doc,last)
    w.change(parent,{locked:true})
    assert.throws(()=>w.remove(w.entries()[0].node.id))
})

test('one stroke across customer stages is one reversible operation', () => {
    const w=open()
    w.add('text','main')
    const id=w.ui.selected
    w.paint([{id,stage:'active',visible:false},{id,stage:'expired',visible:false}])
    assert.deepEqual(w.locate(id).node.when.stages,['guest','new','many','unpaid'])
    w.undo()
    assert.equal(w.locate(id).node.when,undefined)
    w.undo(1)
    w.paint([{id,stage:'active',visible:true},{id,stage:'expired',visible:true}])
    assert.equal(w.locate(id).node.when,undefined)
})

test('drop feedback checks every descendant and leaves history and selection intact',()=>{
    const restricted=structuredClone(pages)
    restricted.home.layout[2].only=['grid']
    const w=new Workspace({pages:restricted,widgets,document:{pages:[]}})
    w.add('grid','main')
    const box=w.ui.selected
    w.add('text',box)
    const snapshot=JSON.stringify(w)
    const message='This part is unavailable here'
    assert.equal(w.refusal({id:box},'end'),message)
    assert.throws(()=>w.move(box,'end'),{message})
    assert.equal(w.refusal({type:'text'},'main'),null)
    assert.equal(JSON.stringify(w),snapshot)
})

test('preview sends one page, then only changed regions and clears deleted regions',async()=>{
    const { previewTransport }=await import('../../public/paywarr/studio/editor.mjs')
    const sent=[]
    const wire={
        $interceptAction:()=>()=>{},
        studioPreview:async(doc,page)=>{
            assert.deepEqual(Object.keys(doc.pages),['home'])
            const regions=Object.keys(doc.pages[page].regions)
            sent.push(regions)
            return {access:'locked',...Object.fromEntries(regions.map(id=>[id,doc.pages.home.regions[id].length?'part':'empty']))}
        }
    }
    const preview=previewTransport(wire,pages)
    const w=open()
    const draw=(stage='active')=>preview(w.doc,'home',stage,new AbortController().signal)
    assert.equal(await draw(),'lockedemptyempty')
    w.add('text','main')
    assert.equal(await draw(),'lockedpartempty')
    await draw()
    w.undo()
    assert.equal(await draw(),'lockedemptyempty')
    await draw('guest')
    assert.deepEqual(sent,[['main','end'],['main'],['main'],['main','end']])
})

test('wall counts follow ancestor and owner visibility without touching selection',()=>{
    const w=open()
    w.widgets={...w.widgets,text:{...widgets.text,policy:'owner'}}
    w.add('grid','main')
    const box=w.ui.selected
    w.add('text',box)
    w.paint([{id:box,stage:'expired',visible:false}])
    const snapshot=JSON.stringify(w)
    assert.equal(w.count('home','guest'),1)
    assert.equal(w.count('home','active'),2)
    assert.equal(w.count('home','expired'),0)
    assert.equal(JSON.stringify(w),snapshot)
})

test('copy and reparent keep the source, explicit tokens and undo independent',()=>{
    const definition={...widgets,text:{...widgets.text,variants:['list','rings'],designs:{rings:['a']}}}
    const source={parent:'a',tokens:{radius:14},pages:{home:{regions:{main:[{id:'one',type:'text',variant:'rings'}]}}}}
    const w=new Workspace({pages,widgets:definition,document:source})
    w.copyTheme('Harbor winter')
    const key=w.doc.child.id
    assert.match(key,/^[a-f0-9]{32}$/)
    w.parentTheme('b','B')
    assert.equal(w.doc.parent,'b')
    assert.equal(w.doc.tokens.radius,14)
    assert.equal(w.locate('one').node.variant,'list')
    assert.equal(w.doc.child.id,key)
    w.undo()
    assert.equal(w.locate('one').node.variant,'rings')
    w.copyTheme('Harbor winter copy')
    assert.notEqual(w.doc.child.id,key)
    w.undo()
    assert.equal(w.doc.child.name,'Harbor winter')
    w.undo()
    assert.deepEqual(w.doc,source)
})

test('token overrides are reversible, omitted after reset and respect locks',()=>{
    const w=open()
    w.add('text','main')
    const id=w.ui.selected
    w.token('radius',14)
    w.token('weight',700,id)
    w.copyTheme('Winter')
    w.parentTheme('b','B')
    assert.equal(w.doc.tokens.radius,14)
    assert.equal(w.locate(id).node.style.weight,700)
    w.token('radius',null)
    assert.equal(w.doc.tokens,undefined)
    w.change(id,{locked:true})
    assert.throws(()=>w.token('weight',null,id))
})
