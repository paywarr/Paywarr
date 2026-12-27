// Drawing: text that is safe in HTML, icons, words in the reader's language, and changing a page without losing what someone is typing.
const paths = {
    home: 'M4 11 12 4l8 7v9h-5v-6H9v6H4z',
    section: 'M3 5h18v14H3zM3 10h18',
    columns: 'M3 5h18v14H3zM12 5v14',
    grid: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
    divider: 'M3 12h18M7 6h10M7 18h10',
    hero: 'M3 4h18v16H3zM6 9h8M6 13h5',
    text: 'M5 6h14M12 6v13',
    image: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 5',
    banner: 'M3 8h18v8H3zM7 12h6',
    button: 'M4 8h16v8H4zM9 12h6',
    faq: 'M12 21a9 9 0 1 0-9-9c0 3 1 4 1 6l-1 3 3-1c2 1 4 1 6 1zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .7-1 1.4M12 16v.2',
    plans: 'M3 8h5v9H3zM10 5h5v12h-5zM17 8h4v9h-4z',
    subs: 'M4 7h16v11H4zM4 11h16M7 15h3',
    invoice: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
    credit: 'M3 7h16v12H3zM15 13h6M3 7l12-3v3',
    renewal: 'M20 12a8 8 0 1 1-2.4-5.7M20 3v5h-5M12 8v4l3 2',
    play: 'M7 4v16l13-8z',
    added: 'M4 5h10v14H4zM18 9v6M15 12h6',
    request: 'M12 4v12M7 11l5 5 5-5M5 20h14',
    status: 'M4 5h16v6H4zM4 13h16v6H4zM8 8v.1M8 16v.1',
    stats: 'M4 20V10M10 20V4M16 20v-7M21 20H3',
    spend: 'M12 3v18M16 7H10a2.5 2.5 0 0 0 0 5h4a2.5 2.5 0 0 1 0 5H7',
    season: 'M12 3l4 6h-2l4 6H6l4-6H8zM12 15v5',
    user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20c1-4 4-6 8-6s7 2 8 6',
    up: 'M12 19V5M6 11l6-6 6 6',
    down: 'M12 5v14M6 13l6 6 6-6',
    copy: 'M8 8h12v12H8zM4 16V4h12',
    trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
    eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
    eyeoff: 'M3 3l18 18M10 6c7-2 12 6 12 6l-3 4M6 8c-3 2-4 4-4 4s4 7 10 7l4-1',
    lock: 'M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3',
    drag: 'M9 6v.1M15 6v.1M9 12v.1M15 12v.1M9 18v.1M15 18v.1',
    plus: 'M12 5v14M5 12h14',
    close: 'M6 6l12 12M18 6L6 18',
    undo: 'M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6',
    redo: 'M15 7l5 5-5 5M20 12H10a6 6 0 0 0-6 6',
    desktop: 'M3 4h18v12H3zM8 20h8M12 16v4',
    tablet: 'M5 3h14v18H5zM11 18h2',
    mobile: 'M7 3h10v18H7zM11 18h2',
    search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l5 5',
    full: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
    sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2',
    moon: 'M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z',
    check: 'M5 13l4 4L19 7',
    warn: 'M12 4L2 20h20zM12 10v5M12 17.5v.1',
    history: 'M4 12a8 8 0 1 0 3-6.2M4 4v4h4M12 8v4l3 2',
    code: 'M8 7l-5 5 5 5M16 7l5 5-5 5',
    nav: 'M4 6h16M4 12h16M4 18h16',
    brush: 'M4 20c4 0 5-2 5-4l3 3c-1 2-4 3-8 1zM10 15L20 4l-7 13',
    layers: 'M12 4l9 5-9 5-9-5zM3 14l9 5 9-5',
    motion: 'M3 8h10M3 12h14M3 16h8M17 8l4 4-4 4',
    link: 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
    more: 'M5 12v.1M12 12v.1M19 12v.1',
    right: 'M9 5l7 7-7 7',
    move: 'M12 3v18M3 12h18M9 6l3-3 3 3M9 18l3 3 3-3M6 9l-3 3 3 3M18 9l3 3-3 3',
    page: 'M6 3h9l4 4v14H6zM15 3v4h4',
    share: 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM12 12l8-4.5M12 12v9M12 12L4 7.5',
    var: 'M8 4c-3 0-3 2-3 4s0 4-2 4c2 0 2 2 2 4s0 4 3 4M16 4c3 0 3 2 3 4s0 4 2 4c-2 0-2 2-2 4s0 4-3 4',
    film: 'M4 4h16v16H4zM8 4v16M16 4v16M4 9h4M4 15h4M16 9h4M16 15h4', store: 'M4 10v10h16V10M3 10l2-6h14l2 6zM10 20v-6h4v6', cart: 'M3 4h3l2 11h10l2-8H7M10 19.5v.1M17 19.5v.1',
    chat: 'M4 5h16v11H11l-5 4v-4H4z', device: 'M3 5h12v10H3zM17 9h4v11h-6M7 19h5', star: 'M12 4l2.4 5.2 5.6.6-4.2 3.8 1.2 5.6-5-2.9-5 2.9 1.2-5.6L4 9.8l5.6-.6z',
    gift: 'M4 9h16v4H4zM6 13v7h12v-7M12 9v11M12 9C9 9 7 7 8.5 5.5S12 6 12 9c0-3 2-5 3.5-3.5S15 9 12 9', heart: 'M12 20C5 15 3 12 3 9a4.5 4.5 0 0 1 9-1.5A4.5 4.5 0 0 1 21 9c0 3-2 6-9 11z',
    calendar: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4', info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 8v.1', music: 'M9 18V5l10-2v13M9 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0zM19 16a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z', book: 'M5 4h13v16H7a2 2 0 0 1-2-2zM5 18a2 2 0 0 1 2-2h11',
}
const alias = { chart: 'stats', stack: 'subs', bill: 'invoice', news: 'banner', help: 'faq' }
export const icon = (name, size = 18) => `<svg class="i" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${name === 'drag' || name === 'more' ? 2.8 : 1.7}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${paths[alias[name] || name] || paths.section}"/></svg>`

export const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))

let words = {}
export const speak = dictionary => { words = dictionary || {} }
/** A text in the reader's language; ":name" is replaced as Laravel does it. */
export const t = (text, values = {}) => Object.entries(values).reduce((all, [key, value]) => all.replaceAll(':' + key, value), words[text] || text)

const name = node => node.nodeType === 1 ? node.dataset?.key || node.dataset?.node || node.id || '' : ''

/** Makes host look like the HTML, and leaves alone what is already so: focus, caret, scroll and open menus stay. [data-own] belongs to someone else. */
export function morph(host, html) {
    // In the host's own document: in the preview's frame, that is one where nothing can run.
    const template = host.ownerDocument.createElement('template')
    template.innerHTML = html
    patch(host, template.content)
}

function patch(old, next) {
    const named = new Map()
    for (const node of old.childNodes) if (name(node)) named.set(name(node), node)
    let at = old.firstChild
    for (const node of [...next.childNodes]) {
        const key = name(node)
        let now = key ? named.get(key) : at && !name(at) ? at : null
        if (now && (now.nodeType !== node.nodeType || now.nodeName !== node.nodeName)) now = null
        if (!now) {
            old.insertBefore(node, at)
            continue
        }
        if (now !== at) old.insertBefore(now, at)
        else at = at.nextSibling
        named.delete(key)
        if (now.nodeType === 3) {
            if (now.data !== node.data) now.data = node.data
            continue
        }
        if (now.nodeType !== 1 || now.dataset.own !== undefined) continue
        for (const { name: attribute } of [...now.attributes]) {
            const kept = (attribute === 'open' && ['DIALOG', 'DETAILS'].includes(now.nodeName)) || (attribute === 'style' && now.dataset.free !== undefined)
            if (!node.hasAttribute(attribute) && !kept) now.removeAttribute(attribute)
        }
        for (const { name: attribute, value } of node.attributes) if (now.getAttribute(attribute) !== value) now.setAttribute(attribute, value)
        if (now.nodeName === 'TEXTAREA') {
            if (now.value !== node.textContent) now.value = node.textContent
            continue
        }
        patch(now, node)
        if (now.nodeName === 'INPUT' && now.type !== 'file') {
            if (['checkbox', 'radio'].includes(now.type)) now.checked = node.hasAttribute('checked')
            else if (node.hasAttribute('value') && now.value !== node.getAttribute('value')) now.value = node.getAttribute('value')
        }
        if (now.nodeName === 'SELECT') {
            const chosen = [...node.options].findIndex(option => option.hasAttribute('selected'))
            now.selectedIndex = chosen < 0 ? 0 : chosen
        }
    }
    while (at) {
        const after = at.nextSibling
        if (at.nodeName === 'DIALOG' && at.open) at.close()
        at.remove()
        at = after
    }
}
