// The shop as a customer sees it, in a frame where nothing of the shop's can run or be pressed. The server draws it; this puts it in place and says what is where.
import { esc, morph } from './dom.mjs'

export const devices = { desktop: ['Desktop', 1280, 800], tablet: ['Tablet', 768, 1024], mobile: ['Phone', 390, 844], small: ['Small phone', 320, 640] }

const own = `html{scrollbar-width:none}body{margin:0!important;visibility:visible!important}*{caret-color:transparent}
.st-top{display:flex;align-items:center;gap:1.5rem;min-height:4rem;padding:.5rem clamp(16px,3vw,44px);border-bottom:1px solid hsl(var(--color-neutral))}.st-top strong{font-size:1.1rem}
.st-main{display:grid;align-content:start;gap:1.5rem;width:100%;max-width:1360px;margin-inline:auto;padding:1.75rem clamp(16px,3vw,44px) 4rem}.st-main>*{min-width:0}[data-region]:empty,[data-slot]:empty{display:none}
.drag [data-region]:empty{display:block;min-height:72px;border-radius:10px;outline:2px dashed hsl(var(--color-primary));outline-offset:-2px}
.slot h1{font-size:1.7rem;font-weight:700;line-height:1.2;margin:0 0 1rem}.slot h2{font-size:1.15rem;font-weight:650;margin:0 0 .6rem}
.slot-plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));gap:1rem}.slot-plans .pw-studio-button{margin-top:1rem}.slot-form{max-width:26rem;margin-inline:auto;display:grid;gap:.9rem}.slot-field{display:block;height:2.75rem;margin-top:.25rem;border:1px solid hsl(var(--color-neutral));border-radius:var(--pw-studio-radius,.6rem)}
.st-closed{margin:12vh auto;text-align:center}`

export class Frame {
    constructor(host, title) {
        this.host = host
        this.title = title
        this.scale = 1
        this.body = 'wh-v2 w-full bg-background text-base min-h-screen flex flex-col antialiased'
        host.dataset.own = ''
    }

    get doc() { return this.frame?.contentDocument }

    /** data: what studioPreview answered. Resolves when it stands there. */
    async show(data, { layout, page, theme, shop, night = false }) {
        const key = [theme, data.head.key].join()
        if (key !== this.key) await this.build(key, data, theme)
        const doc = this.doc
        if (!doc?.body || this.key !== key) return
        const html = doc.documentElement
        html.classList.toggle('dark', data.head.both ? night : data.head.dark)
        doc.body.dataset.pwPage = page
        const css = doc.getElementById('st-css')
        if (css.textContent !== data.css) css.textContent = data.css
        // The server wrote and escaped every one of these; without the right to run scripts the frame shows them and no more.
        morph(doc.body, `<header class="st-top" data-key="top"><strong>${esc(shop)}</strong>${data.bar}</header><div data-key="menu" style="display:contents">${data.menu}</div><main class="st-main" data-key="main">${
            data.closed ? `<p class="st-closed">${esc(data.closed)}</p>` : layout.map(area => data.regions[area.region || area.slot] || '').join('')}</main>`)
        this.page = page
        this.measure()
    }

    build(key, data, theme) {
        const frame = document.createElement('iframe')
        const at = location.origin
        frame.setAttribute('sandbox', 'allow-same-origin')
        frame.tabIndex = -1
        frame.title = this.title
        frame.inert = true
        frame.setAttribute('aria-hidden', 'true')
        frame.srcdoc = `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src ${at} 'unsafe-inline'; img-src ${at} data:; font-src ${at} data:"><meta name="viewport" content="width=device-width"><meta name="referrer" content="no-referrer"><base href="${at}/">${data.head.html}<style>${own}</style><style id="st-css"></style></head><body data-paywarr-theme="${esc(theme)}" class="${this.body}"></body></html>`
        this.building = key
        return new Promise(done => {
            // The one before stays until this one has its stylesheets.
            frame.style.visibility = 'hidden'
            frame.onload = () => {
                if (this.building !== key) frame.remove()
                else {
                    this.frame?.remove()
                    this.frame = frame
                    this.key = key
                    frame.style.visibility = ''
                    this.size()
                }
                done()
            }
            this.host.append(frame)
            this.size(frame)
        })
    }

    size(frame = this.frame) {
        if (!frame || !this.width) return
        Object.assign(frame.style, { width: this.width + 'px', height: this.height + 'px', transform: `scale(${this.scale})`, transformOrigin: '0 0' })
    }

    /** The screen it stands for, and how large that is drawn. */
    fit(width, height, scale) {
        Object.assign(this, { width, height, scale })
        this.size()
        this.measure()
    }

    measure() {
        this.length = this.doc?.documentElement?.scrollHeight || this.height
        this.onlength?.()
    }

    scroll(to) { this.doc?.scrollingElement?.scrollTo(0, to / this.scale) }

    box(element) {
        const r = element.getBoundingClientRect(), f = this.frame.getBoundingClientRect(), z = this.scale
        return { left: f.left + r.left * z, top: f.top + r.top * z, width: r.width * z, height: r.height * z, right: f.left + r.right * z, bottom: f.top + r.bottom * z }
    }

    at(x, y) {
        if (!this.frame) return null
        const f = this.frame.getBoundingClientRect()
        return x < f.left || x > f.right || y < f.top || y > f.bottom ? null : this.doc.elementFromPoint((x - f.left) / this.scale, (y - f.top) / this.scale)
    }

    part(id) { return id && this.doc?.querySelector(`[data-node="${CSS.escape(id)}"]`) }

    /** Shows once more what a visitor meets, for the person who chose the movement. */
    replay() {
        const html = this.doc?.documentElement, parts = [...this.doc?.querySelectorAll('[data-effect]') || []]
        if (!html) return
        parts.forEach(part => part.classList.remove('is-here'))
        html.classList.add('pw-studio-moves')
        requestAnimationFrame(() => requestAnimationFrame(() => parts.forEach((part, i) => setTimeout(() => part.classList.add('is-here'), 200 + i * 120))))
    }
}

/** Small pictures of parts in the shop's own look: one see-through frame over all the cards that want one. */
export class Pictures extends Frame {
    constructor(host) {
        super(host, '')
        this.body = 'wh-v2 st-pictures'
    }

    async draw(data, theme, cells, width, height, night) {
        this.width = width
        this.height = height
        const key = [theme, data.head.key].join()
        if (key !== this.key) await this.build(key, data, theme)
        if (this.key !== key || !this.doc?.body) return
        this.size()
        this.frame.style.colorScheme = 'light'
        this.doc.documentElement.classList.toggle('dark', data.head.both ? night : data.head.dark)
        this.doc.documentElement.style.cssText = 'color-scheme:light;background:none!important'
        this.doc.getElementById('st-css').textContent = `${data.css} body.st-pictures{background:none!important;min-height:0!important}.st-cell{position:absolute;overflow:hidden;background:hsl(var(--color-background));color:hsl(var(--color-base))}.st-cell>div{padding:22px;transform-origin:0 0}`
        morph(this.doc.body, cells.map(one => `<div class="st-cell" data-key="${esc(one.key)}" style="left:${one.x}px;top:${one.y}px;width:${one.w}px;height:${one.h}px"><div style="width:${Math.round(one.w / one.z)}px;transform:scale(${one.z})">${one.html}</div></div>`).join(''))
    }
}

/** Asks for a drawing, one at a time: a newer question takes the place of the one on its way. Answers are kept for undo and for coming back. */
export class Previews {
    constructor(ask) {
        this.ask = ask
        this.kept = new Map()
    }

    async get(document, page, stage, signal, answers = 'ready', data = 'demo') {
        const key = JSON.stringify([document, page, stage, answers, data])
        if (!this.kept.has(key)) {
            const answer = await this.ask(document, page, stage, signal, answers, data)
            signal?.throwIfAborted()
            if (answer?.error || !answer?.regions) throw Error(answer?.error || 'Preview not available')
            if (data === 'live') return answer
            this.kept.set(key, answer)
            if (this.kept.size > 24) this.kept.delete(this.kept.keys().next().value)
        }
        const answer = this.kept.get(key)
        this.kept.delete(key)
        this.kept.set(key, answer)
        return answer
    }
}
