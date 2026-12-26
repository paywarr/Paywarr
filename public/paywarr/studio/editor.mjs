import { Workspace, stages } from './workspace.mjs'

const devices = { desktop:'Desktop', tablet:'Tablet', mobile:'Phone', small:'320 px' }
const node = (tag, text, cls) => {
    const element = document.createElement(tag)
    if (text !== undefined) element.textContent = text
    if (cls) element.className = cls
    return element
}
function button(label, click, active) {
    const b = node('button', label)
    b.type = 'button'
    if (active !== undefined) b.setAttribute('aria-pressed',String(active))
    b.onclick = click
    return b
}
function select(label, options, value, change) {
    const s = node('select')
    s.setAttribute('aria-label',label)
    for (const [k,v] of Object.entries(options)) s.add(new Option(v,k))
    s.value = value
    s.onchange = () => change(s.value)
    return s
}

// Livewire may batch a preview with a save. Only cancel our preview action.
export function previewTransport(wire,pages) {
    // One synthetic page per mounted workspace. Never share results across accounts or themes.
    let cache
    return async (document,page,stage,signal)=>{
        signal.throwIfAborted()
        const {pages:contents,child,...contract}=document
        const key=JSON.stringify([contract,page,stage])
        const prior=cache?.key===key ? cache : null
        const layout=pages[page].layout
        const regions={}, signatures={}
        for (const {region} of layout) {
            if (!region) continue
            const nodes=contents[page]?.regions?.[region] || []
            signatures[region]=JSON.stringify(nodes)
            if (prior?.signatures[region]!==signatures[region]) regions[region]=nodes
        }
        const fragments={...prior?.fragments}
        if (Object.keys(regions).length) {
            const stop=wire.$interceptAction('studioPreview',({action,onFinish})=>{
                const abort=()=>action.cancel()
                signal.addEventListener('abort',abort,{once:true})
                onFinish(()=>signal.removeEventListener('abort',abort))
            })
            let response
            try { response=wire.studioPreview({...contract,pages:{[page]:{regions}}},page,stage) }
            finally { stop() }
            const result=await response
            signal.throwIfAborted()
            for (const {region,slot} of layout) {
                if (region && !(region in regions)) continue
                const id=region || slot
                if (typeof result?.[id]!=='string') throw Error('Incomplete preview')
                fragments[id]=result[id]
            }
        }
        cache={key,signatures,fragments}
        return layout.map(({region,slot})=>fragments[region || slot]).join('')
    }
}

export function mount(root, setup) {
    const w = new Workspace(setup), u = w.ui
    const pref = 'paywarr.studio.' + setup.user
    let busy = false, conflict = false, autosave, hover, ticket = 0, drag, fullscreen = false, inspecting = false
    const main = node('main',undefined,'story')
    const copies={...setup.copies}
    const palette=()=>w.doc.child ? setup.palettes?.[w.doc.parent] || {} : setup.colors || {}
    function themeAddress() {
        const next=new URL(location.href)
        const id=w.doc.child?.id
        if (id && !copies[id]) return
        if (id) next.searchParams.set('copy',id)
        else next.searchParams.delete('copy')
        if (location.href!==next.href) history.replaceState(history.state,'',next)
    }
    function themeOptions() {
        const dialog=node('dialog'), name=node('input')
        const child=w.doc.child
        name.maxLength=80
        name.required=true
        name.setAttribute('aria-label','Theme name')
        name.value=child?.name || setup.designs[w.doc.parent]+' copy'
        const parent=select('Base theme',setup.parents||setup.designs,w.doc.parent,()=>{})
        const title=node('label','Theme name'), base=node('label','Base theme')
        title.append(name)
        base.append(parent)
        const apply=duplicate=>{
            const value=name.value.trim()
            if (!value) return name.focus()
            dialog.close()
            dismiss()
            edit(()=>w.theme(value,parent.value,duplicate))
        }
        dialog.append(node('h2','Theme options'),title,base,node('p','Copies keep their own draft. Changing the base keeps your overrides.'),
            button('Cancel',()=>dialog.close()))
        if (child) dialog.append(button('Apply theme',()=>apply(false)))
        dialog.append(button('Create copy',()=>apply(true)))
        dialog.onclose=()=>dialog.remove()
        main.append(dialog)
        dialog.showModal()
    }
    const bar = node('header'), body = node('div',undefined,'desk')
    const left = node('aside'), right = node('aside'), canvas = node('section'), strip = node('footer')
    const status = node('output','Draft opened')
    status.setAttribute('role','status')
    left.setAttribute('aria-label','Structure')
    right.setAttribute('aria-label','Tools')
    canvas.setAttribute('aria-label','Canvas')
    canvas.tabIndex = 0
    const url = new URL(location.href)
    const close = node('a','Theme Studio')
    url.searchParams.delete('studio')
    close.href = url.href
    main.dataset.theme = localStorage.getItem(pref+'.theme') || 'dark'
    const mobile = matchMedia('(max-width:900px)')
    if (mobile.matches) u.device='mobile'
    const quick=node('nav',undefined,'quick'), drawer=node('dialog',undefined,'drawer')
    const panels={Widgets:left,Tools:right,Audience:strip,Menu:bar}
    let activePanel
    function dismiss() {
        if (!activePanel) return
        const {panel,marker}=activePanel
        activePanel=null
        marker.replaceWith(panel)
        quick.after(notice)
        drawer.close()
        drawer.replaceChildren()
    }
    function openPanel(name) {
        if (!mobile.matches) return
        dismiss()
        const panel=panels[name], marker=document.createComment(name)
        activePanel={panel,marker}
        panel.replaceWith(marker)
        drawer.setAttribute('aria-label',name)
        drawer.append(button('Done',dismiss),notice,panel)
        drawer.showModal()
    }
    drawer.oncancel=e=>{e.preventDefault();dismiss()}
    mobile.addEventListener('change',dismiss)
    main.append(quick,bar,body,strip,drawer)
    root.querySelector('[role=status]')?.remove()
    root.append(main)
    const notice=node('output',undefined,'compact-notice')
    notice.setAttribute('role','status')
    quick.after(notice)
    function say(text) {
        status.textContent = text
        notice.textContent = text
    }
    function guard(fn) {
        try { fn() } catch (error) { say(error.message) }
    }
    function edit(fn, typing = false) {
        guard(() => {
            fn()
            if (typing) paint()
            else render()
            clearTimeout(autosave)
            if (conflict) return say('Another editor saved changes. Your work is still here.')
            say(w.dirty ? 'Not saved yet' : 'Saved')
            if (w.dirty) autosave = setTimeout(()=>save(),1100)
        })
    }
    async function save(publish = false, note = '') {
        if (busy || conflict || !root.isConnected) return
        clearTimeout(autosave)
        const copy = structuredClone(w.doc)
        busy = true
        say(publish ? 'Publishing…' : 'Saving…')
        try {
            const answer = await setup.write(copy,publish,note)
            if (answer.conflict) {
                conflict = true
                return say('Another editor saved changes. Your work is still here.')
            }
            if (!answer.saved) return say(answer.error || 'Could not save. Try again.')
            w.markSaved(copy)
            if (copy.child) copies[copy.child.id]=copy.child.name
            themeAddress()
            if (publish) setup.live = copy
            say(publish ? 'Published' : 'Draft saved ' + new Date().toLocaleTimeString())
            if (w.dirty) autosave = setTimeout(()=>save(),1100)
        } catch { say('Could not save. Try again.') }
        finally { busy = false }
    }
    function review() {
        const dialog = node('dialog'), note = node('input')
        note.placeholder = 'Version note'
        note.setAttribute('aria-label',note.placeholder)
        note.maxLength = 120
        dialog.append(node('h2','Review publication'))
        for (const [id,page] of Object.entries(w.pages)) {
            if (JSON.stringify(setup.live?.pages[id]) !== JSON.stringify(w.doc.pages[id])) dialog.append(node('p',page.name+' layout changed'))
        }
        dialog.append(node('p','Includes saved theme field changes for this design.'),note,button('Cancel',()=>dialog.close()))
        if (setup.canPublish) dialog.append(button('Publish changes',()=>{ dialog.close(); save(true,note.value) }))
        else dialog.append(node('p','Your role can edit and save. Ask an owner to publish.'))
        dialog.onclose = () => dialog.remove()
        main.append(dialog)
        dialog.showModal()
    }
    function changeView(view, push = true) {
        inspecting=false
        w.switchView(view)
        if (push) {
            const to = new URL(location.href)
            to.searchParams.set('view',view)
            history.pushState(null,'',to)
        }
        render()
    }
    function readView() {
        const view = new URL(location.href).searchParams.get('view')
        changeView(['customer','pages','edit'].includes(view) ? view : 'customer',false)
    }
    function choose(page, view = u.view) {
        if (u.page !== page) u.selected = null
        u.page = page
        changeView(view)
    }
    function pick(id) {
        inspecting=false
        u.selected = id
        render()
        openPanel('Tools')
        right.querySelector('textarea,input,select')?.focus()
    }
    function handle(name, initial, min, max, sign) {
        const splitter = node('div',undefined,'grip')
        const horizontal = name !== 'strip'
        const key = pref+'.'+name
        splitter.tabIndex = 0
        splitter.setAttribute('role','separator')
        splitter.setAttribute('aria-label','Resize '+name)
        splitter.setAttribute('aria-orientation',horizontal?'vertical':'horizontal')
        splitter.setAttribute('aria-valuemin',min)
        splitter.setAttribute('aria-valuemax',max)
        let size
        function apply(n) {
            size = Math.min(max,Math.max(min,n))
            main.style.setProperty('--'+name,size+'px')
            splitter.setAttribute('aria-valuenow',size)
            localStorage.setItem(key,size)
        }
        apply(Number(localStorage.getItem(key)) || initial)
        splitter.ondblclick = () => apply(initial)
        splitter.onkeydown = e => {
            if (e.key==='Home' || e.key==='End') {
                e.preventDefault()
                apply(e.key==='Home' ? min : max)
                return
            }
            const delta = (horizontal ? {ArrowLeft:-1,ArrowRight:1} : {ArrowUp:-1,ArrowDown:1})[e.key]
            if (delta) { e.preventDefault(); apply(size+10*sign*delta) }
        }
        splitter.onpointerdown = e => {
            splitter.setPointerCapture(e.pointerId)
            const start = size
            splitter.onpointermove = move => apply(start+sign*(horizontal ? move.clientX-e.clientX : move.clientY-e.clientY))
            splitter.onlostpointercapture = () => { splitter.onpointermove = null }
        }
        return splitter
    }
    body.append(left,handle('spine',232,48,360,1),canvas,handle('tools',304,280,520,-1),right)
    const vertical = handle('strip',140,120,420,-1)
    // Pointer capture keeps a move alive when a browser would start dragging
    // selected text. Resolve the destination from the release coordinates.
    const targets = new WeakMap()
    function target(element, parent, index) {
        targets.set(element,{parent,index})
    }
    function destination(event) {
        let el = document.elementFromPoint(event.clientX,event.clientY)
        while (el && main.contains(el)) {
            if (targets.has(el)) return el
            el = el.parentElement
        }
        return null
    }
    function draggable(element, value) {
        element.classList.add('movable')
        element.onpointerdown = start => {
            if (!start.isPrimary || start.button !== 0) return
            if (start.pointerType==='touch' && !start.target.closest('.touch-grip')) return
            if (start.pointerType==='touch') start.preventDefault()
            element.setPointerCapture(start.pointerId)
            let over
            const previous=status.textContent
            const clear = () => {
                over?.classList.remove('drop','after-drop','refused','within')
                if (drag) say(previous)
                element.onpointermove = element.onpointerup = element.onpointercancel = null
                drag = null
            }
            element.onpointermove = event => {
                if (Math.hypot(event.clientX-start.clientX,event.clientY-start.clientY)<4 && !drag) return
                drag = value
                const next=destination(event)
                if (next===over) return
                over?.classList.remove('drop','after-drop','refused','within')
                over=next
                if (!over) return say('Drop on a part or inside a region')
                const {parent,index}=targets.get(over)
                const reason=targets.get(over).reason || w.refusal(value,parent,index)
                const inside=index===undefined
                const source=value.id && w.locate(value.id)
                const after=source && source.parent===parent && source.at<index
                over.classList.add(reason?'refused':inside?'within':after?'after-drop':'drop')
                say(reason || (inside?'Place inside':'Place at this position'))
            }
            element.onpointerup = event => {
                const end = destination(event)
                const moved = drag || Math.hypot(event.clientX-start.clientX,event.clientY-start.clientY)>=4
                clear()
                if (!moved) return
                const block = event => {event.stopImmediatePropagation(); event.preventDefault()}
                main.addEventListener('click',block,{capture:true,once:true})
                setTimeout(()=>main.removeEventListener('click',block,true),0)
                if (!end) return say('Drop on a part or inside a region')
                if (targets.get(end).reason) return say(targets.get(end).reason)
                const {parent,index} = targets.get(end)
                edit(()=>value.id ? w.move(value.id,parent,index) : w.add(value.type,parent,index))
            }
            element.onpointercancel = clear
        }
    }
    let widgetSearch=''
    function miniature(type) {
        const sample=node('span',undefined,'miniature')
        sample.setAttribute('aria-hidden','true')
        sample.dataset.kind=type.split('.').pop()
        for (let i=0;i<4;i++) sample.append(node('i'))
        return sample
    }
    function fixed(area) {
        const item=button('🔒 '+area.label,()=>say(area.reason))
        item.className='slot'
        item.dataset.slot=area.slot
        item.title=area.reason
        item.setAttribute('aria-description',area.reason)
        targets.set(item,{reason:area.reason})
        return item
    }
    function library() {
        left.replaceChildren(node('h2','Structure'))
        const rows = w.entries()
        for (const entry of w.pages[u.page].layout) {
            if (entry.slot) {
                left.append(fixed(entry))
                continue
            }
            const group = button(entry.region,()=>{ u.region=entry.region; u.selected=null; render() },u.region===entry.region)
            group.className='region'
            target(group,entry.region)
            left.append(group)
            for (const row of rows.filter(r=>r.region===entry.region)) {
                const n = row.node
                const item = button((n.locked?'🔒 ':'')+w.widgets[n.type].name+(n.hidden?' · hidden':''),()=>pick(n.id),u.selected===n.id)
                item.style.paddingInlineStart = row.depth*12+'px'
                draggable(item,{id:n.id})
                target(item,row.parent,row.at)
                left.append(item)
            }
        }
        const search = node('input')
        search.placeholder='Find a widget'
        search.setAttribute('aria-label',search.placeholder)
        search.value=widgetSearch
        const groups=new Map()
        const empty=node('p','No matching widgets')
        search.oninput=()=>{
            widgetSearch=search.value
            const query=widgetSearch.trim().toLowerCase()
            let total=0
            for (const [category,group] of groups) {
                let found=0
                for (const el of group.querySelectorAll('.widget')) {
                    el.hidden=!(category+' '+el.textContent).toLowerCase().includes(query)
                    if (!el.hidden) found++
                }
                group.hidden=!found
                total+=found
            }
            empty.hidden=!!total
        }
        left.append(node('h2','Widgets'),search,empty)
        for (const [type,schema] of Object.entries(w.widgets)) {
            const category=schema.category
            if (!groups.has(category)) {
                const group=node('div')
                group.append(node('p',category))
                groups.set(category,group)
                left.append(group)
            }
            const item = button('Add '+schema.name,()=>edit(()=>{
                const row = w.locate(u.selected)
                if (schema.root) w.add(type,row?.region || u.region)
                else if (row && w.widgets[row.node.type].children) w.add(type,row.node.id)
                else w.add(type,row?.parent || u.region,row ? row.at+1 : undefined)
                openPanel('Tools')
            }))
            draggable(item,{type})
            if (!schema.pages.includes(u.page)) {
                item.disabled=true
                item.textContent+=' · Switch to '+schema.pages.map(key=>w.pages[key].name).join(', ')
            }
            item.className='widget'
            item.prepend(miniature(type))
            groups.get(category).append(item)
        }
        search.oninput()
    }
    function tokenControl(panel,key,part) {
        const rule=setup.tokens[key]
        const current=(part ? part.style : w.doc.tokens)?.[key]
        if (current===undefined && u.mode!=='advanced') return
        const options={'':'From '+setup.designs[w.doc.parent]}
        for (let i=rule.min;i<=rule.max;i+=rule.step) options[i]=i+rule.unit
        panel.append(node('p',rule.name+' · '+(current===undefined?'Inherited':part?'Only this part':'Your theme')),
            select(rule.name,options,current??'',value=>edit(()=>w.token(key,value===''?null:Number(value),part?.id))))
    }
    function inspector() {
        const row = w.locate(u.selected)
        right.replaceChildren(node('h2',row ? w.widgets[row.node.type].name : 'Story'))
        tokenControl(right,'radius')
        if (!row) {
            right.append(node('p',stages[u.stage]+' · Simulated customer'),node('p','Select a part to edit it or choose a widget to add.'))
            return
        }
        const parent=w.locate(row.parent)
        if (parent) right.prepend(button('Inside '+w.widgets[parent.node.type].name,()=>pick(parent.node.id)))
        const n = row.node, schema = w.widgets[n.type]
        right.append(node('p','Changes are for all screens'))
        const controls = node('fieldset')
        controls.disabled = !!(row.locked || n.locked)
        tokenControl(controls,'weight',n)
        for (const field of schema.fields) {
            const label = node('label',field.name)
            if (field.type==='choice') {
                label.append(select(field.name,field.choices,n.props?.[field.id] ?? field.default,value=>{
                    const current = w.locate(n.id).node
                    edit(()=>w.change(n.id,{props:{...current.props,[field.id]:value}}))
                }))
                controls.append(label)
                continue
            }
            const control = node(field.type==='range'?'input':'textarea')
            if (field.type==='range') Object.assign(control,{type:'range',min:field.min,max:field.max})
            else control.maxLength = field.max
            control.value = n.props?.[field.id] ?? field.default
            control.oninput = () => edit(()=>{
                const current = w.locate(n.id).node
                w.change(n.id,{props:{...current.props,[field.id]:field.type==='range'?Number(control.value):control.value}},field.id)
            },true)
            label.append(control)
            controls.append(label)
        }
        if (schema.variants.length>1) {
            const variants=select('Variant',Object.fromEntries(schema.variants.map(v=>[v,v])),n.variant||schema.variants[0],variant=>edit(()=>w.change(n.id,{variant})))
            controls.append(variants)
            for (const option of variants.options) {
                const required=schema.designs?.[option.value]
                if (!required || required.includes(w.doc.parent)) continue
                const names=required.map(key=>setup.designs[key] || key).join(', ') || 'another theme'
                option.disabled=true
                option.textContent+=' · '+names
                if (option.selected) {
                    variants.value=schema.variants[0]
                    controls.append(node('p','Using '+variants.value+' because '+n.variant+' requires '+names))
                }
            }
        }
        const destinations = Object.fromEntries(w.pages[u.page].layout.filter(a=>a.region).map(a=>[a.region,a.region]))
        for (const entry of w.entries()) if (entry.node.id!==n.id && w.widgets[entry.node.type].children) destinations[entry.node.id]=w.widgets[entry.node.type].name+' · '+entry.node.id.slice(1,5)
        const move=select('Move to',{'':'Move to…',...destinations},'',parent=>edit(()=>w.move(n.id,parent)))
        for (const option of move.options) {
            if (!option.value) continue
            const reason=w.refusal({id:n.id},option.value)
            if (reason) {
                option.disabled=true
                option.textContent+=' · '+reason
            }
        }
        controls.append(move)
        for (const [title,action] of [
            ['Move up',()=>w.move(n.id,row.parent,Math.max(0,row.at-1))],
            ['Move down',()=>w.move(n.id,row.parent,row.at+1)],
            ['Duplicate',()=>w.duplicate(n.id)],
            [n.hidden?'Show':'Hide',()=>w.change(n.id,{hidden:!n.hidden})],
            ['Reset',()=>w.change(n.id,{props:{},variant:schema.variants[0],hidden:false})],
            ['Remove',()=>w.remove(n.id)]
        ]) controls.append(button(title,()=>edit(action)))
        right.append(controls,button(n.locked?'Unlock':'Lock',()=>edit(()=>w.change(n.id,{locked:!n.locked}))))
        right.append(node('h2','Who sees it'))
        for (const [stage,name] of Object.entries(stages)) {
            const visible = !n.when || n.when.stages.includes(stage)
            const item=button(name,()=>edit(()=>w.paint([{id:n.id,stage,visible:!visible}])),visible)
            item.setAttribute('aria-label',schema.name+' for '+name)
            item.disabled=!!(row.locked || n.locked || (stage==='guest' && schema.policy==='owner'))
            right.append(item)
        }
        if (u.mode==='advanced') right.append(node('p',row.region+' / '+n.type+' · v'+n.version))
    }
    function sample(page) {
        const sample = node('div', undefined, 'sample')
        if (page === 'home') {
            sample.append(node('small','STOREFRONT'),node('h2','Find your next plan'),node('p','Explore products and subscriptions.'))
            return sample
        }
        const messages = {guest:'Sign in to see your account',new:'Ready to get started?',active:'Your access is active',many:'Three active services',unpaid:'An invoice is due',expired:'Your plan has ended'}
        const summary = node('div',undefined,'summary')
        summary.append(node('small',messages[u.stage]),node('h2',u.stage==='guest'?'Welcome':'Hello Alex'))
        sample.append(summary)
        if (!['new','guest'].includes(u.stage)) {
            const card=node('div',undefined,'plan')
            const words=node('div')
            words.append(node('strong','Standard plan'), node('p',u.stage==='unpaid'?'Payment due':u.stage==='expired'?'Expired':'Renews in 19 days'))
            card.append(words,node('strong','$12.00'),node('span',u.stage==='unpaid'?'Pay invoice':'Manage','mock-action'))
            sample.append(card)
        }
        return sample
    }
    function outline(page, editable) {
        const sheet = node('div',undefined,'sheet')
        const menu = node('div',undefined,'sample-nav')
        menu.append(node('strong',w.doc.child?.name || setup.designs[w.doc.parent]),node('span','Home'),node('span','Shop'),node('span','Account'))
        sheet.append(menu)
        if (!editable) sheet.append(node('h2',w.pages[page].name))
        if (w.pages[page].readOnly) sheet.append(node('p','Not editable yet'))
        const draw = (parent,list,key) => {
            if (editable) target(parent,key)
            list.forEach((n,i)=>{
                if (!w.visible(n)) return
                const part=node('div',undefined,'part')
                const title=[n.props?.title,n.props?.text,n.props?.alt].filter(Boolean).join('\n') || w.widgets[n.type].name
                if (editable) {
                    const el=button(title,()=>pick(n.id),u.selected===n.id)
                    el.dataset.id=n.id
                    if (n.style?.weight!=null) el.style.fontWeight=n.style.weight
                    if (w.doc.tokens?.radius!=null) el.style.borderRadius=w.doc.tokens.radius+'px'
                    el.tabIndex=-1
                    el.className='display-'+n.type.split('.').pop()+' variant-'+(n.variant || 'default')
                    const grip=node('span','⠿','touch-grip')
                    grip.setAttribute('aria-hidden','true')
                    el.prepend(grip)
                    draggable(el,{id:n.id})
                    target(el,key,i)
                    part.append(el)
                } else part.append(miniature(n.type),node('span',title))
                if (w.widgets[n.type].children) {
                    const inside=node('div',undefined,'inside')
                    if (n.type!=='core.section') inside.style.setProperty('--count',n.props?.columns||2)
                    else inside.style.textAlign=n.props?.align||'start'
                    draw(inside,n.children||[],n.id)
                    part.append(inside)
                }
                parent.append(part)
            })
        }
        for(const area of w.pages[page].layout) {
            if (area.slot) {
                if (['access','membership'].includes(area.slot)) {
                    const mock=sample(page)
                    targets.set(mock,{reason:area.reason})
                    mock.onclick=()=>say(area.reason)
                    sheet.append(mock)
                }
                sheet.append(editable ? fixed(area) : node('div','🔒 '+area.label,'slot'))
            }
            else {
                const region=node('div',undefined,'area')
                const parts=w.doc.pages[page]?.regions?.[area.region]||[]
                if (!parts.length) region.append(node('span',area.region))
                draw(region,parts,area.region)
                sheet.append(region)
            }
        }
        return sheet
    }
    let pendingPreview
    function cancel(keepFrame=false) {
        pendingPreview?.abort()
        pendingPreview=undefined
        clearTimeout(hover)
        ++ticket
        if (keepFrame!==true) canvas.querySelector('iframe')?.remove()
    }
    // Copy only passive markup. Template contents never join the admin document.
    function passive(html) {
        const template=node('template')
        template.innerHTML=html
        for (const el of template.content.querySelectorAll('*')) {
            if (!/^(DIV|SECTION|ASIDE|P|SPAN|H2|STRONG|A|HR|UL|LI|SUMMARY|DETAILS)$/.test(el.tagName)) {
                el.remove()
                continue
            }
            for (const attr of Array.from(el.attributes)) {
                if (!['class','data-node','data-region','data-radius','data-weight','open'].includes(attr.name)) el.removeAttribute(attr.name)
            }
        }
        return template
    }
    function connectFrame(frame,holder) {
        const doc=frame.contentDocument
        if (!doc?.body?.inert || !holder.isConnected) return
        const outline=node('div',undefined,'frame-selection')
        outline.hidden=true
        holder.append(outline)
        const parts=()=>Array.from(doc.querySelectorAll('[data-node]'))
        function mark(el) {
            outline.hidden=!el
            if (!el) return
            const r=el.getBoundingClientRect()
            Object.assign(outline.style,{left:r.left+'px',top:r.top+'px',width:r.width+'px',height:r.height+'px'})
        }
        const selected=()=>mark(parts().find(el=>el.dataset.node===u.selected))
        // Same inert rectangle hit testing as the classic Theme Studio.
        function hit(event) {
            return parts().reverse().find(el=>{
                const r=el.getBoundingClientRect()
                return r.width && r.height && event.clientX>=r.left && event.clientX<=r.right &&
                    event.clientY>=r.top && event.clientY<=r.bottom
            })
        }
        doc.addEventListener('mousemove',e=>mark(hit(e)))
        doc.addEventListener('click',e=>{
            e.preventDefault()
            const id=hit(e)?.dataset.node
            if (!id || !w.locate(id)) return
            u.selected=id
            library()
            inspector()
            storyline()
            selected()
            openPanel('Tools')
        })
        doc.addEventListener('scroll',selected)
        frame.contentWindow.addEventListener('resize',selected)
        frame.onmouseleave=selected
        frame.refresh=template=>{
            const before=doc.querySelectorAll('body > [data-region]')
            const after=template.content.querySelectorAll('[data-region]')
            if (before.length!==after.length || !Array.from(before).every((el,i)=>el.dataset.region===after[i].dataset.region)) return false
            before.forEach((el,i)=>{
                if (!el.isEqualNode(after[i])) el.replaceWith(doc.importNode(after[i],true))
            })
            selected()
            return true
        }
        selected()
    }
    function frameSource(html,page) {
        const color=(key,fallback)=>{
            const value=palette()['night-'+key]||''
            return /^(?:#[0-9a-f]{6}|hsl\([0-9.,% ]+\))$/i.test(value) ? value : fallback
        }
        // The frame receives no scripts, cookie-bearing page URL, forms or customer records.
        const header=sample(page)
        const style='body{margin:0;padding:24px;font:15px/1.5 system-ui;overflow-wrap:anywhere;'+
            'background:'+color('background','#10131f')+';color:'+color('base','#eef0f7')+'}'+
            'a{color:inherit}.slot{opacity:.7;padding:12px 0}.plan,.pw-studio-card{background:'+color('background-secondary','#1b2033')+';border-radius:14px;padding:14px}'+
            '.plan{display:flex;align-items:center;justify-content:space-between}'+
            (setup.componentStyles || '')
        return '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'"><style>'+style+'</style><body inert>'+header.outerHTML+html
    }
    function preview(tile,page,delay=260) {
        const interactive=tile.classList.contains('frame-holder')
        cancel(interactive)
        const token = ticket
        hover = setTimeout(async()=>{
            try {
                const request=new AbortController()
                pendingPreview=request
                const html=await setup.preview(w.doc,page,u.stage,request.signal)
                if (ticket!==token || !tile.isConnected) return
                const safe=passive(html)
                const current=tile.querySelector('iframe')
                if (current?.refresh?.(safe)) return
                tile.replaceChildren()
                const frame=node('iframe')
                frame.setAttribute('sandbox',interactive?'allow-same-origin':'')
                if (interactive) frame.addEventListener('load',()=>connectFrame(frame,tile),{once:true})
                frame.setAttribute('referrerpolicy','no-referrer')
                frame.tabIndex=-1
                frame.title='Simulated '+w.pages[page].name
                frame.srcdoc=frameSource(safe.innerHTML,page)
                tile.append(frame)
            } catch {
                if(ticket===token) {
                    if (interactive) tile.replaceChildren()
                    say('Preview not available')
                }
            }
            finally { if(ticket===token) pendingPreview=undefined }
        },delay)
    }
    function paint() {
        const current=canvas.querySelector('.frame-holder')
        const identity=JSON.stringify([u.page,u.stage,w.doc.parent,w.doc.child?.id])
        if (inspecting && current?.dataset.identity===identity) {
            canvas.dataset.device=u.device
            preview(current,u.page,100)
            return
        }
        cancel()
        canvas.replaceChildren()
        canvas.dataset.device=u.device
        if(u.view==='pages') {
            for(const page of Object.keys(w.pages)) {
                const tile=button('',()=>choose(page,'edit'))
                tile.className='tile'
                tile.append(outline(page,false))
                if (w.pages[page].readOnly) {
                    canvas.append(tile)
                    continue
                }
                tile.onpointerenter=e=>{ if(e.pointerType!=='touch') preview(tile,page) }
                tile.onfocus=()=>preview(tile,page)
                tile.onblur=tile.onpointerleave=cancel
                canvas.append(tile)
            }
        } else if (inspecting) {
            const holder=node('div',undefined,'frame-holder')
            holder.dataset.identity=identity
            canvas.append(holder)
            preview(holder,u.page,0)
        } else canvas.append(outline(u.page,true))
    }
    function storyline() {
        strip.replaceChildren(vertical,node('strong','Simulated customer'))
        for(const [id,name] of Object.entries(stages)) strip.append(button(name,()=>{u.stage=id;render()},id===u.stage))
        if (u.view==='pages') {
            for(const [id,page] of Object.entries(w.pages)) {
                strip.append(node('span',page.name))
                for(const stage of Object.keys(stages)) {
                    const reachable = page.audience==='signed' ? stage!=='guest' : page.audience!=='guest' || stage==='guest'
                    const denial=page.audience==='guest'?'Guests only':'Sign in required'
                    const cell = button(reachable?String(w.count(id,stage)):denial,()=>{dismiss();u.stage=stage;choose(id,'customer')})
                    cell.disabled = !reachable
                    cell.title=reachable?'Visible parts':denial
                    cell.setAttribute('aria-label',page.name+' for '+stages[stage])
                    strip.append(cell)
                }
            }
            return
        }
        if(u.view!=='customer') return
        let stroke
        const enter = cell => {
            if (!cell?.dataset.part || cell.disabled) return
            const id=cell.dataset.part, stage=cell.dataset.stage
            stroke.cells.set(id+':'+stage,{id,stage,visible:stroke.visible})
            cell.setAttribute('aria-pressed',String(stroke.visible))
            cell.textContent=stroke.visible?'✓':'–'
        }
        for(const row of w.entries()) {
            const n=row.node, spec=w.widgets[n.type]
            if (n.id!==u.selected && !n.when && !(u.mode==='advanced' && row.depth===1)) continue
            strip.append(button(spec.name,()=>pick(n.id),n.id===u.selected))
            for(const [stage,name] of Object.entries(stages)) {
                const visible=!n.when || n.when.stages.includes(stage)
                const cell=button(visible?'✓':'–',e=>{ if(e.detail===0) edit(()=>w.paint([{id:n.id,stage,visible:!visible}])) },visible)
                cell.dataset.part=n.id
                cell.dataset.stage=stage
                cell.disabled=!!(n.locked || row.locked || (stage==='guest' && spec.policy==='owner'))
                if (cell.disabled) {
                    const reason=(n.locked || row.locked) ? 'Unlock this part first' : 'Requires a signed-in customer'
                    cell.setAttribute('aria-description',reason)
                    cell.title=reason
                    cell.textContent='–'
                    cell.setAttribute('aria-pressed','false')
                }
                cell.setAttribute('aria-label',spec.name+' visibility for '+name)
                cell.onpointerdown=e=>{
                    if (e.button!==0) return
                    stroke={cells:new Map(),visible:!visible}
                    cell.setPointerCapture(e.pointerId)
                    enter(cell)
                }
                cell.onpointermove=e=>{if(stroke) enter(document.elementFromPoint(e.clientX,e.clientY))}
                cell.onpointerup=()=>{
                    if(!stroke) return
                    const edits=[...stroke.cells.values()]
                    stroke=null
                    edit(()=>w.paint(edits))
                }
                cell.onpointercancel=()=>{stroke=null;render()}
                strip.append(cell)
            }
        }
    }
    function render() {
        if (!u.region || !w.pages[u.page].layout.some(a=>a.region===u.region)) u.region='main'
        if (w.pages[u.page].readOnly) inspecting=false
        for (const [key,value] of Object.entries(palette())) {
            if (/^night-[a-z-]+$/.test(key) && CSS.supports('color',value)) main.style.setProperty('--'+key,value)
        }
        themeAddress()
        main.dataset.stage = u.stage
        main.dataset.view = u.view
        main.classList.toggle('full',fullscreen)
        const switcher=node('div',undefined,'views')
        switcher.setAttribute('role','group')
        switcher.setAttribute('aria-label','Workspace')
        const views = ['customer','pages','edit'].map(v=>button(v[0].toUpperCase()+v.slice(1),()=>changeView(v),u.view===v))
        const picks = Object.fromEntries(Object.entries(w.pages).map(([id,p])=>[id,p.name]))
        switcher.append(...views)
        const compact=node('div',undefined,'views')
        compact.append(...views.map((view,i)=>button(view.textContent,()=>views[i].click(),view.getAttribute('aria-pressed')==='true')))
        quick.replaceChildren(compact,...Object.keys(panels).filter(name=>name!=='Audience'||u.view!=='edit').map(name=>button(name,()=>openPanel(name))))
        const themes={...setup.designs}
        for (const [id,label] of Object.entries(copies)) themes['copy:'+id]=label
        const current=w.doc.child ? 'copy:'+w.doc.child.id : setup.design
        if (w.doc.child) themes[current]=w.doc.child.name
        bar.replaceChildren(close,switcher,select('Theme',themes,current,design=>{
            const next=new URL(location.href)
            next.searchParams.delete('copy')
            if (design.startsWith('copy:')) {
                next.searchParams.set('design',setup.design)
                next.searchParams.set('copy',design.slice(5))
            } else next.searchParams.set('design',design)
            location.assign(next)
        }),button('Theme options',themeOptions),select('Page',picks,u.page,p=>choose(p)))
        for (const [id,name] of Object.entries(devices)) bar.append(button(name,()=>{u.device=id;render()},u.device===id))
        if(u.view!=='pages' && !w.pages[u.page].readOnly) bar.append(button(inspecting?'Back to editing':'Preview',()=>{inspecting=!inspecting;render()}))
        bar.append(button(u.mode==='simple'?'Advanced':'Simple',()=>{u.mode=u.mode==='simple'?'advanced':'simple';render()}),
            button('Undo',()=>edit(()=>w.undo())),button('Redo',()=>edit(()=>w.undo(1))),
            button(fullscreen?'Exit full screen':'Full screen',()=>{fullscreen=!fullscreen;render()}),
            button(main.dataset.theme==='dark'?'Light':'Dark',()=>{
                main.dataset.theme=main.dataset.theme==='dark'?'light':'dark'
                localStorage.setItem(pref+'.theme',main.dataset.theme)
                render()
            }),status,button('Save draft',()=>save()),w.doc.child ? node('span','Draft copy') : button('Publish',review))
        storyline()
        library()
        inspector()
        paint()
    }
    main.onkeydown = e => {
        if (drawer.open || e.target.closest('input,textarea,select,dialog')) return
        const id=u.selected, row=w.locate(id)
        const command = e.ctrlKey || e.metaKey
        const onCanvas=canvas.contains(e.target) && u.view!=='pages'
        if(onCanvas && !e.altKey && ['ArrowDown','ArrowUp'].includes(e.key)) {
            const parts=[...canvas.querySelectorAll('[data-id]')]
            const at=parts.findIndex(p=>p.dataset.id===id)
            const next=parts[at+(e.key==='ArrowDown'?1:-1)]
            if(next) {
                u.selected=next.dataset.id
                render()
                canvas.querySelector('[data-id="'+u.selected+'"]')?.focus()
            }
            e.preventDefault()
            return
        }
        if(command && e.key.toLowerCase()==='k') {
            e.preventDefault()
            fullscreen=false
            if (u.view==='pages') changeView('edit')
            else render()
            openPanel('Widgets')
            left.querySelector('input').focus()
            return
        }
        if(command && e.key.toLowerCase()==='z') edit(()=>w.undo(e.shiftKey?1:-1))
        else if(command && e.key.toLowerCase()==='s') save()
        else if(command && e.key.toLowerCase()==='d' && id) edit(()=>w.duplicate(id))
        else if(e.key==='Escape') {
            if (inspecting) inspecting=false
            else if (fullscreen) fullscreen=false
            else if (u.selected) u.selected=null
            else if (u.view!=='pages') { e.preventDefault(); changeView('pages'); return }
            render()
        }
        else if(onCanvas && e.key.toLowerCase()==='f') {fullscreen=!fullscreen;render()}
        else if(onCanvas && row && e.key.toLowerCase()==='h') edit(()=>w.change(id,{hidden:!row.node.hidden}))
        else if(onCanvas && row && e.key.toLowerCase()==='m') {
            openPanel('Tools')
            right.querySelector('[aria-label="Move to"]')?.focus()
            e.preventDefault()
            return
        }
        else if(row && e.altKey && e.key==='ArrowRight') edit(()=>w.move(id,row.list[row.at-1]?.id))
        else if(row && e.altKey && e.key==='ArrowLeft') {
            const parent=w.locate(row.parent)
            if(parent) edit(()=>w.move(id,parent.parent,parent.at+1))
        }
        else if(row && e.altKey && ['ArrowDown','ArrowUp'].includes(e.key)) edit(()=>w.move(id,row.parent,Math.max(0,row.at+(e.key==='ArrowUp'?-1:1))))
        else if(row && canvas.contains(e.target) && e.key==='Delete') edit(()=>w.remove(id))
        else return
        if(onCanvas) (canvas.querySelector('[data-id="'+u.selected+'"]') || canvas).focus()
        e.preventDefault()
    }
    const unload=e=>{if(w.dirty)e.preventDefault()}
    window.addEventListener('beforeunload',unload)
    window.addEventListener('popstate',readView)
    const cleanup=new MutationObserver(()=>{
        if (root.isConnected) return
        cancel()
        clearTimeout(autosave)
        window.removeEventListener('beforeunload',unload)
        mobile.removeEventListener('change',dismiss)
        window.removeEventListener('popstate',readView)
        cleanup.disconnect()
    })
    cleanup.observe(document.body,{childList:true,subtree:true})
    readView()
    return w
}
