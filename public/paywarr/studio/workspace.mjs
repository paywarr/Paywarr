// Only the document is persisted. Selection and viewport are independent of history.
export const stages = { guest:'Guest', new:'New', active:'Active', many:'Several', unpaid:'Unpaid', expired:'Expired' }
const uid = () => 'n' + crypto.randomUUID().replaceAll('-', '')
const renew = node => {
    node.id = uid()
    node.children?.forEach(renew)
    return node
}

export class Workspace {
    constructor({ pages, widgets, document }) {
        this.pages = pages
        this.widgets = widgets
        this.ui = { view: 'customer', page: pages.dashboard ? 'dashboard' : Object.keys(pages)[0],
            stage: 'active', device: 'desktop', mode: 'simple', selected: null }
        this.history = [structuredClone(document)]
        this.index = 0
        this.savedByTheme=new Map()
        this.markSaved(document)
    }

    get doc() { return this.history[this.index] }
    get dirty() { return JSON.stringify(this.doc) !== this.savedByTheme.get(this.doc.child?.id) }

    markSaved(doc) { this.savedByTheme.set(doc.child?.id,JSON.stringify(doc)) }

    copyTheme(name) { this.theme(name,this.doc.parent,true) }

    parentTheme(parent,name) { this.theme(this.doc.child?.name || name,parent,false) }

    theme(name,parent,duplicate) {
        this.edit(doc=>{
            if (duplicate || !doc.child) doc.child={id:uid().slice(1),name}
            else doc.child.name=name
            if (parent===doc.parent) return
            doc.parent=parent
            const visit=node=>{
                const widget=this.widgets[node.type]
                const allowed=widget.designs?.[node.variant]
                if (allowed && !allowed.includes(parent)) node.variant=widget.variants[0]
                node.children?.forEach(visit)
            }
            for (const page of Object.values(doc.pages)) {
                for (const nodes of Object.values(page.regions)) nodes.forEach(visit)
            }
        })
    }

    switchView(view) {
        if (!['customer','pages','edit'].includes(view)) throw Error('Unknown view')
        this.ui.view = view
    }

    visible(node,stage=this.ui.stage) {
        return !node.hidden && (!node.when || node.when.stages.includes(stage)) &&
            !(stage==='guest' && this.widgets[node.type].policy==='owner')
    }

    count(page,stage) {
        const tally=list=>list.reduce((sum,node)=>this.visible(node,stage)
            ? sum+1+tally(node.children || []) : sum,0)
        return Object.values(this.doc.pages[page]?.regions || {}).reduce((sum,list)=>sum+tally(list),0)
    }

    entries(doc = this.doc) {
        const rows = []
        const walk = (list, parent, depth, locked, region) => list.forEach((node, at) => {
            rows.push({ node, list, parent, depth, locked, at, region })
            walk(node.children || [], node.id, depth + 1, locked || node.locked, region)
        })
        for (const [region, list] of Object.entries(doc.pages[this.ui.page]?.regions || {})) {
            walk(list, region, 1, false, region)
        }
        return rows
    }

    locate(id, doc) {
        return this.entries(doc).find(row => row.node.id === id) || null
    }

    edit(apply, group = null, checkOnly = false) {
        const next = structuredClone(this.doc)
        if (Array.isArray(next.pages)) next.pages = {}
        const selected = apply(next)
        const rows = this.entries(next)
        if (rows.length > 60 || rows.some(row => row.depth > 4)) throw Error('Limit of 60 parts and four levels per page')
        if (new TextEncoder().encode(JSON.stringify(next)).length > 400000) throw Error('Design exceeds 400 kB')
        if (checkOnly || JSON.stringify(this.doc) === JSON.stringify(next)) return
        const now = performance.now()
        const replace = group && group === this.group && now - this.last < 900
        this.history.splice(this.index + (replace ? 0 : 1), Infinity, next)
        if (this.history.length > 61) this.history.shift()
        this.index = this.history.length - 1
        this.group = group
        this.last = now
        if (selected !== undefined) this.ui.selected = selected
    }

    undo(direction = -1) {
        if (!this.history[this.index + direction]) return
        this.index += direction
        this.group = null
        if (!this.locate(this.ui.selected)) this.ui.selected = null
    }

    editable(doc, id, unlocking = false) {
        const row = this.locate(id, doc)
        if (!row) throw Error('Choose a part first')
        if (row.locked || (row.node.locked && !unlocking)) throw Error('Unlock this part first')
        return row
    }

    insert(doc, node, parent, index) {
        const page = doc.pages[this.ui.page] ??= { regions: {} }
        if (Array.isArray(page.regions)) page.regions = {}
        const layout = this.pages[this.ui.page].layout
        let target = layout.find(area => area.region && area.region === parent)
        let list, limit
        if (target) {
            limit = target.limit
            list = page.regions[parent] ??= []
        } else {
            if (this.widgets[node.type].root) throw Error('Sections belong directly on the page')
            const row = this.editable(doc, parent)
            limit = this.widgets[row.node.type].children
            list = row.node.children ??= []
            target = layout.find(area => area.region === row.region)
        }
        const check = part => {
            if (!target.only.includes(part.type)) throw Error('This part is unavailable here')
            part.children?.forEach(check)
        }
        check(node)
        if (!limit || list.length >= limit) throw Error('No room for another part here')
        list.splice(index ?? list.length, 0, node)
        return node.id
    }

    place({id,type}, parent, index, checkOnly=false) {
        this.edit(doc => {
            if (!id) return this.insert(doc, { id: uid(), type, version: this.widgets[type].version, props: {} }, parent, index)
            const { list, at, node } = this.editable(doc, id)
            list.splice(at, 1)
            if (!this.pages[this.ui.page].layout.some(area=>area.region===parent) && !this.locate(parent,doc)) {
                throw Error('Choose a destination outside this part')
            }
            return this.insert(doc, node, parent, index)
        },null,checkOnly)
    }

    refusal(value, parent, index) {
        try {
            this.place(value,parent,index,true)
            return null
        } catch (error) { return error.message }
    }

    add(type, parent, index) { this.place({type},parent,index) }
    move(id, parent, index) { this.place({id},parent,index) }

    duplicate(id) {
        this.edit(doc => {
            const { node, parent, at } = this.editable(doc, id)
            return this.insert(doc, renew(structuredClone(node)), parent, at + 1)
        })
    }

    remove(id) {
        this.edit(doc => {
            const { list, at } = this.editable(doc, id)
            const containsLock = node => node.locked || node.children?.some(containsLock)
            if (containsLock(list[at])) throw Error("Unlock the parts inside first")
            list.splice(at, 1)
            return null
        })
    }

    paint(stroke) {
        this.edit(doc => {
            const all = Object.keys(stages)
            for (const {id,stage,visible} of stroke) {
                const {node} = this.editable(doc,id)
                const values = new Set(node.when?.stages || all)
                if (visible) values.add(stage)
                else values.delete(stage)
                if (values.size === all.length) delete node.when
                else node.when = {stages:all.filter(key=>values.has(key))}
            }
        })
    }

    token(key,value,id) {
        this.edit(doc=>{
            const target=id ? this.editable(doc,id).node : doc
            const field=id?'style':'tokens'
            const values={...target[field]}
            if (value===null) delete values[key]
            else values[key]=value
            if (Object.keys(values).length) target[field]=values
            else delete target[field]
        })
    }

    change(id, patch, field) {
        this.edit(doc => {
            const { node } = this.editable(doc, id, Object.keys(patch).length === 1 && patch.locked === false)
            Object.assign(node, patch)
        }, field ? id + ':' + field : null)
    }
}
