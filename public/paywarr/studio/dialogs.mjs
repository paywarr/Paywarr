// What opens over the editor: publishing, history, two people at once, themes, and the lists you search in.
import { esc as e, icon as I, t } from './dom.mjs'
import { stages } from './workspace.mjs'
import { about, bodies, ideas, phrase } from './panels.mjs'
import { iconOf, pressed, target, tokenFields, warn } from './fields.mjs'

const shell = (s, title, body, foot = '', cls = '') => `<dialog id="dlg" data-key="dlg-${s.ui.dialog[0]}" class="${cls}" aria-labelledby="dlg-t"><header><h2 id="dlg-t">${e(title)}</h2><button class="ib" data-do="close" aria-label="${t('Close')}">${I('close')}</button></header><div class="body">${body}</div>${foot ? `<footer>${foot}</footer>` : ''}</dialog>`
const b = (act, text, main = '', off = false) => `<button class="b ${main}" ${off ? 'aria-disabled="true"' : `data-do="${act}"`}>${text}</button>`
const differences = rows => rows.length ? `<ul class="diff">${rows.map(row => `<li class="${row.kind}"><b>${e(row.where)}</b><span>${e(row.text)}</span></li>`).join('')}</ul>` : `<p class="hint">${t('No difference.')}</p>`
const when = at => at ? new Date(at * 1000).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : ''

/** The name of a unit two people changed (workspace.mjs, units). */
function unit({ ws, ui }, path) {
    const [kind, key, inner, last] = path, { tokens, pages, menus } = ws.setup
    if (kind === 'tokens') return tokens[key].name
    if (kind === 'at') return `${tokens[last].name} (${t({ tablet: 'tablet', mobile: 'phone', dark: 'dark' }[key])})`
    if (kind === 'pages') return pages[key]?.name || key
    if (kind === 'shared' || kind === 'templates') return (ws.doc[kind]?.[key] || ui.theirs?.[kind]?.[key])?.name || t('Reusable part')
    if (kind === 'css') return `CSS, ${key === 'global' ? t('Everywhere').toLowerCase() : pages[inner]?.name || t('A part').toLowerCase()}`
    return t({ parent: 'Built on', motion: 'Movement', season: 'Season', child: 'Name', navigation: key === 'preset' ? 'Kind of menu' : 'Links in the menu' }[kind] || kind) + (menus && inner ? ` (${t({ desktop: 'desktop', tablet: 'tablet', mobile: 'phone' }[inner] || inner)})` : '')
}

const steps = { look: ['Give the shop its look', 'brush'], menu: ['Choose the menu', 'nav'], pages: ['Change a page', 'page'], motion: ['Movement and seasons', 'motion'], publish: ['Show it to customers', 'share'] }

export const dialogs = {
    exit: s => shell(s, t('Exit Editor'), `<p>${t('Return to Eclipse. Your last saved draft stays available.')}</p>${s.saved(false)}`,
        b('close', t('Continue editing'), '', s.ui.exiting) + b('exit discard', t('Discard unsaved changes & exit'), '', s.ui.exiting) + b('exit save', t('Save draft & exit'), 'main', s.ui.exiting)),
    publish: s => {
        const { ws, ui } = s, changes = s.changes(), stop = ui.problems.length, may = ws.setup.may.publish, elsewhere = ws.doc.child || !ws.setup.active
        return shell(s, t('Publish'), `${may ? '' : warn(t('Your role can edit and save. Ask an owner to publish.'), 'lock')}${stop ? `<h3>${t('Put this right first')}</h3><ul class="probs">${ui.problems.map((one, i) => `<li>${I('warn', 15)}<span>${one.kind === 'css' && one.line ? `CSS, ${e(t('Line :line', { line: one.line })).toLowerCase()}: ` : ''}${e(one.text)}</span><button data-do="problem ${i}">${t('Show')}</button></li>`).join('')}</ul>` : ''}${ui.away ? `<p class="hint">${e(t('Parts from an extension that is off: :count. Customers do not see them.', { count: ui.away }))}</p>` : ''}
            ${ws.doc.child ? `<p>${e(t('“:name” becomes what customers see. The theme they see now stays in the history.', { name: ws.doc.child.name }))}</p>` : ''}<h3>${t('What customers will notice')}</h3>${differences(changes)}<div class="f"><label for="pn">${t('Note for the history')}</label><input id="pn" data-in="set words" value="${e(ui.words)}" maxlength="120" placeholder="${t('For example: new prices on the front page')}"></div>`,
        b('open compare', t('See it first')) + b('publish', changes.length || elsewhere ? t('Publish') : t('Nothing to publish'), 'main', !may || stop || !(changes.length || elsewhere)))
    },
    compare: s => shell(s, t('Before and after'), `<div class="split"><figure><figcaption>${t('Live now')}</figcaption><div class="scale" data-key="was" data-compare="live" data-own></div></figure><figure><figcaption>${t('Your draft')}</figcaption><div class="scale" data-key="now" data-compare="draft" data-own></div></figure></div>`, b('open publish', t('Back to publish')), 'wide'),
    history: (s, number) => {
        const { ws, ui } = s, list = ui.versions
        if (!list) return shell(s, t('History'), `<p class="none" role="status">${e(ui.failed || t('Loading…'))}</p>`, '', 'wide')
        if (!list.length) return shell(s, t('History'), `<p class="none">${t('Nothing has been published from Studio yet.')}</p>`)
        const now = list.find(one => one.number === number) || list[0], before = list[list.indexOf(now) + 1]
        return shell(s, t('History'), `<div class="hist"><ol>${list.map((one, i) => `<li><button data-do="open history ${one.number}" ${pressed(one === now)}><b>${e(t('Version :number', { number: Number(one.number) }))}${i || ws.doc.child ? '' : ` <em>${t('Live')}</em>`}</b><span>${e(one.note)}</span><small>${e([one.by, when(one.at)].filter(Boolean).join(', '))}</small></button></li>`).join('')}</ol><div>
            ${now.document ? `<h3>${t('What changed in it')}</h3>${before?.document ? differences(ws.diff(before.document, now.document)) : `<p class="hint">${t('There is nothing older to compare with.')}</p>`}<h3>${t('Compared with your draft')}</h3>${differences(ws.diff(now.document, ws.doc))}` : `<p class="hint">${t('This version can no longer be read.')}</p>`}</div></div>`,
        `<span class="hint">${t('Bringing a version back only changes your draft.')}</span>${b(`restore ${now.number}`, e(t('Bring version :number back', { number: Number(now.number) })), 'main', !ws.setup.may.restore || !now.document)}`, 'wide')
    },
    conflict: s => {
        const rows = s.ui.clash, pick = (row, mine) => `<label><input type="radio" name="k-${e(row.key)}" data-in="keep ${mine ? 1 : 0}" value="${e(row.key)}" ${row.keep === mine ? 'checked' : ''}>${t(mine ? 'Yours' : 'Theirs')}</label>`
        return shell(s, t('Someone else changed this while you worked'), `<p>${t('Nothing is lost. Choose where you both changed the same; the rest fits together.')}</p><div class="tablebox"><table><thead><tr><th>${t('Part of the theme')}</th><th>${t('You')}</th><th>${t('They')}</th><th>${t('Result')}</th></tr></thead><tbody>${rows.map(row => `<tr><td>${e(unit(s, row.path))}</td><td>${row.mine ? t('Changed') : ''}</td><td>${row.theirs ? t('Changed') : ''}</td><td>${row.mine && row.theirs ? pick(row, true) + pick(row, false) : t(row.mine ? 'Yours' : 'Theirs')}</td></tr>`).join('')}</tbody></table></div>`,
            b('theirs', t('Use only theirs')) + b('merge', t('Put them together'), 'main'), 'wide')
    },
    themes: s => {
        const { ws, ui } = s, { parents, copies, design, designs } = ws.setup, now = ws.doc.child?.id, base = ws.doc.child
        const row = (name, note, href, id = '') => `<li class="line"><span><b>${e(name)}</b><small>${e(note)}</small></span>${href ? `<a class="b" href="${e(href)}">${t('Open')}</a>` : `<small>${t('Open now')}</small>`}${id && id !== now ? `<button class="ib" data-do="deleteCopy ${id}" aria-label="${e(t(ui.sure === id ? 'Press again to delete :name' : 'Delete :name', { name }))}" title="${t(ui.sure === id ? 'Press again to delete' : 'Delete')}">${ui.sure === id ? t('Delete?') : I('trash', 16)}</button>` : ''}</li>`
        return shell(s, t('Theme'), `${base ? `<div class="f"><label for="tn">${t('Name of this theme')}</label><input id="tn" data-in="name" value="${e(base.name)}" maxlength="80"></div>` : ''}
            <h3>${t('Built on')}</h3><div class="themes">${Object.entries(parents).map(([k, one]) => `<button data-key="p-${k}" data-do="parent ${k}" ${pressed(ws.doc.parent === k)}><span class="dots" aria-hidden="true">${['background', 'surface', 'ink', 'accent'].map(c => `<i style="background:${e(one.base[c] || '#888888')}"></i>`).join('')}</span><b>${e(one.name)}</b></button>`).join('')}</div>
            <p class="hint">${e(t('What you have not changed follows :name, also when Paywarr improves it. Your own values and parts are kept when you change it.', { name: parents[ws.doc.parent].name }))}${base ? '' : ` ${t('Choosing another one here makes a copy, so this theme stays as it is.')}`}</p>
            <h3>${t('Copies')}</h3><p class="hint">${t('A copy has a draft of its own. Customers see it when you publish it.')}</p><ul>${Object.entries(copies).map(([id, name]) => row(name, '', id === now ? '' : s.address({ copy: id }), id)).join('')}${now && !copies[now] ? row(base.name, t('Not saved yet'), '') : ''}</ul>
            <form class="f" data-form="copy"><label for="cn">${t('Copy this theme')}</label><div class="join"><input id="cn" name="name" maxlength="80" required value="${e((base?.name || parents[ws.doc.parent].name) + ' ' + t('copy'))}"><button class="b">${I('copy', 14)}${t('Make a copy')}</button></div></form>
            <h3>${t('Themes of the shop')}</h3><ul>${Object.entries(designs).map(([k, name]) => row(name, k === design && ws.setup.active ? t('What customers see') : '', k === design && !now ? '' : s.address({ design: k }))).join('')}</ul>`,
        b('open import', t('Import'), '', !ws.setup.may.import) + b('export', t('Export')) + (now ? '' : b('discard', t(ui.sure === 'draft' ? 'Press again to drop the draft' : 'Go back to what is live'), '', !s.changes().length)), 'wide')
    },
    import: s => shell(s, t('Import a theme'), `<p>${t('The file is read and checked first. It becomes a copy of its own; nothing you have is replaced.')}</p>${s.ui.failed ? warn(e(s.ui.failed)) : ''}<label class="b file">${t('Choose a file')}<input type="file" accept="application/json,.json" data-in="file"></label>`),
    details: (s, id, key) => {
        const { ws, ui } = s, words = ui.detail.toLowerCase(), found = {}
        for (const [k, one] of Object.entries(ws.setup.details)) if (`${one.name} ${one.help || ''} ${one.group}`.toLowerCase().includes(words)) (found[one.group] ??= []).push([k, one])
        return shell(s, t('Insert customer detail'), `<input type="search" data-in="set detail" autofocus aria-label="${t('Search details')}" placeholder="${t('Search, for example renewal')}" value="${e(ui.detail)}">${Object.entries(found).map(([group, list]) => `<h3>${e(group)}</h3><ul class="vars">${list.map(([k, one]) => {
            const need = one.needs && ws.setup.capabilities[one.needs], lack = need && !need.has, formats = Object.entries(one.formats || {})
            return `<li data-key="d-${k}"><form data-form="detail ${id} ${key} ${k}"><div><b>${e(one.name)}</b><small>${e(lack ? t('Needs :what. :how', { what: need.name, how: need.fix || '' }) : one.help || '')}</small></div>${formats.length > 1 ? `<label>${t('Written as')}<select name="format">${formats.map(([f, n]) => `<option value="${e(f)}">${e(typeof n === 'string' ? n : phrase(f))}</option>`).join('')}</select></label>` : ''}<label>${t('If it is missing')}<input name="missing" maxlength="80" value="${e(one.fallback || '')}"></label><button class="b" ${lack ? 'disabled' : ''}>${t('Insert')}</button></form></li>`
        }).join('')}</ul>`).join('') || `<p class="none">${t('No detail matches.')}</p>`}`, '', 'wide')
    },
    move: (s, id) => {
        const { ws } = s, row = ws.locate(id)
        return row ? shell(s, t('Move :name', { name: ws.nameOf(row.node) }), `<p class="hint">${t('Choose where it goes. It is placed last there; use Alt and the arrows for the exact place.')}</p><ul class="places">${ws.places({ id }).map(one => `<li><button ${one.why ? 'aria-disabled="true"' : `data-do="place ${id} ${one.parent}"`} style="--d:${one.depth}">${I(one.fixed ? 'lock' : one.depth ? 'columns' : 'page', 15)}<span>${e(one.name)}${one.parent === row.parent ? ` (${t('here now')})` : ''}</span>${one.why ? `<small>${e(t(one.why))}</small>` : ''}</button></li>`).join('')}</ul>`) : ''
    },
    reuse: (s, id) => shell(s, t('Save for reuse'), `<p>${t('Use it on several pages. Change it once, and it changes everywhere.')}</p><form class="f" id="rf" data-form="reuse ${id}"><label for="rn">${t('Name')}</label><input id="rn" name="name" autofocus required maxlength="80" placeholder="${t('For example: Winter offer')}"></form>`, `<button class="b main" form="rf">${t('Save')}</button>`),
    templates: s => {
        const { ws } = s, line = (kind, k, one, use) => `<li class="line"><b>${e(one.name)}</b>${use}<button class="ib" data-do="forget ${kind} ${k}" aria-label="${e(t('Remove :name', { name: one.name }))}">${I('trash', 15)}</button></li>`
        return shell(s, t('Templates and reusable parts'), `<form class="f" data-form="template"><label for="xn">${e(t('Save the parts of :page as a template', { page: ws.pages[ws.ui.page].name }))}</label><div class="join"><input id="xn" name="name" required maxlength="80" placeholder="${t('Name')}"><button class="b">${t('Save')}</button></div></form>
            <h3>${t('Page templates')}</h3><ul>${Object.entries(ws.doc.templates || {}).map(([k, one]) => line('templates', k, one, b(`useTemplate ${k}`, t('Use on this page')))).join('') || `<li class="hint">${t('None yet.')}</li>`}</ul><p class="hint">${t('Parts that this page cannot hold are left out.')}</p>
            <h3>${t('Reusable parts')}</h3><ul>${Object.entries(ws.doc.shared || {}).map(([k, one]) => line('shared', k, one, `<small>${e(t('On :count pages', { count: ws.uses(k).length }))}</small>${b(`addShared ${k}`, t('Use on this page'))}`)).join('') || `<li class="hint">${t('None yet. Choose a part, then More, then Save for reuse.')}</li>`}</ul>`)
    },
    guide: (s, step) => {
        const { ws, ui } = s, now = steps[step] ? step : '', keys = Object.keys(steps), after = keys[keys.indexOf(now) + 1]
        const done = { look: ws.setup.parents[ws.doc.parent].name, menu: ws.setup.menus[ws.menuOn().preset].name, pages: '', motion: t({ full: 'Full', calm: 'Calm', off: 'Off' }[ws.doc.motion || 'full']), publish: s.liveLine() }
        const body = {
            '': () => `<p>${t('Five things make a shop yours. Take them in any order, and leave whenever you like: everything is kept in your draft, and customers see nothing until you publish.')}</p><div class="goals">${keys.map(k => `<button data-do="open guide ${k}">${I(steps[k][1], 20)}<b>${t(steps[k][0])}</b><small>${e(done[k])}</small></button>`).join('')}</div><h3>${t('Ready-made ideas')}</h3><div class="two">${ideas(s, '')}</div>`,
            look: () => `<h3>${t('Which design is closest?')}</h3><p class="hint">${e(t('Now: :name', { name: done.look }))}</p>${b('open themes', t('See the designs'))}<h3>${t('A finished style, or your own')}</h3><div class="chips">${Object.entries(ws.setup.presets).map(([k, one]) => `<button data-do="preset ${k}" ${pressed(ws.preset() === k)}>${e(one.name)}</button>`).join('')}</div>${target(s)}<div class="two">${tokenFields(s, 'theme', null, ['accent', 'background', 'scale', 'radius', 'space'])}</div>`,
            menu: () => bodies.nav(s),
            pages: () => `<p class="hint">${t('Choose a page to work on. Then drag widgets in from below.')}</p><div class="goals">${Object.entries(ws.pages).map(([k, one]) => `<button data-do="enter ${k}">${I('page', 20)}<b>${e(one.name)}</b><small>${e(t({ all: 'Everyone', guest: 'Guests', signed: 'Signed-in customers' }[one.audience]))}</small></button>`).join('')}</div>`,
            motion: () => bodies.motion(s),
            publish: () => `<p>${e(s.liveLine())}</p>${differences(s.changes())}${b('open publish', t('Go to publish'), 'main')}`,
        }[now]()
        return shell(s, now ? t(steps[now][0]) : t('What would you like to do?'), body, now ? b('open guide', t('Overview')) + (after ? b(`open guide ${after}`, e(t('Next: :what', { what: t(steps[after][0]).toLowerCase() })), 'main') : '') : b('close', t('Look around on my own')), now === 'look' || !now ? 'wide side' : 'side')
    },
    find: s => {
        const { ui } = s
        s.found = search(s, ui.find)
        return shell(s, t('Find'), `<input type="search" autofocus role="combobox" aria-expanded="true" aria-controls="hits" aria-activedescendant="hit${ui.hit}" data-in="find" aria-label="${t('Find a page, a part or an action')}" placeholder="${t('Find a page, a part, a setting or an action')}" value="${e(ui.find)}"><ul id="hits" role="listbox" class="hits">${s.found.map((one, i) => `<li id="hit${i}" role="option" aria-selected="${i === ui.hit}"><button tabindex="-1" data-do="run ${i}">${I(one.icon, 16)}<span>${e(one.name)}</span><small>${e(one.kind)}</small></button></li>`).join('') || `<li class="none">${t('Nothing found.')}</li>`}</ul>`, '', 'find')
    },
    keys: s => shell(s, t('Keys'), `<dl class="keys">${[['Ctrl K', 'Find anything'], ['↑ ↓', 'Next part, when the page has focus'], ['Alt ↑ ↓', 'Move the part'], ['Alt → ←', 'Into the container beside it, or out'], ['M', 'Move to…'], ['Ctrl D', 'Duplicate'], ['H', 'Hide or show'], ['Del', 'Remove'], ['Ctrl Z', 'Undo'], ['Ctrl Shift Z', 'Redo'], ['Ctrl S', 'Save now'], ['F', 'Full screen'], ['Esc', 'Let go, or close']].map(([k, n]) => `<dt><kbd>${k}</kbd></dt><dd>${t(n)}</dd>`).join('')}</dl><p class="hint">${t('Single letters work while the page has focus.')}</p>`),
    broken: s => shell(s, t('This draft cannot be opened'), `<p>${t('It was written by another version or has been damaged. What customers see is not touched.')}</p><p>${t('Download it first if you want to keep it. Then start again from what is live.')}</p>`, b('raw', t('Download the draft')) + b('fresh', t('Start from live'), 'main')),
}

function search(s, query) {
    const { ws } = s, all = [], add = (name, kind, icon, act, words = '') => all.push({ name, kind, icon, act, words })
    for (const [k, page] of Object.entries(ws.pages)) add(page.name, t('Page'), 'page', `go ${k}`)
    for (const [k, page] of Object.entries(ws.pages)) for (const { node } of ws.entries(k)) add(ws.nameOf(node), t(':type on :page', { type: ws.widget(node)?.name || '', page: page.name }), iconOf(node.type), `sel ${node.id}`)
    for (const [k, one] of Object.entries(ws.widgets)) if (!one.system && !ws.lacks(k)) add(t('Add :name', { name: one.name.toLowerCase() }), one.category, iconOf(k), `add ${k}`, one.help)
    for (const [k, one] of Object.entries(ws.setup.tokens)) add(one.name, t('Design'), 'brush', `goToken ${k}`, one.group + ' ' + (one.help || ''))
    for (const [k, n] of Object.entries(stages)) add(t('See as: :name', { name: t(n) }), t('Customer'), 'user', `ui stage ${k}`, t(about[k]))
    for (const [name, icon, act] of [['Publish', 'share', 'open publish'], ['History', 'history', 'open history'], ['Change theme', 'brush', 'open themes'], ['Import a theme', 'down', 'open import'], ['Templates and reusable parts', 'page', 'open templates'], ['Guided setup', 'star', 'guide'], ['Undo', 'undo', 'undo'], ['Redo', 'redo', 'redo'], ['Full screen', 'full', 'full'], ['Keys', 'text', 'open keys'], ['Menu', 'nav', 'lens nav'], ['Movement and seasons', 'motion', 'lens motion'], ['Your own CSS', 'code', 'css global']]) add(t(name), t('Action'), icon, act)
    const chosen = ws.locate(ws.ui.selected)
    if (chosen) for (const [name, icon, act] of [['Duplicate :name', 'copy', 'dup'], ['Remove :name', 'trash', 'del'], ['Hide or show :name', 'eye', 'hide'], ['Move :name', 'move', 'open move']]) add(t(name, { name: ws.nameOf(chosen.node) }), t('Chosen part'), icon, `${act} ${chosen.node.id}`)
    const words = query.toLowerCase().split(/\s+/).filter(Boolean), first = one => one.name.toLowerCase().startsWith(query.toLowerCase())
    return all.filter(one => words.every(word => `${one.name} ${one.kind} ${one.words}`.toLowerCase().includes(word))).sort((a, c) => first(c) - first(a)).slice(0, 40)
}

export const dialog = s => s.ui.dialog && dialogs[s.ui.dialog[0]] ? dialogs[s.ui.dialog[0]](s, ...s.ui.dialog.slice(1)) : ''
