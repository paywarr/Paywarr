// One customer design (PAYWARR_PACK) on the shop's, member's and extensions' pages at desktop, tablet
// and phone width: loads, its own stylesheet, no overflow, readable text, named and reachable controls.
// Reports every problem at once. PAYWARR_LOCKED=1: what a guest sees of a closed shop.
// PAYWARR_LAYOUT="rail:invoices,summary": only the dashboard, in that layout with those parts chosen.
const fs = require('node:fs/promises');
const path = require('node:path');
const { chromium } = require('playwright');

const { BASE: base, PAYWARR_PACK: pack, PAYWARR_THEME_SHOTS: shots, PAYWARR_LOCKED: locked, PAYWARR_LAYOUT: layout, PAYWARR_SCHEME: scheme } = process.env;
const [service, invoice, ticket, reset] = (process.env.PAYWARR_THEME_IDS || '').split(' ');
const guestPages = locked ? ['/shop-access', '/login', '/password/request'] : ['/', '/products/streaming', '/products/streaming/standard', '/login', '/register', '/password/request', `/password/reset/${reset}?email=customer@example.com`, '/status'];
const memberPages = ['/dashboard', '/', '/products/streaming', '/products/streaming/standard', '/products/streaming/standard/checkout', '/cart',
  '/services', `/services/${service}`, `/services/${service}/upgrade`, '/invoices', `/invoices/${invoice}`, '/tickets', '/tickets/create', `/tickets/${ticket}`,
  '/account', '/account/security', '/account/credits', '/account/payment-methods', '/account/notifications',
  '/christmas-calendar', '/stats', '/paywarr/whats-new', '/paywarr/help'];
// An icon button in Paymenter's own views, which the designs do not copy.
const upstream = /wire:click="exitPay/;
const widths = [1440, 768, 320];

// Runs in the page: what a visitor could not read, reach or recognise.
const inspect = () => {
  const found = [];
  const name = (el) => `${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 3).join('.')} "${(el.innerText || el.value || '').trim().replace(/\s+/g, ' ').slice(0, 40)}"`;
  const shown = (el) => {
    const r = el.getBoundingClientRect();
    return r.width > 1 && r.height > 1 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && !el.closest('[aria-hidden="true"], .sr-only');
  };
  const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  const rgba = (colour) => {
    canvas.clearRect(0, 0, 1, 1);
    canvas.fillStyle = colour;
    canvas.fillRect(0, 0, 1, 1);
    const [r, g, b, a] = canvas.getImageData(0, 0, 1, 1).data;
    return [r, g, b, a / 255];
  };
  const over = (top, below) => [0, 1, 2].map((i) => top[i] * top[3] + below[i] * (1 - top[3])).concat(1);
  const light = ([r, g, b]) => [r, g, b].map((v) => v / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
    .reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
  // The solid colours behind an element; null when a picture is behind it. A gradient counts with each of its colours.
  const backgrounds = (el) => {
    const layers = [];
    for (let at = el; at; at = at.parentElement) {
      const style = getComputedStyle(at);
      if (/url\(/.test(style.backgroundImage)) return null;
      const stops = style.backgroundImage.match(/(?:rgba?|color|oklab|oklch|hsla?)\([^()]*\)/g) || [];
      if (stops.length) layers.push(stops.map(rgba));
      const solid = rgba(style.backgroundColor);
      if (solid[3] > 0) layers.push([solid]);
      if (solid[3] === 1) break;
    }
    return layers.reverse().reduce((below, layer) => below.flatMap((b) => layer.map((top) => over(top, b))).slice(0, 64), [[255, 255, 255, 1]]);
  };
  if (document.body.outerHTML.includes('paywarr-theme::')) found.push('a text is missing: ' + document.body.outerHTML.match(/paywarr-theme::[\w.]+/)[0]);
  if (document.documentElement.scrollWidth > innerWidth + 1) found.push(`the page is ${document.documentElement.scrollWidth}px wide`);
  for (const el of document.querySelectorAll('body *')) {
    if (!shown(el)) continue;
    const box = el.getBoundingClientRect();
    const style = getComputedStyle(el);
    const control = el.matches('a[href], button, input:not([type=hidden]), select, textarea');
    const text = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
    if (control || text) {
      let scrolls = false;
      for (let at = el.parentElement; at && at !== document.body; at = at.parentElement) {
        if (/(auto|scroll)/.test(getComputedStyle(at).overflowX) && at.scrollWidth > at.clientWidth + 1 && at.getBoundingClientRect().right <= innerWidth + 1 && !at.querySelector('main')) scrolls = true;
      }
      if (!scrolls && !el.closest('.CodeMirror') && (box.right > innerWidth + 1 || box.left < -1) && style.position !== 'fixed' && box.bottom > 0) found.push(`outside the screen: ${name(el)}`);
    }
    if (control && !el.disabled) {
      const label = el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.title || (el.innerText || '').trim() || el.labels?.length
        || el.placeholder || (el.type === 'submit' && el.value) || el.querySelector('img[alt]:not([alt=""]), svg title');
      if (!label) found.push(`no name: ${el.outerHTML.slice(0, 160)}`);
    }
    if (text && !el.closest(':disabled, [aria-disabled="true"]') && !/transparent|rgba\(\d+, \d+, \d+, 0\)/.test(style.webkitTextFillColor)) {
      const behind = backgrounds(el);
      if (!behind) continue;
      const size = parseFloat(style.fontSize);
      const need = size >= 24 || (size >= 18.66 && Number(style.fontWeight) >= 700) ? 3 : 4.5;
      const worst = Math.min(...behind.map((b) => {
        const [x, y] = [light(over(rgba(style.color), b)), light(b)].sort((p, q) => q - p);
        return (x + 0.05) / (y + 0.05);
      }));
      if (worst < need) found.push(`contrast ${worst.toFixed(2)} (needs ${need}): ${name(el)}`);
    }
  }
  return [...new Set(found)];
};

module.exports = { inspect, upstream };
if (require.main === module) (async () => {
  const radius = (await fs.readFile(path.join(__dirname, '../theme-packs', pack, 'appearance.css'), 'utf8')).match(/--pw-dash-card-radius: ([^;]+);/)[1];
  const problems = new Map();
  const problem = (what, where) => problems.set(what, [...(problems.get(what) || []), where]);
  const same = (got, wanted, what, width) => { if (got !== wanted) problem(`${what}: ${got}, not ${wanted}`, `${width}px`); };
  // Paywarr's own part of the dashboard, or what the design makes of the same data (docs/media-experience.md): never both.
  const draws = await fs.access(path.join(__dirname, '../theme-packs', pack, 'views/media/more.blade.php')).then(() => true, () => false);
  const dashboard = async (page, width) => {
    same(await page.locator('.pw-dash').count(), draws ? 0 : 1, 'the dashboard hook', width);
    if (draws) same(await page.locator(`main nav a[href="${base}/stats"]`).count(), 1, 'the way to My stats in the design\'s own dashboard', width);
    else same(await page.locator('.pw-dash-card').first().evaluate((el) => getComputedStyle(el).borderTopLeftRadius), radius, 'the design shapes the shared card', width);
  };
  const browser = await chromium.launch();
  const visitor = async () => {
    const context = await browser.newContext({ reducedMotion: 'reduce', ...(scheme ? { colorScheme: scheme } : {}) });
    // Only this shop: no request leaves the test.
    await context.route((url) => url.origin !== new URL(base).origin, (route) => route.abort());
    return context;
  };
  const open = async (context) => {
    const page = await context.newPage();
    page.on('response', (r) => { if (r.status() >= 500) problem(`answers ${r.status()}`, new URL(r.url()).pathname); });
    // Livewire rejects with only a component's id when a click leads to another page; Paymenter's default theme does too.
    page.on('pageerror', (e) => /^\w{20}$/.test(e.message) || problem('script: ' + e.message, new URL(page.url()).pathname));
    return page;
  };
  const visit = async (page, url, width, who) => {
    const [address] = url.split('?');
    const response = await page.goto(base + url, { waitUntil: 'networkidle' });
    const at = `${who} ${url} ${width}px`;
    if (response?.status() !== 200) return problem(`answers ${response?.status()}`, at);
    if (new URL(page.url()).pathname !== address) return problem(`goes to ${new URL(page.url()).pathname}`, at);
    if (await page.locator('body').getAttribute('data-paywarr-theme') !== pack) return problem('not in this design', at);
    if (!await page.evaluate((theme) => [...document.styleSheets].some((s) => s.href?.includes(`/${theme}/assets/appearance-`) && s.cssRules.length), pack)) problem('its stylesheet is missing', at);
    for (const what of await look(page)) problem(what, at);
    // A category with one product must not blow its picture up to the whole page.
    for (const tall of await page.locator('[data-pw-product] img:visible').evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().height)).filter((h) => h > 620))) problem(`a subscription's picture is ${tall}px high`, at);
    if (!shots) return;
    await fs.mkdir(shots, { recursive: true });
    const file = [pack, who, address.replace(reset, '').replace(/^\/|\/$/g, '').replace(/\W+/g, '-') || 'shop', width].join('-');
    await page.screenshot({ path: path.join(shots, file + '.png'), fullPage: true, style: '#paywarr-ask,#wizarr-banner{display:none!important}' });
  };
  const look = async (page) => (await page.evaluate(inspect)).filter((what) => !upstream.test(what));
  // The widths at the same time, each in its own tab of one visitor: most of a visit is waiting.
  const atEveryWidth = (context, visits) => Promise.all(widths.map(async (width) => {
    const page = await open(context);
    await size(page, width);
    await visits(page, width);
  }));
  const size = (page, width) => page.setViewportSize({ width, height: width === 320 ? 800 : 1000 });
  const signIn = async () => {
    const member = await open(await visitor());
    await member.goto(base + '/login', { waitUntil: 'networkidle' });
    await member.fill('input[type=email]', 'customer@example.com');
    await member.fill('input[type=password]', 'Smoke-pass-12345');
    await member.click('form button[type=submit]');
    await member.waitForURL((url) => url.pathname !== '/login');
    return member;
  };
  const arranged = async () => {
    const [name, parts] = layout.split(':');
    const wanted = parts ? parts.split(',') : ['summary', 'membership', 'subscriptions', 'invoices', 'tickets'];
    if (!wanted.includes('membership')) wanted.push('membership');
    // The side column keeps the chosen order; the membership is before or after it.
    if (name === 'rail') wanted[wanted[0] === 'membership' ? 'unshift' : 'push'](...wanted.splice(wanted.indexOf('membership'), 1));
    const member = await signIn();
    for (const width of widths) {
      await size(member, width);
      await visit(member, '/dashboard', width, `${name}-layout`);
      same(await member.locator(`.hub-arranged-${name}`).count(), 1, `the ${name} layout`, width);
      same((await member.locator('.hub-block').evaluateAll((all) => all.map((el) => el.className.split('hub-block-')[1]))).join(), wanted.join(), 'the parts in their order', width);
      await dashboard(member, width);
      same(await member.getByText('Movie week', { exact: true }).count(), 1, 'the Seasons card, once on the dashboard', width);
    }
  };
  try {
    if (layout) await arranged();
    if (!layout) await atEveryWidth(await visitor(), async (guest, width) => {
      for (const url of guestPages) await visit(guest, url, width, locked ? 'closed' : 'guest');
    });
    if (!locked && !layout) {
      const member = await signIn();
      await size(member, widths[0]);
      await member.goto(base + '/products/streaming/standard/checkout', { waitUntil: 'networkidle' });
      // A product without choices goes straight to the cart.
      if (!member.url().endsWith('/cart')) {
        await member.locator('main [wire\\:click="checkout"]').click();
        await member.waitForURL('**/cart');
      }
      // These visits only read; what is put in the cart and ordered comes before and after them.
      await atEveryWidth(member.context(), async (member, width) => {
        for (const url of memberPages) await visit(member, url, width, 'member');
        await member.goto(base + '/dashboard', { waitUntil: 'networkidle' });
        if (width === 320) {
          // With something in the cart and a longer name than this shop's, the menu's button is still on the screen.
          const ends = await member.evaluate(() => {
            const names = [...document.querySelectorAll('a > span.text-xl')];
            const was = names.map((name) => name.textContent);
            names.forEach((name) => { name.textContent = 'Wonderful Streaming Club'; });
            const right = Math.max(document.documentElement.scrollWidth, ...[...document.querySelectorAll('[x-ref="menuToggle"]')].map((el) => Math.round(el.getBoundingClientRect().right)));
            names.forEach((name, i) => { name.textContent = was[i]; });
            return right;
          });
          if (ends > width) problem(`with a long shop name the top bar ends at ${ends}px`, `${width}px`);
        }
        if (width < 1024) {
          const menu = member.locator('[data-paywarr-menu]');
          await member.locator('[x-ref="menuToggle"]').click();
          await menu.locator('nav').waitFor();
          // The menu fades in; look at it when that is done.
          await member.waitForFunction(() => getComputedStyle(document.querySelector('[data-paywarr-menu] > nav')).opacity === '1');
          if (shots) await member.screenshot({ path: path.join(shots, `${pack}-menu-${width}.png`) });
          for (const url of ['/', '/stats', '/services', '/invoices', '/tickets']) {
            same(await menu.locator(`a[href="${base}${url}"]:visible, a[href="${base}${url === '/' ? '' : url}"]:visible`).count(), 1, `${url} once in the menu`, width);
          }
          same(await menu.locator('a[href$="/account/security"], a[href$="/admin"]').count(), 0, 'account and admin links stay in the profile', width);
          for (const what of await look(member)) problem(what, `the open menu ${width}px`);
          await member.keyboard.press('Escape');
        }
        const profile = member.locator('summary[x-ref="profile"]');
        await profile.click();
        const profileMenu = member.locator('details[open]:has(> summary[x-ref="profile"])');
        for (const url of ['/account', '/account/security', '/account/notifications']) {
          same(await profileMenu.locator(`a[href="${base}${url}"]:visible`).count(), 1, `${url} is in the profile`, width);
        }
        same(await profileMenu.locator('a[href$="/admin"]').count(), 0, 'customers do not get Admin', width);
        for (const what of await look(member)) problem(what, `the open profile ${width}px`);
        await member.keyboard.press('Escape');
        const more = member.locator('nav .pw-more:visible').last();
        // My stats is a destination for shops without Watch and a related page inside Watch elsewhere.
        const places = member.locator('[data-pw-places] > a');
        if (width >= 1024 && await places.count()) {
          const watch = member.locator(`[data-pw-places] a[href="${base}/paywarr/watch"]`);
          if (await watch.count()) {
            await visit(member, '/paywarr/watch', width, 'member');
            same(await member.locator(`.pw-subtabs a[href="${base}/stats"]`).count(), 1, 'My stats is linked from Watch', width);
            await member.goto(base + '/dashboard', { waitUntil: 'networkidle' });
          } else {
            same(await member.locator(`[data-pw-places] a[href="${base}/stats"]`).count(), 1, 'My stats is one of the places', width);
          }
        }
        if (width >= 1024 && await more.count()) {
          await more.locator('summary').click();
          for (const link of await more.locator('a').all()) {
            const at = await link.boundingBox();
            if (!at || at.x < 0 || at.x + at.width > width) problem('a link under More is off the screen', `${width}px`);
          }
          same(await more.locator('a[href$="/admin"]').count(), 0, 'Admin stays out of More', width);
          if (shots) await member.screenshot({ path: path.join(shots, `${pack}-more-${width}.png`) });
          await more.locator('summary').click();
        }
        await member.locator('button:visible:has([x-data*="hasNew"])').first().click();
        const list = await member.locator('.w-84:visible').first().elementHandle();
        await list.waitForElementState('stable');
        const box = await list.boundingBox();
        if (box.x < 0 || box.x + box.width > width) problem('the list of notifications runs off the screen', `${width}px`);
        await member.keyboard.press('Escape');
        await dashboard(member, width);
        same(await member.locator('[data-pw-summary]').count(), 1, 'the account summary', width);
        same(await member.getByText('Movie week', { exact: true }).count(), 1, 'the Seasons card, once on the dashboard', width);
        await member.goto(base + '/', { waitUntil: 'networkidle' });
        same(await member.locator('[data-pw-product]').count(), 4, 'the product cards', width);
        same(await member.getByText('Movie week', { exact: true }).count(), 1, 'the Seasons card, once in the shop', width);
      });
      // A design that is both light and dark starts as the device is; the visitor's own choice stays on the next page and is there before a script runs.
      if (await member.locator('.pw-mode').count()) {
        await size(member, 1440);
        const dark = () => member.evaluate(() => document.documentElement.classList.contains('dark'));
        same(await dark(), scheme === 'dark', 'dark as the device is', 1440);
        await member.locator('.pw-mode:visible').first().click();
        same(await dark(), scheme !== 'dark', 'dark after the switch', 1440);
        same(/<html class="dark"/.test(await (await member.request.get(base + '/dashboard')).text()), scheme !== 'dark', 'the server knows the choice', 1440);
        await member.goto(base + '/dashboard', { waitUntil: 'networkidle' });
        same(await dark(), scheme !== 'dark', 'dark on the next page', 1440);
        for (const what of await look(member)) problem(what, 'the other colors 1440px');
        await member.context().clearCookies({ name: 'pw_mode' });
      }
      // A drawing that is read day by day answers the arrow keys, and says the day to a screen reader.
      const days = member.locator('.pw-scrub-in:visible').first();
      if (await days.count()) {
        const said = () => days.getAttribute('aria-valuetext');
        const before = await said();
        await days.focus();
        await member.keyboard.press('ArrowRight');
        if (await said() === before) problem('the arrow keys do not move the day', '1440px');
        same((await member.locator('.pw-scrub-says b').first().innerText()).length > 2, true, 'the day is written', 1440);
      }
      // On the phone: the whole order, to Paymenter's unpaid invoice.
      await size(member, 320);
      await member.goto(base + '/cart', { waitUntil: 'networkidle' });
      await member.locator('main [wire\\:click="checkout"]').click();
      await member.waitForURL('**/invoices/*');
      for (const what of await look(member)) problem(what, 'the invoice after ordering 320px');
    }
  } finally {
    await browser.close();
  }
  if (problems.size) {
    console.error(`${pack}${locked ? ' (closed shop)' : layout ? ` (${layout})` : ''}: ${problems.size} problems`);
    for (const [what, where] of problems) console.error(`  ${what}\n      ${where.length}x: ${where.slice(0, 4).join('; ')}`);
    process.exit(1);
  }
  console.log(`${pack}${locked ? ' (closed shop)' : layout ? ` (${layout})` : ''}: every page passed at ${widths.join(', ')}px`);
})();
