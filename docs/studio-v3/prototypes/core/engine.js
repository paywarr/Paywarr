/* One document, one set of reversible operations, one validator. The three editors only differ in how they ask for them. */
(S => {
const clone = v => JSON.parse(JSON.stringify(v)), same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
S.clone = clone;
S.ui = { page: 'dashboard', sel: null, device: 'desktop', stage: 'active', data: 'fresh', shop: 'media', mode: 'simple', theme: 'light', role: 'owner', reduced: false, only: false, dialog: null, full: false };
S.save = { state: 'saved', at: 'just now' };
let listeners = []; S.onChange = f => listeners.push(f); S.changed = why => listeners.forEach(f => f(why));
S.say = t => { const l = document.getElementById('say'); if (l) { l.textContent = ''; setTimeout(() => l.textContent = t, 30); } };

/* ---------- reading ---------- */
S.page = (p = S.ui.page) => S.doc.pages[p];
S.caps = () => S.SHOPS[S.ui.shop].caps;
S.lacks = type => (S.WIDGETS[type]?.caps || []).find(c => !S.caps().includes(c));
S.real = n => n.type === 'core.shared' ? S.doc.shared[n.ref]?.node : n;
S.walk = (page, fn, doc = S.doc) => { const go = (list, up, region, depth) => list.forEach((n, i) => { fn(n, { list, index: i, up, region, depth, page }); if (n.children) go(n.children, n, region, depth + 1); }); Object.entries(doc.pages[page]?.regions || {}).forEach(([r, l]) => go(l, null, r, 1)); };
S.find = (id, doc = S.doc) => { let hit = null; Object.keys(doc.pages).forEach(p => S.walk(p, (n, at) => { if (n.id === id) hit = { node: n, ...at }; }, doc)); return hit; };
S.nameOf = n => { if (!n) return ''; if (n.type === 'core.shared') return S.doc.shared[n.ref]?.name || 'Reusable part'; const w = S.WIDGETS[n.type]; return n.name || n.props?.title?.replace(/\{\{([^|}]+)[^}]*\}\}/g, (_, v) => S.VARS.find(x => x.id === v)?.name.toLowerCase() || v) || w?.name || n.type; };
S.typeName = n => n.type === 'core.shared' ? 'Reusable' : S.WIDGETS[n.type]?.name || 'Unknown part';
S.regionOf = (page, region) => S.PAGES[page].layout.find(l => l.region === region);
S.stage = () => S.STAGES.find(s => s.id === S.ui.stage);
S.dev = (d = S.ui.device) => S.DEVICES[d].as || d;
const height = n => 1 + Math.max(0, ...(n.children || []).map(height));

/* Why a part cannot be placed there; empty when it can. The same answer for the mouse, the keyboard and an import. */
S.cannot = (part, to, doc = S.doc) => {
  const n = typeof part === 'string' ? { type: part } : part, w = S.WIDGETS[S.real(n)?.type || n.type], page = S.PAGES[to.page];
  if (!w) return 'This part is not known here.';
  const region = page.layout.find(l => l.region === to.region); if (!region) return 'This area belongs to Paymenter and stays as it is.';
  if (region.only && !region.only.some(o => n.type.startsWith(o)) && n.type !== 'core.shared') return `${region.name} on ${page.name} takes ${region.only.map(o => o.endsWith('.') ? { core: 'content', shop: 'commerce', media: 'media', stats: 'statistics' }[o.slice(0, -1)] : S.WIDGETS[o].name.toLowerCase()).join(', ')} only.`;
  if (page.who === 'Guests' && w.signed) return `${w.name} needs a customer who is signed in.`;
  if (to.parent) {
    const up = S.find(to.parent, doc); if (!up) return 'That place is gone.';
    if (n.id && (up.node.id === n.id || (n.children && JSON.stringify(n).includes(`"id":"${up.node.id}"`)))) return 'A part cannot lie inside itself.';
    if (!S.WIDGETS[up.node.type]?.box) return `${S.typeName(up.node)} cannot hold other parts.`;
    if (w.root) return 'A section lies directly on the page, not inside another part.';
    if (up.depth + height(n) > 4) return 'Parts can lie four levels deep. Place it one level up.';
    if (up.node.children.length >= 12 && !up.node.children.some(c => c.id === n.id)) return 'There is room for twelve parts here.';
  }
  return '';
};
S.visible = (n, stage = S.stage(), dev = S.dev()) => {
  if (n.hidden) return 'Hidden'; const w = S.WIDGETS[S.real(n)?.type]; if (!w) return 'Not known here';
  if (n.when?.stages && !n.when.stages.includes(stage.id)) return `Not for: ${stage.name}`;
  if (n.when?.devices && !n.when.devices.includes(dev)) return `Not on ${S.DEVICES[dev].name.toLowerCase()}`;
  if (w.signed && stage.id === 'guest') return 'Needs a signed-in customer';
  const lack = S.lacks(S.real(n).type); return lack ? `Needs ${S.CAPS[lack].name}` : '';
};

/* ---------- inheritance ---------- */
const holders = (scope, id, dev) => {
  const d = S.doc, parent = S.THEMES[d.parent], out = [[parent.name, parent.tokens, 'parent'], ['Your theme', d.tokens, 'theme'], ['Your theme, ' + S.DEVICES[dev].name.toLowerCase(), d.at?.[dev]?.tokens, 'theme@']];
  if (scope !== 'theme') { const hit = scope === 'node' ? S.find(id) : null, p = d.pages[hit?.page || S.ui.page];
    out.push(['This page', p.tokens, 'page'], ['This page, ' + S.DEVICES[dev].name.toLowerCase(), p.at?.[dev]?.tokens, 'page@']);
    if (hit) out.push(['This part', hit.node.style, 'node'], ['This part, ' + S.DEVICES[dev].name.toLowerCase(), hit.node.at?.[dev]?.style, 'node@']); }
  return dev === 'desktop' ? out.filter(h => !h[2].endsWith('@')) : out;
};
/* On a tablet or phone a change is for every screen, unless "only this screen" is chosen or the value already differs there. */
S.target = (scope, id, key) => { const dev = S.dev(); if (dev === 'desktop' || S.ui.only) return dev; const h = scope === 'theme' ? S.doc : scope === 'page' ? S.page() : S.find(id)?.node; return (h?.at?.[dev]?.[scope === 'node' ? 'style' : 'tokens'] || {})[key] !== undefined || scope === 'node' && h?.at?.[dev]?.[key] !== undefined ? dev : 'desktop'; };
S.value = (scope, id, key, dev = S.dev()) => { const all = holders(scope, id, dev).filter(h => h[1] && h[1][key] !== undefined), top = all.at(-1), mine = scope + (dev === 'desktop' || dev === S.dev() && S.target(scope, id, key) === 'desktop' ? '' : '@'); return { value: top[1][key], from: top[0], own: top[2] === mine, below: all.at(-2)?.[1][key], belowFrom: all.at(-2)?.[0], chain: all.map(h => [h[0], h[1][key]]) }; };
S.tokens = (scope, id, dev) => Object.fromEntries(S.TOKENS.map(t => [t.id, S.value(scope, id, t.id, dev).value]));
S.prop = (n, key, dev = S.dev()) => n.at?.[dev]?.[key] ?? n.props[key];

/* ---------- changing ---------- */
let undo = [], redo = [], last = ['', 0], timer, fresh = 100;
S.undoList = () => undo; S.redoList = () => redo; const newId = () => 'x' + (++fresh) + Math.random().toString(36).slice(2, 5);
S.change = (label, fn, group = '') => {
  const before = JSON.stringify(S.doc), sel = S.ui.sel, out = fn(S.doc);
  if (out === false || JSON.stringify(S.doc) === before) return false;
  const now = Date.now(); if (!(group && last[0] === group && (group[0] === '!' || now - last[1] < 900))) undo.push({ label, json: before, sel, page: S.ui.page }); last = [group, now];
  if (undo.length > 60) undo.shift(); redo = []; dirty(); S.changed('doc'); return true;
};
const dirty = () => { clearTimeout(timer); S.save = { state: 'dirty' }; timer = setTimeout(() => S.saveNow(), 1100); };
S.saveNow = () => { clearTimeout(timer); if (S.offline) { S.save = { state: 'failed' }; S.changed('save'); return; } S.save = { state: 'saving' }; S.changed('save'); timer = setTimeout(() => { S.save = { state: 'saved', at: new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) }; try { localStorage.setItem(S.key, JSON.stringify({ doc: S.doc, live: S.live, versions: S.versions, ui: { mode: S.ui.mode, theme: S.ui.theme } })); } catch { /* a private window */ } S.changed('save'); }, 450); };
const step = (from, to, word) => { const s = from.pop(); if (!s) return S.say(`Nothing to ${word}`); to.push({ label: s.label, json: JSON.stringify(S.doc), sel: S.ui.sel, page: S.ui.page }); S.doc = JSON.parse(s.json); S.ui.page = s.page; S.ui.sel = s.sel && S.find(s.sel) ? s.sel : null; last = ['', 0]; dirty(); S.changed('doc'); S.say(`${word === 'undo' ? 'Undone' : 'Done again'}: ${s.label}`); };
S.undo = () => step(undo, redo, 'undo'); S.redo = () => step(redo, undo, 'redo');
const listAt = (doc, to) => to.parent ? S.find(to.parent, doc).node.children : (doc.pages[to.page].regions[to.region] ??= []);
S.refuse = why => { S.toast(why, 'warn'); return false; };
S.make = type => { const w = S.WIDGETS[type]; return { id: newId(), type, version: 1, variant: w.variants[0][0], props: clone(w.defaults || {}), ...(w.box ? { children: [] } : {}) }; };
S.add = (type, to, ready) => { const lack = S.lacks(type); if (lack) return S.refuse(`${S.WIDGETS[type].name} needs ${S.CAPS[lack].name}. ${S.CAPS[lack].fix}.`); const n = ready || S.make(type), why = S.cannot(n, to); if (why) return S.refuse(why);
  S.change(`Add ${S.nameOf(n).toLowerCase()}`, d => { const l = listAt(d, to); l.splice(to.index ?? l.length, 0, n); }); S.select(n.id); S.say(`${S.nameOf(n)} added`); return n.id; };
S.move = (id, to) => { const at = S.find(id); if (!at) return false; const why = S.cannot(at.node, to); if (why) return S.refuse(why);
  const ok = S.change(`Move ${S.nameOf(at.node).toLowerCase()}`, d => { const from = S.find(id, d), list = listAt(d, to); let i = to.index ?? list.length; if (list === from.list && from.index < i) i--; from.list.splice(from.index, 1); list.splice(i, 0, at.node); }); if (ok) { const a = S.find(id); S.say(`${S.nameOf(a.node)} is now number ${a.index + 1} of ${a.list.length} in ${a.up ? S.nameOf(a.up) : S.regionOf(a.page, a.region).name}`); } return ok; };
/* Every place a part may go, in reading order, with the reason when it may not. */
S.places = (page = S.ui.page) => { const out = []; S.PAGES[page].layout.forEach(l => { if (!l.region) { out.push({ locked: true, label: l.name, why: l.why, page }); return; } out.push({ page, region: l.region, label: l.name, depth: 0 }); const go = (list, depth) => list.forEach(n => { if (n.children) { out.push({ page, region: l.region, parent: n.id, label: S.nameOf(n), depth }); go(n.children, depth + 1); } }); go(S.page(page).regions[l.region] || [], 1); }); return out; };
S.nudge = (id, dir) => { const at = S.find(id); if (!at) return; const to = { page: at.page, region: at.region, parent: at.up?.id };
  if (dir === 'up' || dir === 'down') { const i = at.index + (dir === 'up' ? -1 : 2); if (i >= 0 && i <= at.list.length && (dir === 'up' || at.index < at.list.length - 1)) return S.move(id, { ...to, index: i });
    if (at.up) return S.nudge(id, 'out' + dir); const rs = S.PAGES[at.page].layout.filter(l => l.region), r = rs[rs.findIndex(l => l.region === at.region) + (dir === 'up' ? -1 : 1)]; return r ? S.move(id, { page: at.page, region: r.region, index: dir === 'up' ? undefined : 0 }) : S.refuse(`This is the ${dir === 'up' ? 'top' : 'bottom'} of the page.`); }
  if (dir.startsWith('out')) { if (!at.up) return S.refuse('It already lies directly on the page.'); const up = S.find(at.up.id); return S.move(id, { page: at.page, region: at.region, parent: up.up?.id, index: up.index + (dir === 'outup' ? 0 : 1) }); }
  const near = [at.list[at.index - 1], at.list[at.index + 1]].find(n => n?.children); return near ? S.move(id, { ...to, parent: near.id }) : S.refuse('There is no container beside it to move into.'); };
const renew = n => { n.id = newId(); (n.children || []).forEach(renew); return n; };
S.duplicate = id => { const at = S.find(id), copy = renew(clone(at.node)); if (at.list.length >= 12) return S.refuse('There is room for twelve parts here.'); S.change(`Duplicate ${S.nameOf(at.node).toLowerCase()}`, d => { const a = S.find(id, d); a.list.splice(a.index + 1, 0, copy); }); S.select(copy.id); S.say('Duplicated'); };
S.remove = id => { const at = S.find(id); if (!at) return; const name = S.nameOf(at.node), next = at.list[at.index + 1] || at.list[at.index - 1] || at.up; S.change(`Remove ${name.toLowerCase()}`, d => { const a = S.find(id, d); a.list.splice(a.index, 1); }); S.select(next?.id || null); S.toast(`${name} removed`, 'ok', ['Undo', 'undo']); };
S.edit = (id, label, fn, group) => S.change(label, d => fn(S.find(id, d).node), group);
S.setProp = (id, key, value) => { const def = S.WIDGETS[S.find(id).node.type].props.find(p => p.id === key), dev = def?.device ? S.target('node', id, key) : 'desktop'; if (def?.type === 'link') { const why = S.badLink(value); if (why) return S.refuse(why); } S.edit(id, `Change ${def?.name.toLowerCase() || key}`, n => { if (def?.device && dev !== 'desktop') ((n.at ??= {})[dev] ??= {})[key] = value; else n.props[key] = value; }, id + key + dev); };
const holder = (d, scope, id) => scope === 'theme' ? d : scope === 'page' ? d.pages[S.ui.page] : S.find(id, d).node;
S.setToken = (scope, id, key, value, dev = S.target(scope, id, key)) => S.change(`${S.TOKENS.find(t => t.id === key).name}: ${value}`, d => { const h = holder(d, scope, id), f = scope === 'node' ? 'style' : 'tokens'; const box = dev === 'desktop' ? h : ((h.at ??= {})[dev] ??= {}); (box[f] ??= {})[key] = value; }, scope + id + key + dev);
S.resetToken = (scope, id, key, dev = S.target(scope, id, key)) => { S.change(`Reset ${S.TOKENS.find(t => t.id === key).name.toLowerCase()}`, d => { const h = holder(d, scope, id), f = scope === 'node' ? 'style' : 'tokens'; delete (dev === 'desktop' ? h : h.at?.[dev])?.[f]?.[key]; }); S.say(`Now follows ${S.value(scope, id, key).from}`); };
S.resetPart = id => S.edit(id, 'Reset all settings', n => { delete n.style; delete n.at; n.props = clone(S.WIDGETS[n.type].defaults || {}); n.variant = S.WIDGETS[n.type].variants[0][0]; });
S.setWhen = (id, key, value, all) => S.edit(id, 'Change who sees it', n => { n.when ??= {}; if (value.length === all) delete n.when[key]; else n.when[key] = value; if (!Object.keys(n.when).length) delete n.when; }, S.painting || '');
S.applyPreset = id => { const p = S.PRESETS.find(x => x.id === id); S.change(`Style: ${p.name}`, d => { ['space', 'radius', 'scale', 'weight', 'border', 'shadow'].forEach(k => delete d.tokens[k]); Object.assign(d.tokens, p.tokens); }); };
S.preset = () => S.PRESETS.find(p => same(p.tokens, Object.fromEntries(Object.entries(S.doc.tokens).filter(([k]) => ['space', 'radius', 'scale', 'weight', 'border', 'shadow'].includes(k)))))?.id;
S.setParent = id => { if (id === S.doc.parent) return; S.change(`Build on ${S.THEMES[id].name}`, d => { d.parent = id; Object.keys(d.pages).forEach(p => S.walk(p, n => { const v = S.WIDGETS[n.type]?.variants.find(v => v[0] === n.variant); if (v?.[2] && !v[2].includes(id)) n.variant = S.WIDGETS[n.type].variants[0][0]; }, d)); }); S.toast(`Built on ${S.THEMES[id].name}. Your own changes are kept.`); };
S.reuse = (id, name) => { const at = S.find(id), ref = 'r' + newId(); S.change(`Save “${name}” for reuse`, d => { const a = S.find(id, d); d.shared[ref] = { name, node: clone(a.node) }; a.list[a.index] = { id: a.node.id, type: 'core.shared', ref, version: 1, props: {} }; }); S.toast(`“${name}” is saved. Find it in the library under Yours.`); };
S.uses = ref => { let c = 0; Object.keys(S.doc.pages).forEach(p => S.walk(p, n => { if (n.ref === ref) c++; })); return c; };
S.detach = id => S.change('Make it independent', d => { const a = S.find(id, d); a.list[a.index] = { ...renew(clone(d.shared[a.node.ref].node)), id }; });
S.saveTemplate = name => { S.change(`Save page as “${name}”`, d => { d.templates['t' + newId()] = { name, page: S.ui.page, regions: clone(d.pages[S.ui.page].regions) }; }); S.toast(`“${name}” is saved as a page template.`); };
S.useTemplate = id => { const t = S.doc.templates[id]; S.change(`Use template “${t.name}”`, d => { const p = d.pages[S.ui.page]; Object.keys(p.regions).forEach(r => { p.regions[r] = (clone(t.regions[r] || [])).map(renew).filter(n => !S.cannot(n, { page: S.ui.page, region: r })); }); }); S.select(null); };
S.select = id => { S.ui.sel = id; S.changed('sel'); };

/* ---------- links, text with variables, CSS ---------- */
S.HOSTS = ['help.example.com', 'status.example.com'];
S.badLink = v => { const s = String(v).trim(); if (S.ROUTES[s]) return ''; if (/[\u0000-\u001f\\]/.test(s)) return 'The address has characters that do not belong in a link.'; let d = s; try { d = decodeURIComponent(s); } catch { return 'The address is not written correctly.'; }
  if (/^\s*(javascript|data|vbscript|file):/i.test(d)) return 'A link may not run code. Use a page or an https address.'; if (d.startsWith('//')) return 'Write the whole address, with https in front.'; let u; try { u = new URL(s); } catch { return 'Choose a page, or write an address that starts with https.'; }
  if (u.protocol !== 'https:') return 'Only https addresses are safe for your customers.'; if (u.username || u.password) return 'An address may not contain a name or a password.'; if (!S.HOSTS.includes(u.hostname)) return `${u.hostname} is not approved yet. An owner can approve it under Settings.`; return ''; };
S.resolve = (text, plain) => String(text ?? '').split(/(\{\{[^}]+\}\})/).map(part => { const m = part.match(/^\{\{([^|}]+)\|?([^|}]*)\|?([^}]*)\}\}$/); if (!m) return S.esc(part); const v = S.VARS.find(x => x.id === m[1]); if (!v) return ''; const d = S.ui.data, st = S.stage(); let out = v.caps && S.lacksCap(v.caps) ? null : v.provider && ['missing', 'denied', 'loading'].includes(d) ? null : v.get(st, m[2] || v.formats[0]); const missing = out == null; if (missing) out = m[3] || v.fallback; return plain ? S.esc(out) : `<span class="var${missing ? ' is-fallback' : ''}">${S.esc(out)}</span>`; }).join('');
S.lacksCap = caps => caps.find(c => !S.caps().includes(c));
const OK = { color: 1, background: 1, 'background-color': 1, 'border-color': 1, 'border-width': 1, 'border-radius': 1, padding: 1, 'padding-block': 1, 'padding-inline': 1, gap: 1, 'font-size': 1, 'font-weight': 1, 'letter-spacing': 1, 'line-height': 1, 'text-align': 1, 'text-transform': 1, 'box-shadow': 1 };
S.CSS_TARGETS = { ':part': 'the whole part', '.card': 'cards', '.heading': 'headings', '.text': 'text', '.button': 'buttons', '.picture': 'pictures' }; S.CSS_PROPS = Object.keys(OK);
/* Reads the CSS, refuses what is not on the list and writes it again from the parsed parts. Nothing the user typed goes to the page as it is. */
S.checkCss = (src, scope = '') => { const problems = [], rules = []; const line = i => src.slice(0, i).split('\n').length; const bare = src.replace(/\/\*[\s\S]*?\*\//g, c => c.replace(/[^\n]/g, ' ')); let i = 0;
  const bad = (at, text, fix) => problems.push({ line: line(at), text, fix });
  for (const m of bare.matchAll(/@[\w-]+[^;{]*/g)) bad(m.index, `${m[0].split(/\s/)[0]} is not allowed`, m[0].startsWith('@media') ? 'Use the device buttons: what you change on Phone applies to phones' : 'Files from elsewhere are never loaded');
  const re = /([^{}]*)\{([^{}]*)(\}|$)/g; let m; while ((m = re.exec(bare))) { const sel = m[1].replace(/@[^;]*;?/g, '').trim(), at = m.index + m[1].search(/\S|$/); if (!m[3]) bad(m.index + m[0].length - 1, 'A } is missing', 'Close the rule'); const sels = sel.split(',').map(s => s.trim()), wrong = sels.find(s => !/^(:part|\.card|\.heading|\.text|\.button|\.picture)(:hover)?$/.test(s)); if (wrong !== undefined) bad(at, `“${wrong || 'nothing'}” cannot be styled`, 'Use ' + Object.keys(S.CSS_TARGETS).join(', '));
    const good = []; let pos = m.index + m[1].length + 1; m[2].split(';').forEach(dec => { const start = pos + dec.search(/\S|$/); pos += dec.length + 1; if (!dec.trim()) return; const [, p, v] = dec.match(/^\s*([\w-]+)\s*:\s*([\s\S]*?)\s*$/) || []; if (!p || !v) return bad(start, 'This line is not finished', 'Write it as name: value;'); if (!OK[p.toLowerCase()]) return bad(start, `${p} is not allowed`, /^(display|position|visibility|opacity|content|z-index|pointer-events)$/.test(p) ? 'It could hide something customers must see' : p.startsWith('--') ? 'Use the design settings for shared values' : 'See the list of allowed properties'); if (/url\(|expression|var\(|\\|!important|[<>@]/i.test(v)) return bad(start, 'The value is not allowed', /url/i.test(v) ? 'Add the picture under Images' : 'Use a plain value'); if (/font-size/.test(p) && parseFloat(v) < 12 && /px/.test(v)) return bad(start, 'Too small to read', 'Use 12px or more'); good.push([p.toLowerCase(), v]); }); if (wrong === undefined && good.length) rules.push([sels, good]); }
  return { problems: problems.sort((a, b) => a.line - b.line), css: rules.map(([sels, decs]) => `${sels.map(s => s.startsWith(':part') ? scope + s.slice(5) : `${scope} ${s}`).join(',')}{${decs.map(d => d.join(':')).join(';')}}`).join('\n') }; };
S.colorCss = src => S.esc(src).replace(/(\/\*[\s\S]*?\*\/)|(@[\w-]+)|(\.[\w-]+|:part|:hover)(?=[^{}]*\{)|([\w-]+)(?=\s*:[^{}]*[;}\n])|(#[0-9a-f]{3,8}\b|\b\d+(?:\.\d+)?(?:px|rem|em|%)?\b)/gi, (all, c, a, s, p, v) => `<span class="${c ? 'c-c' : a ? 'c-a' : s ? 'c-s' : p ? 'c-p' : 'c-v'}">${all}</span>`);

/* ---------- what is wrong, and what is different ---------- */
const lum = h => { const c = [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; };
S.contrast = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + .05) / (y + .05); };
S.problems = () => { const out = [], d = S.doc; const v = k => S.value('theme', null, k, 'desktop').value;
  [['ink', 'background'], ['ink', 'surface'], ['muted', 'surface'], ['onAccent', 'accent']].forEach(([a, b]) => { const r = S.contrast(v(a), v(b)); if (r < 4.5) out.push({ stop: true, text: `${S.TOKENS.find(t => t.id === a).name} is hard to read on ${S.TOKENS.find(t => t.id === b).name.toLowerCase()} (${r.toFixed(1)} to 1, at least 4.5)`, go: ['design', a] }); });
  Object.keys(d.pages).forEach(p => S.walk(p, n => { const r = S.real(n), w = S.WIDGETS[r?.type]; if (!w) return out.push({ stop: true, text: `A part on ${S.PAGES[p].name} cannot be read`, go: ['node', n.id, p], remove: n.id }); if (r.type === 'core.image' && !r.props.alt) out.push({ stop: true, text: `The image on ${S.PAGES[p].name} has no description`, go: ['node', n.id, p] }); const lack = S.lacks(r.type); if (lack) out.push({ text: `${w.name} on ${S.PAGES[p].name} is not shown: it needs ${S.CAPS[lack].name}`, go: ['node', n.id, p] }); }));
  [['global', d.css.global], ...Object.entries(d.css.page), ...Object.entries(d.css.node)].forEach(([k, c]) => { const n = S.checkCss(c || '').problems.length; if (n) out.push({ stop: true, text: `${n} line${n > 1 ? 's' : ''} of CSS cannot be used`, go: ['css', k] }); }); return out; };
S.diff = (a, b) => { const out = [], add = (where, text, kind = 'changed') => out.push({ where, text, kind });
  if (a.parent !== b.parent) add('Theme', `Built on ${S.THEMES[b.parent].name}, was ${S.THEMES[a.parent].name}`); if (a.name !== b.name) add('Theme', `Name: ${b.name}`);
  S.TOKENS.forEach(t => { const x = a.tokens[t.id], y = b.tokens[t.id]; if (x !== y) add('Design', y === undefined ? `${t.name} follows the theme again` : `${t.name}: ${x ?? 'as the theme'} → ${y}`); }); if (!same(a.at, b.at)) add('Design', 'Values for tablet or phone');
  if (a.motion !== b.motion) add('Motion', `${a.motion} → ${b.motion}`); if (a.season !== b.season) add('Motion', `Season: ${S.SEASONS.find(s => s[0] === b.season)[1]}`);
  Object.keys(b.pages).forEach(p => { const A = {}, B = {}, name = S.PAGES[p].name, flat = (doc, o) => S.walk(p, (n, at) => o[n.id] = { n, key: at.region + (at.up?.id || '') + '#' + at.index }, doc); flat(a, A); flat(b, B); const label = n => { const r = n.type === 'core.shared' ? b.shared[n.ref]?.node : n; return r?.props?.title && !r.props.title.includes('{{') ? r.props.title : S.WIDGETS[r?.type]?.name || 'A part'; };
    Object.keys(B).forEach(i => { if (!A[i]) return add(name, `${label(B[i].n)} added`, 'added'); const x = { ...A[i].n, children: 0 }, y = { ...B[i].n, children: 0 }; if (!same(x, y)) add(name, `${label(B[i].n)} ${!!x.hidden !== !!y.hidden ? (y.hidden ? 'hidden' : 'shown again') : 'changed'}`); else if (A[i].key.split('#')[0] !== B[i].key.split('#')[0]) add(name, `${label(B[i].n)} moved`, 'moved'); });
    Object.keys(A).forEach(i => { if (!B[i]) add(name, `${label(A[i].n)} removed`, 'removed'); }); const order = o => Object.keys(o).filter(i => A[i] && B[i]).join(); if (order(A) !== order(B) && !out.some(o => o.where === name && o.kind === 'moved')) add(name, 'New order', 'moved'); if (!same(a.pages[p].tokens, b.pages[p].tokens)) add(name, 'Design of this page'); });
  if (!same(a.navigation.preset, b.navigation.preset)) add('Menu', 'Style: ' + Object.entries(b.navigation.preset).map(([k, v]) => `${S.DEVICES[k].name} ${S.NAVS.find(n => n.id === v).name.toLowerCase()}`).join(', ')); if (!same(a.navigation.items, b.navigation.items)) add('Menu', 'Links or their order'); if (!same(a.css, b.css)) add('CSS', 'Your own CSS'); return out; };

/* ---------- publishing ---------- */
S.canPublish = () => S.ui.role !== 'owner' ? 'Your role can edit and save. Ask an owner to publish.' : '';
const stamp = (who, note, doc, when) => ({ n: (S.versions[0]?.n || 0) + 1, who, note, when: when || 'Just now', doc: clone(doc) });
S.publish = note => { const no = S.canPublish(); if (no) return S.refuse(no); if (S.problems().some(p => p.stop)) return S.refuse('Something must be put right before this can go live.'); if (S.base !== S.versions[0].n) { S.ui.dialog = ['conflict']; S.changed('ui'); return false; } S.versions.unshift(stamp('You', note || 'No note', S.doc)); S.live = clone(S.doc); S.base = S.versions[0].n; S.saveNow(); S.toast(`Version ${S.base} is live`, 'ok'); S.changed('doc'); return true; };
S.restore = n => { const v = S.versions.find(x => x.n === n); S.change(`Bring back version ${n}`, () => { S.doc = clone(v.doc); }); S.ui.sel = null; S.changed('doc'); S.toast(`Version ${n} is in your draft. Customers see it when you publish.`, 'ok', ['Undo', 'undo']); };
S.someoneElse = () => { const d = clone(S.live); d.tokens.radius = 4; d.pages.dashboard.regions.main.push({ ...S.make('shop.credit'), id: 'sam1' }); d.motion = 'calm'; S.versions.unshift(stamp('Sam', 'Tighter corners, credit on Home', d)); S.live = d; S.changed('doc'); S.toast('Simulated: Sam has just published another version', 'warn'); };
const parts = d => ({ ...Object.fromEntries(S.TOKENS.map(t => ['token:' + t.id, d.tokens[t.id]])), parent: d.parent, name: d.name, motion: d.motion, season: d.season, nav: d.navigation, css: d.css, ...Object.fromEntries(Object.entries(d.pages).map(([k, v]) => ['page:' + k, v])) });
const partName = k => k.startsWith('token:') ? S.TOKENS.find(t => t.id === k.slice(6)).name : k.startsWith('page:') ? S.PAGES[k.slice(5)].name : { parent: 'Base theme', name: 'Name', motion: 'Motion', season: 'Season', nav: 'Menu', css: 'CSS' }[k];
S.compare3 = () => { const base = parts(S.versions.find(v => v.n === S.base).doc), mine = parts(S.doc), theirs = parts(S.live); return Object.keys(mine).filter(k => !same(mine[k], theirs[k])).map(k => ({ key: k, name: partName(k), mine: !same(mine[k], base[k]), theirs: !same(theirs[k], base[k]) })); };
S.merge = pickMine => { const rows = S.compare3(), theirs = clone(S.live), take = rows.filter(r => r.mine && (!r.theirs || pickMine.includes(r.key))); S.change('Put both sets of changes together', () => { const m = clone(S.doc); take.forEach(({ key: k }) => { if (k.startsWith('token:')) { const t = k.slice(6); if (m.tokens[t] === undefined) delete theirs.tokens[t]; else theirs.tokens[t] = m.tokens[t]; } else if (k.startsWith('page:')) theirs.pages[k.slice(5)] = m.pages[k.slice(5)]; else if (k === 'nav') theirs.navigation = m.navigation; else theirs[k] = m[k]; }); theirs.shared = { ...theirs.shared, ...m.shared }; theirs.templates = m.templates; S.doc = theirs; }); S.base = S.versions[0].n; S.ui.sel = null; S.ui.dialog = null; S.changed('doc'); S.toast('Both sets of changes are in your draft. Look it over, then publish.', 'ok', ['Undo', 'undo']); };
/* An import is read, checked and shown before anything is changed. */
const inRange = (v, r) => typeof v === 'number' && v >= r.min && v <= r.max;
/* Values reach the page as numbers, listed words or escaped text, never as they came. */
S.readImport = raw => { try { return readTheme(raw); } catch { return { no: ['The file is damaged and nothing was taken over.'], yes: [] }; } };
const readTheme = raw => { const no = [], yes = []; let d; if (raw.length > 400000) return { no: ['The file is larger than a theme can be.'], yes }; try { d = JSON.parse(raw); } catch { return { no: ['The file is not a theme from Paywarr.'], yes }; } if (d.schema !== 1) no.push('It is made for another version of Paywarr.'); if (!Object.hasOwn(S.THEMES, d.parent)) no.push('It builds on a theme that is not here.'); if (no.length) return { no, yes };
  const clean = S.start(); clean.pages = Object.fromEntries(Object.keys(clean.pages).map(p => [p, { tokens: {}, regions: Object.fromEntries(S.PAGES[p].layout.filter(l => l.region).map(l => [l.region, []])) }])); clean.parent = d.parent; clean.name = String(d.name || 'Imported').slice(0, 60); clean.tokens = {}; S.TOKENS.forEach(t => { const v = d.tokens?.[t.id]; if (v === undefined) return; const ok = t.type === 'color' ? typeof v === 'string' && /^#[0-9a-f]{6}$/i.test(v) : t.type === 'range' ? inRange(v, t) : t.options.includes(v); if (ok) clean.tokens[t.id] = v; else no.push(`${t.name}: the value is not allowed`); }); yes.push(`${Object.keys(clean.tokens).length} design values`);
  let count = 0; const take = (n, to) => { if (!Object.hasOwn(S.WIDGETS, n?.type)) { no.push(`“${String(n?.type).slice(0, 30)}” is not known here`); return null; } const why = S.cannot(n.type, to, clean); if (why) { no.push(`${S.WIDGETS[n.type].name}: ${why}`); return null; } const fresh = S.make(n.type); S.WIDGETS[n.type].props.forEach(p => { const v = n.props?.[p.id]; if (v === undefined) return; if (p.type === 'link' && S.badLink(v)) return no.push(`A link was left out: ${S.badLink(v)}`); if (p.type === 'range' ? !inRange(v, p) : p.type === 'choice' ? !p.options.includes(v) : typeof v !== 'string') return no.push(`${S.WIDGETS[n.type].name}, ${p.name}: the value is not allowed`); fresh.props[p.id] = p.type === 'text' ? v.slice(0, 600) : v; }); if (S.WIDGETS[n.type].variants.some(v => v[0] === n.variant)) fresh.variant = n.variant; count++; return fresh; };
  Object.entries(d.pages || {}).forEach(([p, pg]) => { if (!clean.pages[p]) return no.push(`The page “${p.slice(0, 20)}” is not here`); Object.entries(pg.regions || {}).forEach(([r, list]) => { if (!clean.pages[p].regions[r]) return no.push(`${S.PAGES[p].name}: “${r.slice(0, 20)}” belongs to Paymenter`); list.slice(0, 20).forEach(n => { const f = take(n, { page: p, region: r }); if (!f) return; clean.pages[p].regions[r].push(f); (n.children || []).slice(0, 12).forEach(c => { const k = take(c, { page: p, region: r, parent: f.id }); if (k) f.children?.push(k); }); }); }); }); yes.push(`${count} parts`);
  const css = d.css?.global || ''; if (css) { const c = S.checkCss(css); if (c.problems.length) no.push(`CSS: ${c.problems[0].text} (line ${c.problems[0].line}). ${c.problems.length > 1 ? 'And ' + (c.problems.length - 1) + ' more. ' : ''}No CSS is taken over`); else { clean.css.global = css; yes.push('CSS'); } } return { no, yes, doc: clean }; };
S.SAMPLES = { good: JSON.stringify({ schema: 1, parent: 'nova', name: 'Northern shop', tokens: { radius: 20, space: 32 }, pages: { home: { regions: { hero: [{ type: 'core.hero', variant: 'center', props: { title: 'Good evenings start here' } }], main: [{ type: 'shop.plans', props: { count: 2 } }] } }, dashboard: { regions: { main: [{ type: 'shop.subscriptions' }, { type: 'shop.invoices' }] } } } }),
  bad: JSON.stringify({ schema: 1, parent: 'crimson', name: 'Found online', tokens: { radius: 900, accent: '#d7263d' }, pages: { home: { regions: { hero: [{ type: 'core.hero', props: { link: 'javascript:alert(1)' } }], main: [{ type: 'evil.widget' }] } }, checkout: { regions: { totals: [{ type: 'core.text' }], top: [{ type: 'shop.plans' }] } } }, css: { global: '@import "https://tracker.example/x.css";\n.card { display: none }' } }) };

S.boot = key => { S.key = 'studio3-' + key; S.doc = S.start(); const old = S.start(); old.tokens = {}; old.pages.home.regions.end = []; old.navigation.preset.mobile = 'top'; S.versions = [];
  S.versions.unshift(stamp('Paywarr', 'As Meridian came', old, '2 December, 09:12')); const mid = S.start(); mid.tokens = { radius: 14 }; mid.pages.dashboard.regions.end = []; S.versions.unshift(stamp('Sam', 'Rounder corners', mid, '14 December, 16:40')); S.versions.unshift(stamp('You', 'Offer for new and former customers', S.doc, '20 December, 11:05')); S.live = clone(S.doc); S.base = 3;
  try { const k = JSON.parse(localStorage.getItem(S.key)); if (k?.doc?.schema === 1 && !location.hash.includes('fresh')) { S.doc = k.doc; S.live = k.live; S.versions = k.versions; S.base = k.versions[0].n; Object.assign(S.ui, k.ui); fresh = Date.now() % 1e7; } } catch { /* nothing kept */ } S.reduceDevice = matchMedia('(prefers-reduced-motion: reduce)'); };
S.isDraft = () => !same(S.doc, S.live);
})(window.Studio);
