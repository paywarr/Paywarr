// The settings: of a part, of the design, of the menu, and the CSS. Each returns HTML; what a control does is in its data-do or data-in, and editor.mjs does it.
import { esc as e, icon as I, t } from './dom.mjs'
import { screens, stages, same } from './workspace.mjs'
import { devices } from './frame.mjs'

const icons = {
    'core.section': 'section', 'core.columns': 'columns', 'core.grid': 'grid', 'core.divider': 'divider', 'core.hero': 'hero', 'core.text': 'text', 'core.image': 'image', 'core.banner': 'banner', 'core.button': 'button', 'core.faq': 'faq', 'core.shared': 'share',
    'shop.plans': 'plans', 'shop.subscriptions': 'subs', 'shop.invoices': 'invoice', 'shop.renewal': 'renewal', 'shop.credit': 'credit', 'media.continue': 'play', 'media.added': 'added', 'media.requests': 'request', 'media.coming': 'calendar',
    'media.libraries': 'layers', 'media.status': 'status', 'stats.minutes': 'stats', 'stats.spend': 'spend',
}
export const iconOf = type => icons[type] || 'section'
export const phrase = key => t(key[0].toUpperCase() + key.slice(1).replace(/[-_]/g, ' '))
export const screenName = screen => t(devices[screen][0])
const pressed = on => `aria-pressed="${!!on}"`
export const fail = (text, id = '') => `<p class="err"${id ? ` id="${id}"` : ''}>${I('warn', 14)}<span>${e(text)}</span></p>`
export const warn = (text, mark = 'warn') => `<p class="warnbox">${I(mark, 16)}<span>${text}</span></p>`

// Design values

const plain = { scale: 100, weight: 650, space: 24, radius: 12, border: 1, shadow: 'soft' }

export function tokenField(s, scope, id, key) {
    const { ws } = s, rule = ws.setup.tokens[key], now = ws.token(scope, id, key), a = `${scope} ${id || '-'} ${key}`, name = `t-${scope}-${key}`
    const show = value => value === undefined ? t('its own') : rule.choices?.[value] || value + (rule.unit || '')
    const value = now.value
    const control = rule.type === 'color'
        ? `<div class="join color"><input type="color" id="${name}" data-in="token ${a}" value="${e(value || '#808080')}"><input data-in="hex ${a}" value="${e(value || '')}" maxlength="7" spellcheck="false" aria-label="${e(t(':name as a code', { name: rule.name }))}"></div>`
        : rule.type === 'range'
            ? `<div class="join range"><input type="range" id="${name}" data-in="token ${a}" min="${rule.min}" max="${rule.max}" step="${rule.step}" value="${value ?? plain[key]}"><output for="${name}">${e(show(value))}</output></div>`
            : `<div class="seg" role="group" aria-label="${e(rule.name)}">${Object.entries(rule.choices).map(([k, n]) => `<button data-do="token ${a} ${k}" ${pressed(k === value)}>${e(n)}</button>`).join('')}</div>`
    const from = now.own
        ? `<p class="from own"><span>${e(t('Set here.'))} ${e(t(':where has :value', { where: now.belowFrom, value: show(now.below) }))}</span><button data-do="untoken ${a}" aria-label="${e(t('Reset :name', { name: rule.name.toLowerCase() }))}">${t('Reset')}</button></p>`
        : `<p class="from"><span>${e(t('From :where', { where: now.from }))}</span></p>`
    return `<div class="f tk" data-key="${name}">${rule.type === 'choice' ? `<span>${e(rule.name)}</span>` : `<label for="${name}">${e(rule.name)}</label>`}${control}${from}</div>`
}

export const tokenFields = (s, scope, id, keys) => {
    let group = ''
    return keys.map(key => {
        const next = s.ws.setup.tokens[key].group, head = keys.length > 8 && next !== group ? `<h3 data-key="g-${scope}-${e(next)}">${e(next)}</h3>` : ''
        group = next
        return head + tokenField(s, scope, id, key)
    }).join('')
}

/** On a tablet or a phone: who else gets the change. Always above the fields. */
export const target = ({ ws }) => ws.screen === 'desktop' ? '' : `<div class="f screens"><span>${t('Changes are for')}</span><div class="seg" role="group" aria-label="${t('Changes are for')}"><button data-do="ui only false" ${pressed(!ws.ui.only)}>${t('All screens')}</button><button data-do="ui only true" ${pressed(ws.ui.only)}>${e(t('Only :screen', { screen: screenName(ws.screen).toLowerCase() }))}</button></div></div>`

// A part

function linkControl(s, a, value, bad, id) {
    const places = s.ws.setup.places, other = bad || (value && !places[value]) || s.ui.linkOpen === a
    return `<select id="${id}" data-in="link ${a}"><option value="" ${!value && !other ? 'selected' : ''}>${t('No link')}</option>${Object.entries(places).map(([k, p]) => `<option value="${k}" ${k === value && !other ? 'selected' : ''}>${e(p.name)}</option>`).join('')}<option value="…" ${other ? 'selected' : ''}>${t('Another address…')}</option></select>${
        other ? `<input data-in="url ${a}" aria-label="${t('Address')}" value="${e(bad?.value ?? (places[value] ? '' : value))}" placeholder="https://help.example.com" ${bad ? `aria-invalid="true" aria-describedby="${id}-e"` : ''}>` : ''}${bad ? fail(bad.why, id + '-e') : ''}`
}

export function propField(s, node, field) {
    const { ws, ui } = s, value = ws.prop(node, field) ?? '', a = `${node.id} ${field.id}`, id = `p-${field.id}`
    let control, label = `for="${id}"`
    if (field.type === 'text') {
        const more = `data-in="prop ${a}" ${field.max ? `maxlength="${field.max}"` : ''} ${field.help ? `aria-describedby="${id}-h"` : ''}`
        control = (field.long ? `<textarea id="${id}" rows="3" ${more}>${e(value)}</textarea>` : `<input id="${id}" ${more} value="${e(value)}">`)
            + (field.details ? `<button class="b var" data-do="open details ${a}">${I('var', 14)}${t('Insert customer detail')}</button>` : '')
    } else if (field.type === 'choice') {
        const list = Object.entries(field.choices || {})
        if (list.length > 4) control = `<select id="${id}" data-in="prop ${a}">${list.map(([k, n]) => `<option value="${e(k)}" ${k === value ? 'selected' : ''}>${e(n)}</option>`).join('')}</select>`
        else {
            label = ''
            control = `<div class="seg" role="group" aria-label="${e(field.name)}">${list.map(([k, n]) => `<button data-do="prop ${a} ${e(k)}" ${pressed(k === value)}>${e(n)}</button>`).join('')}</div>`
        }
    } else if (field.type === 'range') {
        control = `<div class="join step"><button data-do="step ${a} -1" aria-label="${e(t('Fewer: :name', { name: field.name }))}">–</button><output id="${id}">${e(value)}</output><button data-do="step ${a} 1" aria-label="${e(t('More: :name', { name: field.name }))}">+</button></div>`
        label = ''
    } else control = linkControl(s, a, value, ui.bad[a], id)
    const here = field.screen && ws.screen !== 'desktop' ? node.at?.[ws.screen]?.props?.[field.id] !== undefined : null
    return `<div class="f" data-key="${id}-${node.id}">${label ? `<label ${label}>${e(field.name)}</label>` : `<span>${e(field.name)}</span>`}${control}${field.help ? `<p class="hint" id="${id}-h">${e(field.help)}</p>` : ''}${here === null ? '' : `<p class="from${here ? ' own' : ''}"><span>${here ? e(t('Only on :screen', { screen: screenName(ws.screen).toLowerCase() })) : t('As on desktop')}</span></p>`}</div>`
}

export function looks({ ws }, node) {
    const widget = ws.widget(node), now = node.variant || widget.variants[0]
    return `<div class="looks" role="group" aria-label="${t('Look')}" data-thumbs="looks">${widget.variants.map(variant => {
        const only = widget.designs?.[variant], ok = !only || only.includes(ws.doc.parent)
        return `<button class="look" data-key="v-${variant}" ${pressed(now === variant)} ${ok ? `data-do="variant ${node.id} ${variant}"` : 'aria-disabled="true"'}><span class="pic" data-thumb="${node.type}|${variant}">${I(iconOf(node.type), 22)}</span><b>${e(phrase(variant))}${ok ? '' : `<small>${e(t('Only in :names', { names: only.map(key => ws.setup.parents[key]?.name || key).join(', ') || t('designs that have it') }))}</small>`}</b></button>`
    }).join('')}<div class="thumbs" data-key="thumbs" data-own></div></div>`
}

const chips = (list, on, act, off = {}) => `<div class="chips">${list.map(([k, n]) => off[k] ? `<button aria-disabled="true" aria-pressed="false" title="${e(off[k])}">${e(n)}</button>` : `<button data-do="${act} ${k}" ${pressed(on.includes(k))}>${e(n)}</button>`).join('')}</div>`
const stageList = () => Object.entries(stages).map(([k, n]) => [k, t(n)])
const screenList = () => screens.map(k => [k, screenName(k)])

export function who(s, node) {
    const { ws } = s, { all, now } = ws.who(node), when = node.when || {}, adv = ws.ui.mode === 'advanced'
    const pick = (kind, name, choices) => (adv || when[kind]) && Object.keys(choices || {}).length ? `<div class="f"><span>${name}</span>${chips(Object.entries(choices), (when[kind] || []).map(String), `need ${node.id} ${kind}`)}</div>` : ''
    return `<div class="f"><span>${t('Customers who see it')}</span>${chips(stageList(), now, `when ${node.id} stages`, Object.fromEntries(Object.keys(stages).filter(k => !all.includes(k)).map(k => [k, t(ws.reaches(ws.ui.page, k) ? 'Guests are not signed in' : 'They do not come here')])))}</div>
        <div class="f"><span>${t('Screens')}</span>${chips(screenList(), when.devices || screens, `when ${node.id} devices`)}</div>
        ${pick('products', t('Only with one of these products'), ws.setup.catalog?.products)}${pick('categories', t('Only with a product from'), ws.setup.catalog?.categories)}
        ${pick('needs', t('Only when the shop has'), Object.fromEntries(Object.entries(ws.setup.capabilities || {}).map(([k, c]) => [k, c.name])))}
        <p class="hint">${t('This decides what is drawn. What a customer may do is always checked by the server.')}</p>`
}

export function movement(s, node) {
    const { ws } = s, real = ws.real(node), can = Object.entries(ws.setup.effects).filter(([, x]) => !x.kinds || x.kinds.includes(real?.type))
    const level = ws.doc.motion || 'full'
    return `<div class="seg wrap" role="group" aria-label="${t('Movement')}">${can.map(([k, x]) => `<button data-do="effect ${node.id} ${k}" ${pressed((node.effect || 'none') === k)} title="${e(x.help)}">${e(x.name)}</button>`).join('')}</div>
        <p class="hint">${s.still.matches ? t('Your own device asks for less motion, so it stands still here.') : t({ full: 'Plays when the part comes into view.', calm: 'The theme is calm, so this becomes a short fade.', off: 'Movement is off for the whole theme.' }[level])}</p><button class="b" data-do="replay">${I('play', 14)}${t('Play again')}</button>`
}

export function motionStudio(s) {
    const { ws } = s, level = ws.doc.motion || 'full', season = ws.setup.season
    const about = { full: ['Full', 'Everything you have chosen plays.'], calm: ['Calm', 'Only short fades. Seasons fall slowly and sparsely.'], off: ['Off', 'Nothing moves.'] }
    return `<div class="seg" role="group" aria-label="${t('Movement in the shop')}">${Object.entries(about).map(([k, x]) => `<button data-do="level ${k}" ${pressed(level === k)}>${t(x[0])}</button>`).join('')}</div>
        <p class="hint">${t(about[level][1])} ${t('A customer whose device asks for less motion always gets Off.')}</p><button class="b" data-do="replay">${I('play', 14)}${t('Play again')}</button>
        <h3>${t('Season')}</h3>${season ? `<div class="pick">${Object.entries(season.choices).map(([k, n]) => `<button data-do="season ${k}" ${pressed((ws.doc.season || season.now) === k)}><b>${e(n)}</b></button>`).join('')}</div><p class="hint">${t('Dates and effects come from Paywarr Seasons. It changes when you publish.')}</p>` : `<p class="hint">${t('Turn on Paywarr Seasons to choose one here.')}</p>`}`
}

/** The settings of a part in groups. Simple leaves out what needs explaining, but never what has been changed. */
export function groups(s, node) {
    const { ws } = s, simple = ws.ui.mode === 'simple', out = [], add = (id, name, html) => out.push({ id, name, html })
    if (node.type === 'core.shared') {
        const uses = ws.uses(node.ref).map(page => ws.pages[page].name)
        add('content', t('Reusable part'), `<p>${e(t('Shown on: :pages. A change shows on all of them.', { pages: uses.join(', ') }))}</p><button class="b" data-do="sel ${ws.real(node)?.id || ''}">${I('brush', 14)}${t('Edit it')}</button><button class="b" data-do="detach ${node.id}">${t('Make this one independent')}</button>`)
        add('when', t('Who sees it'), who(s, node))
        return out
    }
    const widget = ws.widget(node)
    if (!widget) {
        add('content', t('Its extension is off'), `<p>${t('Customers do not see this part. Its settings are kept until the extension is back.')}</p>`)
        return out
    }
    const lack = ws.lacks(node.type)
    if (lack) add('lack', t('Not shown now'), warn(e(t('Needs :what. :how', { what: ws.setup.capabilities[lack].name, how: ws.setup.capabilities[lack].fix || '' }))))
    if (widget.fields.length) add('content', widget.children ? t('Arrangement') : t('Content'), widget.fields.map(field => propField(s, node, field)).join(''))
    if (widget.variants.length > 1) add('look', t('Look'), looks(s, node))
    const own = Object.keys({ ...node.style, ...node.at?.tablet?.style, ...node.at?.mobile?.style })
    add('style', t('Style of this part'), tokenFields(s, 'part', node.id, simple ? [...new Set(['accent', 'surface', 'radius', ...own])] : Object.keys(ws.setup.tokens)))
    add('when', t('Who sees it'), who(s, node))
    if (!simple || node.effect) add('motion', t('Movement'), movement(s, node))
    if (!simple || ws.css(node.id)) add('css', 'CSS', `<button class="b" data-do="css ${node.id}">${I('code', 14)}${t('CSS for this part')}</button>`)
    return out
}

// The menu

const sketch = kind => `<svg viewBox="0 0 64 44" aria-hidden="true"><rect x="1" y="1" width="62" height="42" rx="4" class="sk-p"/>${{
    theme: '<path d="M22 22h20M32 12v20" class="sk-l"/>', sidebar: '<rect x="4" y="4" width="16" height="36" rx="2" class="sk-n"/>', collapsible: '<rect x="4" y="4" width="6" height="36" rx="2" class="sk-n"/><path d="M14 19l3 3-3 3" class="sk-l"/>',
    top: '<rect x="4" y="4" width="56" height="7" rx="2" class="sk-n"/>', bottom: '<rect x="4" y="33" width="56" height="7" rx="2" class="sk-n"/>', dock: '<rect x="17" y="32" width="30" height="7" rx="3.5" class="sk-n"/>',
    hybrid: '<rect x="4" y="4" width="56" height="5" rx="2" class="sk-n"/><rect x="4" y="34" width="56" height="6" rx="2" class="sk-n"/>' }[kind] || ''}</svg>`

export function menuPresets({ ws }) {
    const screen = ws.screen, { preset, shape } = ws.menuOn(), menus = ws.setup.menus, room = menus[shape]?.own ?? 99
    const count = ws.menu.filter(item => !item.when?.devices || item.when.devices.includes(screen)).length
    return `<div class="tiles" role="group" aria-label="${e(t('Menu on :screen', { screen: screenName(screen).toLowerCase() }))}">${Object.entries(menus).map(([k, m]) => {
        const ok = m.screens.includes(screen), no = e(t('Not for :screen', { screen: screenName(screen).toLowerCase() }))
        return `<button class="tile" ${pressed(preset === k)} ${ok ? `data-do="menu preset ${screen} ${k}"` : 'aria-disabled="true"'} title="${ok ? e(m.help) : no}">${sketch(k)}<span>${e(m.name)}</span>${ok ? '' : `<small>${no}</small>`}</button>`
    }).join('')}</div><p class="hint">${count > room ? e(t(':count of :all links are under More. Nothing is lost.', { count: count - room, all: count })) : e(t('All :count links have room.', { count }))}</p>`
}

function menuRow(s, item, deep) {
    const { ws, ui } = s, place = ws.setup.places[item.place], name = e(ws.menuName(item)), chosen = ui.item === item.id, why = ws.required(item)
    const lack = place?.needs && !ws.setup.capabilities[place.needs]?.has ? ws.setup.capabilities[place.needs].name : '', id = item.id, bad = ui.bad['menu ' + id]
    const seen = item.when?.stages || Object.keys(stages).filter(key => key !== 'guest'), row = act => `data-do="menu ${act} ${id}"`
    return `<li data-key="m-${id}"><div class="row${chosen ? ' on' : ''}${lack ? ' dim' : ''}" style="--d:${deep}"><button class="name" ${row('sel')} aria-expanded="${chosen}">${I(item.icon || (item.children ? 'more' : place?.icon) || 'link', 16)}<span>${name}</span>${why ? I('lock', 13) : ''}${lack ? `<small>${t('Not shown now')}</small>` : ''}</button>
        <button class="ib" ${row('up')} aria-label="${e(t('Move :name up', { name: ws.menuName(item) }))}">${I('up', 15)}</button><button class="ib" ${row('down')} aria-label="${e(t('Move :name down', { name: ws.menuName(item) }))}">${I('down', 15)}</button></div>${
        chosen ? `<div class="under"><div class="f"><label for="ml">${t('Text in the menu')}</label><input id="ml" maxlength="40" data-in="menuLabel ${id}" value="${e(item.label || '')}" placeholder="${e(place?.name || '')}"></div>${
            item.children ? '' : place ? `<p class="hint">${e(t(lack ? 'Goes to :page. Needs :what.' : 'Goes to :page', { page: place.name, what: lack }))}</p>` : `<div class="f"><label for="mu">${t('Address')}</label><input id="mu" data-in="menuLink ${id}" value="${e(bad?.value ?? item.link)}" ${bad ? 'aria-invalid="true" aria-describedby="mu-e"' : ''}>${bad ? fail(bad.why, 'mu-e') : ''}</div>`}
            <div class="f"><span>${t('Icon')}</span><div class="seg icons" role="group" aria-label="${t('Icon')}">${ws.setup.icons.map(k => `<button data-do="menu icon ${id} ${k}" ${pressed((item.icon || place?.icon) === k)} aria-label="${e(phrase(k))}">${I(k, 16)}</button>`).join('')}</div></div>
            ${why ? `<p class="hint">${I('lock', 13)}${e(why)} ${t('You can rename and move it.')}</p>` : `<div class="f"><span>${t('Shown on')}</span>${chips(screenList(), item.when?.devices || screens, `menu devices ${id}`)}</div><div class="f"><span>${t('Shown to')}</span>${chips(stageList().filter(([k]) => k !== 'guest'), seen, `menu stages ${id}`)}</div>`}
            <div class="acts">${deep ? `<button class="b" ${row('out')}>${t('Out of the group')}</button>` : item.children ? '' : `<button class="b" ${row('in')}>${t('Into the group beside it')}</button>`}${why ? '' : `<button class="b" ${row('del')}>${I('trash', 14)}${t('Remove')}</button>`}</div></div>` : ''}${
        item.children ? `<ul>${item.children.map(child => menuRow(s, child, 1)).join('') || `<li class="hint">${t('Empty. Place a link beside the group and move it in.')}</li>`}</ul>` : ''}</li>`
}

export function menuList(s) {
    const { ws, ui } = s, used = ws.menu.flatMap(item => [item, ...(item.children || [])]).map(item => item.place), bad = ui.bad.address
    const rest = Object.entries(ws.setup.places).filter(([k]) => !used.includes(k))
    return `<ul class="list">${ws.menu.map(item => menuRow(s, item, 0)).join('')}</ul>
        ${rest.length ? `<div class="f"><label for="ma">${t('Add a page')}</label><select id="ma" data-in="menuPlace"><option value="">${t('Choose a page')}</option>${rest.map(([k, p]) => `<option value="${k}">${e(p.name)}</option>`).join('')}</select></div>` : ''}
        <form class="f" data-form="address"><label for="mn">${t('Or an address')}</label><div class="join"><input id="mn" name="link" value="${e(bad?.value || '')}" placeholder="https://help.example.com" ${bad ? 'aria-invalid="true" aria-describedby="mn-e"' : ''}><button class="b">${t('Add')}</button></div>${bad ? fail(bad.why, 'mn-e') : ''}</form>
        <button class="b" data-do="menu group">${I('plus', 14)}${t('New group')}</button>`
}

// CSS

const paint = css => e(css).replace(/(\/\*[\s\S]*?\*\/)|(@[\w-]+)|(\.[\w-]+|:part|:hover|:focus-visible)(?=[^{}]*\{)|([\w-]+)(?=\s*:[^{}]*[;}\n])|(#[0-9a-f]{3,8}\b|\b\d+(?:\.\d+)?(?:px|rem|em|%)?\b)/gi,
    (all, comment, at, target, property) => `<span class="${comment ? 'c-c' : at ? 'c-a' : target ? 'c-s' : property ? 'c-p' : 'c-v'}">${all}</span>`)

/** Whether a problem the server found is in the CSS on screen. */
const here = ({ ws }, scope) => problem => problem.kind === 'css' && (scope === 'global' ? problem.where === 'global' : problem.where === (scope === 'page' ? 'page' : 'node') && problem.id === (scope === 'page' ? ws.ui.page : scope))

export function cssEditor(s) {
    const { ws, ui } = s, scope = ui.css, text = ws.css(scope), guarded = ['checkout', 'login'].includes(ws.ui.page)
    const part = ['global', 'page'].includes(scope) ? ws.ui.selected : scope, row = ws.locate(part), found = ui.problems.filter(here(s, scope)), bad = new Set(found.map(one => one.line)), { targets, max } = ws.setup.css
    return `<div class="cssbox"><div class="seg" role="group" aria-label="${t('Where it applies')}"><button data-do="css global" ${pressed(scope === 'global')}>${t('Everywhere')}</button><button ${guarded ? `aria-disabled="true" title="${t('Not on pages where people sign in or pay')}"` : 'data-do="css page"'} ${pressed(scope === 'page')}>${e(ws.pages[ws.ui.page].name)}</button><button ${row ? `data-do="css ${part}"` : `aria-disabled="true" title="${t('Choose a part first')}"`} ${pressed(row && scope === part)}>${row ? e(ws.nameOf(row.node)) : t('A part')}</button></div>
        <div class="code"><div class="ln" aria-hidden="true">${Array.from({ length: Math.max(text.split('\n').length, 9) }, (_, i) => `<i${bad.has(i + 1) ? ' class="bad"' : ''}>${i + 1}</i>`).join('')}</div><div class="edit"><pre aria-hidden="true">${paint(text)}\n</pre><textarea id="css" data-in="css" maxlength="${max}" spellcheck="false" autocapitalize="off" aria-label="CSS" aria-describedby="css-m" placeholder=".card {\n  padding: 28px;\n}">${e(text)}</textarea></div></div>
        <div id="css-m" class="cssmsg" aria-live="polite">${found.length ? `${fail(t('These lines are left out. They have to go before you publish.'))}<ul>${found.slice(0, 6).map(one => `<li><button data-do="cssLine ${one.line}"><b>${e(t('Line :line', { line: one.line }))}</b><span>${e(one.text)}</span></button></li>`).join('')}</ul>` : text.trim() ? `<p class="good">${I('check', 14)}${t('Shown in the preview')}</p>` : ''}
        <p class="hint">${t('You can style')} ${Object.entries(targets).map(([k, n]) => `<code>${e(k)}</code> ${e(t(n).toLowerCase())}`).join(', ')}. ${t('No files, no scripts, nothing hidden.')}</p></div>${text ? `<button class="b" data-do="cssClear">${t('Clear this CSS')}</button>` : ''}</div>`
}

export { chips, stageList, screenList, pressed, same }
