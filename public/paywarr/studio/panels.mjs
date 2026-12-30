// What stands on the screen all the time: the top, the parts on the left, the tools on the right, the wall of pages and the strip below.
import { esc as e, icon as I, t } from './dom.mjs'
import { stages } from './workspace.mjs'
import { devices } from './frame.mjs'
import { cssEditor, groups, iconOf, menuList, menuPresets, motionStudio, phrase, pressed, screenName, target, tokenFields, warn } from './fields.mjs'

export const about = { guest: 'Not signed in', new: 'Signed in, nothing bought', active: 'Pays and uses the service', many: 'Several services at once', unpaid: 'An invoice is waiting', expired: 'The service has ended' }
const button = (act, inside, more = '') => `<button data-do="${act}" ${more}>${inside}</button>`
const logo = '<svg width="26" height="26" viewBox="0 0 26 26" aria-hidden="true"><path d="M3 4h20v5H3z" fill="var(--st)"/><path d="M3 11h13v5H3z" fill="currentColor"/><path d="M3 18h6v5H3z" fill="currentColor" opacity=".55"/></svg>'

export const deviceSwitch = ({ ws }) => `<div class="seg dev" role="group" aria-label="${t('Screen')}">${Object.entries(devices).map(([k, d]) => button(`ui device ${k}`, I(k === 'small' ? 'mobile' : k, k === 'small' ? 14 : 17), `${pressed(ws.ui.device === k)} aria-label="${e(t(':name, :width pixels', { name: t(d[0]), width: d[1] }))}" title="${e(t(d[0]))}, ${d[1]} px"`)).join('')}</div>`

const dataSource = ({ ui }) => `<div class="seg preview-data" role="group" aria-label="${t('Preview data')}">${button('previewData demo', t('Demo'), pressed(ui.previewData === 'demo'))}${button('previewData live', t('Live Preview'), pressed(ui.previewData === 'live'))}</div>`

export function top(s) {
    const { ws } = s, { ui } = ws, page = ui.view !== 'pages', undo = ws.undoLabel, redo = ws.redoLabel, waits = s.changes().length
    return `<header class="top" data-key="top"><span class="ib logo">${logo}</span>
        <nav class="crumb" aria-label="${t('Where you are')}">${button('view pages', t('All pages'), page ? '' : 'aria-current="page"')}${page ? `<label><select data-in="page" aria-label="${t('Page')}">${Object.entries(ws.pages).map(([k, p]) => `<option value="${k}" ${k === ui.page ? 'selected' : ''}>${e(p.name)}</option>`).join('')}</select></label>` : ''}</nav>
        <div class="seg look3" role="group" aria-label="${t('View')}">${[['customer', 'user', 'Customer'], ['pages', 'grid', 'Pages'], ['edit', 'brush', 'Edit']].map(([k, i, n]) => button(`view ${k}`, `${I(i, 16)}<span>${t(n)}</span>`, `${pressed(ui.view === k)} aria-label="${t(n)}"`)).join('')}</div>
        <button class="ask" data-do="open find" aria-label="${t('Find or do anything')}">${I('search', 16)}<span>${t('Find or do anything')}</span><kbd>Ctrl K</kbd></button>${deviceSwitch(s)}
        <div class="seg mode" role="group" aria-label="${t('Mode')}">${button('ui mode simple', t('Simple'), pressed(ui.mode === 'simple'))}${button('ui mode advanced', t('Advanced'), pressed(ui.mode === 'advanced'))}</div>
        <button class="ib" data-do="undo" aria-label="${t('Undo')}" title="${e(undo ? t('Undo: :what', { what: undo }) : t('Nothing to undo'))}" ${undo ? '' : 'aria-disabled="true"'}>${I('undo')}</button><button class="ib" data-do="redo" aria-label="${t('Redo')}" title="${e(redo ? t('Redo: :what', { what: redo }) : t('Nothing to redo'))}" ${redo ? '' : 'aria-disabled="true"'}>${I('redo')}</button>
        ${dataSource(s)}<button class="b exit-editor" data-do="open exit">${t('Exit Editor')}</button><button class="b main" data-do="open publish">${s.ui.problems.length ? I('warn', 15) : ''}${t('Publish')}${waits ? `<i aria-label="${e(t(':count changes', { count: waits }))}">${waits}</i>` : ''}</button></header>`
}

// The parts of the page

function branch(s, list, deep) {
    const { ws } = s
    return list.map(node => {
        const why = ws.unseen(node), name = ws.nameOf(node), on = ws.ui.selected === node.id, box = ws.widget(node)?.children
        return `<li data-key="n-${node.id}"><div class="row${on ? ' on' : ''}${why ? ' dim' : ''}" style="--d:${deep}" data-row="${node.id}"><button class="name" data-do="sel ${node.id}" data-drag="move ${node.id}" ${on ? 'aria-current="true"' : ''} title="${e(why ? `${name}. ${why}` : name)}" aria-label="${e(why ? `${name}, ${why}` : name)}">${I(iconOf(node.type), 16)}<span>${e(name)}</span>${why ? `<small>${e(why)}</small>` : ''}${node.locked ? I('lock', 13) : ''}</button><button class="ib" data-do="hide ${node.id}" aria-label="${e(t(node.hidden ? 'Show :name' : 'Hide :name', { name }))}">${I(node.hidden ? 'eyeoff' : 'eye', 15)}</button></div>${
            box ? `<ul>${branch(s, node.children || [], deep + 1) || `<li class="hint" style="--d:${deep + 1}">${t('Empty')}</li>`}</ul>` : ''}</li>`
    }).join('')
}

export function spine(s) {
    const { ws, ui } = s, regions = ws.doc.pages[ws.ui.page]?.regions || {}
    return `<aside class="spine" data-key="spine" aria-label="${t('Parts of the page')}"><button class="ib" data-do="spine" aria-expanded="${ui.spine}" aria-label="${t(ui.spine ? 'Only icons' : 'Show names')}" title="${t(ui.spine ? 'Only icons' : 'Show names')}">${I('layers')}</button><ul class="list">${ws.pages[ws.ui.page].layout.map(area => area.slot
        ? `<li data-key="s-${area.slot}"><button class="row locked" data-do="why ${area.slot}" aria-label="${e(t(':name, fixed', { name: area.label }))}" title="${e(area.label)}">${I('lock', 14)}<span>${e(area.label)}</span><small>${t('Fixed')}</small></button></li>`
        : `<li data-key="r-${area.region}"><div class="row area" data-area="${area.region}"><span>${e(area.name)}</span></div><ul>${branch(s, regions[area.region] || [], 1) || `<li class="hint" style="--d:1">${t('Empty')}</li>`}</ul></li>`).join('')}</ul></aside>`
}

// The tools

const lenses = { story: ['Story', 'user'], design: ['Design', 'brush'], nav: ['Menu', 'nav'], motion: ['Movement', 'motion'], css: ['CSS', 'code'] }
const tabs = { lack: ['Missing', 'warn'], content: ['Content', 'text'], look: ['Look', 'image'], style: ['Style', 'brush'], when: ['Who', 'user'], motion: ['Movement', 'motion'], css: ['CSS', 'code'] }

export function ideas(s, stage) {
    const { ws } = s
    return Object.entries(ws.setup.ideas).filter(([, idea]) => (!stage || idea.stage === stage) && ws.pages[idea.page]).map(([k, idea]) => {
        const need = idea.needs && ws.setup.capabilities[idea.needs], lack = need && !need.has
        return `<button class="idea" data-key="i-${k}" ${lack ? 'aria-disabled="true"' : `data-do="idea ${k}"`}><b>${e(t(idea.name))}</b><small>${e(lack ? t('Needs :what. :how', { what: need.name, how: need.fix || '' }) : t(idea.help))}</small></button>`
    }).join('')
}

const answers = { ready: 'Answers', empty: 'Has nothing', loading: 'Is loading', stale: 'Is behind', away: 'Is away' }

function story(s) {
    const { ws } = s, { ui } = ws, page = ui.view !== 'pages', only = [], not = [], offers = ideas(s, ui.stage)
    if (page) for (const { node } of ws.entries()) {
        const why = ws.unseen(node), some = ws.who(node).now.length < ws.who(node).all.length
        if (why) not.push([node, why])
        else if (some) only.push([node, ws.who(node).now.length > 1 ? t('and :count more', { count: ws.who(node).now.length - 1 }) : t('only them')])
    }
    const list = rows => `<ul class="tl">${rows.map(([node, note]) => `<li><button data-do="sel ${node.id}">${I(iconOf(node.type), 16)}<span>${e(ws.nameOf(node))}</span><small>${e(note)}</small></button></li>`).join('')}</ul>`
    return `<p class="big">${t(about[ui.stage])}</p>${!page ? `<p class="hint">${t('The outlines show what this customer meets on each page. Rest on one to see it for real.')}</p>` : ws.reaches(ui.page, ui.stage) ? '' : warn(e(t('This customer does not come to :page.', { page: ws.pages[ui.page].name.toLowerCase() })))}
        ${page ? `<h3>${t('Made for them')}</h3>${only.length ? list(only) : `<p class="hint">${t('Nothing yet. They see what everyone sees.')}</p>`}<button class="b" data-do="onlyFor">${I('plus', 15)}${t('Something only for them')}</button>` : ''}
        ${page && ws.entries().some(({ node }) => ws.widgets[node.type]?.states?.loading) ? `<h3>${t('Try what a service can do')}</h3><div class="chips" role="group" aria-label="${t('Try what a service can do')}">${Object.entries(answers).map(([k, n]) => button(`ui answers ${k}`, t(n), pressed(ui.answers === k))).join('')}</div><p class="hint">${t('Only changes this preview.')}</p>` : ''}
        ${not.length ? `<h3>${t('They do not see')}</h3>${list(not)}` : ''}${offers ? `<h3>${t('Ready-made ideas')}</h3>${offers}` : ''}
        <h3>${t('Need a hand?')}</h3><button class="b" data-do="guide">${I('star', 15)}${t('Guided setup')}</button>`
}

function design(s) {
    const { ws, ui } = s, adv = ws.ui.mode === 'advanced', parent = ws.setup.parents[ws.doc.parent], scope = adv && ws.ui.view !== 'pages' ? ui.scope : 'theme', now = ws.preset()
    const keys = Object.entries(ws.setup.tokens).filter(([k, token]) => adv || token.simple || ws.doc.tokens?.[k] !== undefined).map(([k]) => k)
    return `${target(s)}<button class="parent" data-do="open themes"><span class="dots" aria-hidden="true">${['background', 'surface', 'ink', 'accent'].map(k => `<i style="background:${e(ws.token('theme', null, k).value || '#888888')}"></i>`).join('')}</span><span><b>${e(ws.doc.child?.name || parent.name)}</b><small>${e(t('Built on :name. Change', { name: parent.name }))}</small></span></button>
        ${adv && ws.ui.view !== 'pages' ? `<div class="seg" role="group" aria-label="${t('Where it applies')}">${button('set scope theme', t('Whole theme'), pressed(scope === 'theme'))}${button('set scope page', e(ws.pages[ws.ui.page].name), pressed(scope === 'page'))}</div>` : ''}
        ${parent.dark && scope === 'theme' ? `<div class="seg" role="group" aria-label="${t('Appearance')}">${button('ui night false', `${t('Light')}`, pressed(!ws.ui.night))}${button('ui night true', `${t('Dark')}`, pressed(ws.ui.night))}</div>` : ''}
        ${scope === 'theme' ? `<div class="chips" role="group" aria-label="${t('Finished styles')}">${Object.entries(ws.setup.presets).map(([k, one]) => button(`preset ${k}`, e(one.name), pressed(now === k))).join('')}</div>` : ''}${tokenFields(s, scope, null, keys)}`
}

const menu = s => `<p class="hint">${e(t('For :screen. Each kind of screen has its own, the links are the same.', { screen: screenName(s.ws.screen).toLowerCase() }))}</p>${menuPresets(s)}<h3>${t('Links')}</h3>${menuList(s)}`
export const bodies = { story, design, nav: menu, motion: motionStudio, css: cssEditor }

export function lens(s) {
    const { ws, ui } = s, row = ws.ui.view === 'pages' ? null : ws.locate(ws.ui.selected), open = `class="lens${ui.sheet ? ' up' : ''}" data-key="lens" aria-label="${t('Tools')}"`
    const done = `<button class="b shut" data-do="set sheet false">${t('Done')}</button>`
    if (!row) {
        const list = Object.entries(lenses).filter(([k]) => k !== 'css' || ws.ui.mode === 'advanced')
        const now = list.some(([k]) => k === ui.lens) ? ui.lens : 'design'
        return `<aside ${open}>${done}<div class="tabs" role="group" aria-label="${t('Tools')}">${list.map(([k, x]) => button(`lens ${k}`, `${I(x[1], 18)}<span>${t(x[0])}</span>`, pressed(now === k))).join('')}</div><div class="lb" data-key="l-${now}"><h2>${now === 'story' ? e(t(':name customer', { name: t(stages[ws.ui.stage]) })) : t(lenses[now][0])}</h2>${now === 'css' && s.drawer() ? `<p class="hint">${t('The editor is open under the page.')}</p>` : bodies[now](s)}</div></aside>`
    }
    const { node } = row, list = groups(s, node), now = list.find(one => one.id === ui.group) || list[0], up = ws.locate(row.parent), area = ws.pages[row.page].layout.find(one => one.region === row.region)
    return `<aside ${open}>${done}<div class="lb" data-key="l-${node.id}-${now.id}"><div class="lh"><div>${up ? `<button class="over" data-do="sel ${up.node.id}">${I('up', 13)}${e(ws.nameOf(up.node))}</button>` : `<span class="over">${e(row.shared ? t('Reusable: :name', { name: ws.doc.shared[row.shared].name }) : area?.name)}</span>`}<h2>${e(ws.nameOf(node))}</h2></div><button class="ib" data-do="sel " aria-label="${t('Let go of this part')}">${I('close', 17)}</button></div>
        ${row.shared ? warn(e(t('Changes show on: :pages', { pages: ws.uses(row.shared).map(page => ws.pages[page].name).join(', ') })), 'share') : ''}${node.locked || row.locked ? `${warn(t('This part is locked.'), 'lock')}${node.locked ? button(`lock ${node.id}`, t('Unlock'), 'class="b"') : ''}` : ''}${target(s)}
        <div class="chips parts" role="group" aria-label="${t('Settings')}">${list.map(one => button(`group ${one.id}`, t(tabs[one.id][0]), pressed(one.id === now.id))).join('')}</div><h3>${e(now.name)}</h3><fieldset ${node.locked || row.locked ? 'disabled' : ''}>${now.html}</fieldset></div></aside>`
}

/** Stands on the chosen part, over the page. */
export function caps(s) {
    const { ws, ui } = s, row = ws.locate(ws.ui.selected)
    if (!row) return ''
    const { node } = row, id = node.id, list = groups(s, node), now = (list.find(one => one.id === ui.group) || list[0]).id
    const line = (act, mark, text, key = '') => `<button data-do="${act} ${id}">${I(mark, 16)}<span>${t(text)}</span><kbd>${key}</kbd></button>`
    return `<button class="ib grip" data-drag="move ${id}" data-do="open move ${id}" aria-label="${t('Move: drag, or press for a list')}">${I('drag', 17)}</button>${list.map(one => `<button class="t" data-do="group ${one.id}" ${pressed(one.id === now)} aria-label="${e(one.name)}" title="${e(one.name)}">${I(tabs[one.id][1], 17)}<span>${t(tabs[one.id][0])}</span></button>`).join('')}
        <details class="pop"><summary class="ib" aria-label="${t('More')}">${I('more', 17)}</summary><div class="menu">${line('up', 'up', 'Move up', 'Alt ↑')}${line('down', 'down', 'Move down', 'Alt ↓')}${line('open move', 'move', 'Move to…', 'M')}${line('dup', 'copy', 'Duplicate', 'Ctrl D')}${line('hide', node.hidden ? 'eye' : 'eyeoff', node.hidden ? 'Show' : 'Hide', 'H')}${line('lock', 'lock', node.locked ? 'Unlock' : 'Lock')}${
            node.type === 'core.shared' ? line('detach', 'share', 'Make independent') : line('open reuse', 'share', 'Save for reuse') + line('reset', 'undo', 'Reset settings')}${line('del', 'trash', 'Remove', 'Del')}</div></details>`
}

// The wall: outlines from the draft itself. A real preview is fetched for one page at a time.

const tall = { 'core.hero': 58, 'shop.plans': 46, 'shop.subscriptions': 42, 'media.continue': 42, 'media.added': 42, 'shop.invoices': 38, 'stats.minutes': 34 }
function bone(ws, node) {
    const real = ws.real(node)
    if (!real || ws.unseen(node)) return ''
    return ws.widget(real).children && real.children?.length ? `<span class="bx" style="--n:${real.type === 'core.section' ? 1 : Number(ws.prop(real, { id: 'columns', default: 2 })) || 1}">${real.children.map(child => bone(ws, child)).join('')}</span>`
        : `<span class="bn" style="--h:${tall[real.type] || 24}">${I(iconOf(real.type), 12)}<i>${e(ws.nameOf(node))}</i></span>`
}

function outline(ws, key) {
    const color = name => e(ws.token('theme', null, name).value || '#888888')
    return `<span class="sketch nav-${ws.menuOn().shape}" style="${['background', 'surface', 'ink', 'muted', 'line', 'accent'].map(name => `--k-${name}:${color(name)}`).join(';')}" aria-hidden="true"><span class="sm"></span><span class="sb">${ws.pages[key].layout.map(area => area.slot
        ? `<span class="bn fx">${I('lock', 12)}<i>${e(area.label)}</i></span>` : (ws.doc.pages[key]?.regions[area.region] || []).map(node => bone(ws, node)).join('')).join('')}</span></span>`
}

export function wall(s) {
    const { ws, ui } = s, tile = ([key, page]) => {
        const comes = ws.reaches(key, ws.ui.stage), count = ws.count(key, ws.ui.stage), lack = page.needs && !ws.setup.capabilities[page.needs]?.has
        const note = lack ? t('Needs :what. :how', { what: ws.setup.capabilities[page.needs].name, how: '' }) : comes ? ui.missed === key ? t('Preview not available') : t(count === 1 ? ':count part' : ':count parts', { count }) : t('They do not come here')
        return `<li class="${comes ? '' : 'far'}" data-key="w-${key}"><button data-tile="${key}" data-do="enter ${key}" ${key === ws.ui.page ? 'class="last"' : ''}><span class="shot">${outline(ws, key)}<span class="peek" data-key="peek-${key}" data-own></span></span><span class="mt"><b>${e(page.name)}</b><small>${e(note)}</small></span></button></li>`
    }
    return `<div class="wall" data-key="wall">${[['before', 'Before they buy'], ['customer', 'As a customer']].map(([group, name]) => `<section><h2>${t(name)}</h2><ol class="d-${ws.screen}">${Object.entries(ws.pages).filter(([, page]) => page.group === group).map(tile).join('')}</ol></section>`).join('')}</div>`
}

// The strip

export const cellName = (ws, node, stage) => t(':name for :who', { name: ws.nameOf(node), who: t(stages[stage]) })
function cells(ws, node, locked) {
    const { all, now } = ws.who(node)
    return Object.keys(stages).map(stage => !all.includes(stage) ? `<span class="cell no" title="${t(ws.reaches(ws.ui.page, stage) ? 'Guests are not signed in' : 'They do not come here')}"></span>`
        : `<button class="cell st-${stage}" ${locked ? `aria-disabled="true" title="${t('Unlock this part first')}"` : `data-paint="${node.id} ${stage}" data-do="when ${node.id} stages ${stage}"`} ${pressed(now.includes(stage))} aria-label="${e(cellName(ws, node, stage))}"></button>`).join('')
}

export function strip(s) {
    const { ws } = s, { ui } = ws, page = ui.view !== 'pages'
    const rows = page ? ws.entries().filter(({ node, depth }) => node.when?.stages || node.id === ui.selected || (ui.mode === 'advanced' && depth === 1)) : []
    return `<div class="line-h"><div class="cap"><b>${e(page ? ws.pages[ui.page].name : t('Parts they see'))}</b><small>${t(page ? 'Paint who sees each part' : 'Choose a square to go there')}</small></div>${Object.entries(stages).map(([k, n]) => `<button class="stop st-${k}" data-do="ui stage ${k}" ${pressed(ui.stage === k)} title="${t(about[k])}"><i></i><b>${t(n)}</b><small>${t(about[k])}</small></button>`).join('')}</div>
        <div class="tracks">${page ? rows.map(({ node, locked }) => `<div class="track${node.id === ui.selected ? ' on' : ''}" data-key="t-${node.id}"><button class="tn" data-do="sel ${node.id}">${e(ws.nameOf(node))}</button>${cells(ws, node, locked || node.locked)}</div>`).join('') || `<p class="hint">${t('Every part here is for everyone. Choose a part to give it to some of them only.')}</p>`
        : Object.entries(ws.pages).map(([key, one]) => `<div class="track" data-key="t-${key}"><button class="tn" data-do="enter ${key}">${e(one.name)}</button>${Object.entries(stages).map(([k, n]) => ws.reaches(key, k) ? `<button class="cell num st-${k}" data-do="enter ${key} ${k}" aria-label="${e(t(':page as :who: :count parts', { page: one.name, who: t(n), count: ws.count(key, k) }))}">${ws.count(key, k)}</button>` : `<span class="cell no" title="${t('They do not come here')}"></span>`).join('')}</div>`).join('')}</div>`
}

export function cards(s) {
    const { ws, ui } = s, words = ui.query.toLowerCase(), found = {}
    for (const [type, one] of Object.entries(ws.widgets)) {
        if (!one.system && `${one.name} ${one.help} ${one.category} ${one.by}`.toLowerCase().includes(words)) (found[one.category] ??= []).push([type, one])
    }
    const mine = Object.entries(ws.doc.shared || {}).filter(([, part]) => part.name.toLowerCase().includes(words))
    return (mine.length ? `<section data-key="c-yours"><h3>${t('Yours')}</h3><div class="cards">${mine.map(([ref, part]) => `<button class="wc" data-key="w-${ref}" data-do="addShared ${ref}" data-drag="shared ${ref}"><span class="pic">${I('share', 22)}</span><b>${e(part.name)}</b><small>${e(t('On :count pages', { count: ws.uses(ref).length }))}</small></button>`).join('')}</div></section>` : '')
        + (Object.entries(found).map(([category, list]) => `<section data-key="c-${e(category)}"><h3>${e(category)}</h3><div class="cards">${list.map(([type, one]) => {
            const lack = ws.lacks(type), need = lack && ws.setup.capabilities[lack]
            return `<button class="wc${lack ? ' off' : ''}" data-key="w-${type}" ${lack ? 'aria-disabled="true"' : `data-do="add ${type}" data-drag="new ${type}"`} title="${e(lack ? t('Needs :what. :how', { what: need.name, how: need.fix || '' }) : one.help)}"><span class="pic" data-thumb="${type}|${one.variants[0]}">${I(iconOf(type), 22)}</span><b>${e(one.name)}</b><small>${lack ? `${I('lock', 12)}${e(t('Needs :what. :how', { what: need.name, how: '' }))}` : e(one.help)}</small></button>`
        }).join('')}</div></section>`).join('') || (mine.length ? '' : `<p class="none">${e(t('Nothing matches “:word”. Try a word such as invoice, picture or time.', { word: ui.query }))}</p>`))
}

const shelf = s => `<div class="shelf-h"><input type="search" data-in="set query" aria-label="${t('Search widgets')}" placeholder="${t('Search widgets')}" value="${e(s.ui.query)}"><p class="hint">${t('Drag one up into the page, or press it to place it after the chosen part.')}</p></div><div class="shelfrow" data-thumbs="shelf">${cards(s)}<div class="thumbs" data-key="thumbs" data-own></div></div>`

export function low(s) {
    const { ws, ui } = s, page = ws.ui.view !== 'pages', open = s.low(), body = { story: strip, widgets: shelf, css: one => cssEditor(one) }
    const tab = (k, mark, name) => button(`low ${k}`, `${I(mark, 16)}${t(name)}`, pressed(open === k))
    return `<section class="low${open ? ' open' : ''}" data-key="low" aria-label="${t({ widgets: 'Widgets', css: 'CSS' }[open] || 'Storyline')}"><div class="lt">${tab('story', 'user', 'Storyline')}${page ? tab('widgets', 'plus', 'Widgets') : ''}${page && ws.ui.mode === 'advanced' ? tab('css', 'code', 'CSS') : ''}<span class="live">${e(s.liveLine())}</span>${s.saved()}<span class="sp"></span>
        ${button('open history', t('History'), 'class="x"')}${page ? button('full', t('Full screen'), 'class="x"') : ''}${button('open keys', t('Keys'), 'class="x"')}${button('appearance', t(ui.look === 'light' ? 'Dark editor' : 'Light editor'), 'class="x"')}<button class="only" data-do="set sheet true">${I('brush', 16)}${t('Tools')}</button></div>${
        open ? `<div class="lc" data-key="lc-${open}">${body[open](s)}</div>` : ''}</section>`
}

export const grip = (s, name, label, axis) => `<div class="hold ${name}" data-key="hold-${name}" data-hold="${name}" role="separator" tabindex="0" aria-orientation="${axis}" aria-label="${t(label)}" aria-valuemin="${s.limits[name][0]}" aria-valuemax="${s.limits[name][1]}" aria-valuenow="${s.sizes[name]}"></div>`

export function screen(s) {
    const { ws, ui } = s, page = ws.ui.view !== 'pages'
    if (ui.full) return `<div class="fullbar" data-key="fullbar">${deviceSwitch(s)}<div class="seg" role="group" aria-label="${t('Which one')}">${button('set live false', t('Draft'), pressed(!ui.live))}${button('set live true', t('Live'), pressed(ui.live))}</div><div class="chips">${Object.entries(stages).map(([k, n]) => button(`ui stage ${k}`, t(n), pressed(ws.ui.stage === k))).join('')}</div>${button('full', `${I('close', 14)}${t('Back to the editor')}`, 'class="b"')}</div>${middle(s)}`
    return `${top(s)}<div class="work${page ? ' page' : ''}${ui.spine ? ' wide' : ''}" data-key="work">${page ? spine(s) + (ui.spine ? grip(s, 'spine', 'Width of the parts', 'vertical') : '') + middle(s) : wall(s)}${grip(s, 'tools', 'Width of the tools', 'vertical')}${lens(s)}</div>${s.low() ? grip(s, 'strip', 'Height of the strip', 'horizontal') : ''}${low(s)}`
}

const middle = s => `<main class="mid" data-key="mid"><div class="canvas" id="canvas" data-key="canvas" tabindex="0" role="application" aria-label="${t('Page. Arrow keys choose a part, Alt and arrows move it.')}"><div class="run" data-key="run" data-free><div class="sheet" data-key="sheet" data-free data-own></div></div></div>
    <div class="veil" aria-hidden="true"><div id="hov" data-free hidden></div><div id="sel" data-free hidden></div></div><div class="caps" id="caps" data-free hidden>${s.ui.full ? '' : caps(s)}</div><p class="note" id="note" role="status" ${s.ui.note ? '' : 'hidden'}>${e(s.ui.note)}</p></main>`
export { phrase }
