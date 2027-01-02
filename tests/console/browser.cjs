// Paywarr Console in a real Paymenter (tests/overlay/run.sh console): every place, the flows that change
// something, a role with little access, Danish, less motion, and the way back to the classic admin.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('playwright');

const base = process.env.BASE;
const shots = process.env.PAYWARR_CONSOLE_SHOTS;
const calls = 'document.querySelector(".c-palette").closest("[wire\\\\:id]").getAttribute("wire:id")';

(async () => {
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const errors = [];
  const signIn = async (who, options = {}) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ...options });
    const page = await context.newPage();
    page.on('pageerror', (e) => errors.push(`${page.url()}: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url()}`); });
    await page.goto(base + '/login');
    await page.fill('input[type=email]', `${who}@example.com`);
    await page.fill('input[type=password]', 'Smoke-pass-12345');
    await page.click('form button[type=submit]');
    await page.waitForURL((url) => url.pathname !== '/login');
    return page;
  };
  const places = (page) => page.evaluate(() => [...new Set(JSON.parse(document.querySelector('[data-c-index]').textContent).map((p) => new URL(p.u).pathname))]);
  const shot = async (page, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await page.screenshot({ path: path.join(shots, `${name}.png`) }); } };
  let shown;
  const posts = [];
  // A failure in CI says what was on the screen.
  // Playwright's evaluate has no limit of its own: a step that hangs ends here, and not with the whole job.
  const within = (ms, work, what) => { let timer; return Promise.race([work, new Promise((_, no) => { timer = setTimeout(() => no(new Error(what)), ms); })]).finally(() => clearTimeout(timer)); };
  const step = async (name, run) => {
    try { await within(240000, run(), 'no answer for four minutes'); } catch (error) {
      const seen = shown && await within(5000, shown.evaluate(() => [location.href, ...[...document.querySelectorAll('.fi-no, .fi-fo-field-wrp-error-message, input[id$="value"]')].map((e) => e.value ?? e.innerText)]), 'hangs').catch(() => `the page does not answer: ${shown.url()}`);
      console.error(`FAIL ${name}`, seen, errors, posts.slice(-12));
      throw error;
    }
    console.log(`ok ${name}`);
  };
  try {
    const page = await signIn('smoke');
    shown = page;
    const began = Date.now();
    page.on('response', async (r) => {
      if (r.request().method() !== 'POST') return;
      const at = Date.now() - began, asked = (r.request().postData() || '').match(/"method":"[^"]*"|"updates":\{[^}]*\}/g), body = await r.text().catch(() => 'left the page');
      posts.push([at, r.status(), asked?.join(' ').slice(0, 300), (body.match(/notificationsSent|"title[^,]*|"redirect[^,]*|left the page/g) || []).join(' ').slice(0, 300)].join(' | '));
    });
    const open = async (url) => { await page.goto(base + url, { waitUntil: 'networkidle' }); };
    await step('the console opens on Today, and every place in it opens', async () => {
      await open('/admin');
      assert.equal(new URL(page.url()).pathname, '/admin/today');
      await shot(page, 'today');
      const all = await places(page);
      assert.ok(all.length > 75, `only ${all.length} places`);
      for (const url of all) {
        const answer = await page.goto(base + url);
        assert.equal(answer.status(), 200, url);
        assert.equal(await page.locator('.c-shell').count(), 1, `${url} is outside the console`);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${url} is too wide`);
      }
    });
    await step('ten areas, their items, and an item\'s pages as tabs', async () => {
      await open('/admin');
      const areas = await page.locator('.c-rail li a').evaluateAll((all) => all.map((a) => a.href));
      assert.equal(areas.length, 10);
      const met = new Set();
      for (const area of areas) {
        await page.goto(area);
        assert.equal(await page.locator('.c-rail a[aria-current]').getAttribute('href'), area, area);
        const items = await page.locator('.c-places a').evaluateAll((all) => all.map((a) => a.href));
        for (const item of items.length ? items : [area]) {
          await page.goto(item);
          if (items.length) assert.equal(await page.locator('.c-places a[aria-current=page]').getAttribute('href'), item, item);
          const tabs = await page.locator('.c-tabs a').evaluateAll((all) => all.map((a) => a.href));
          assert.notEqual(tabs.length, 1, `${item}: one tab is no choice`);
          for (const tab of tabs.length ? tabs : [item]) {
            assert.ok(!met.has(tab), `${tab} is there twice`);
            met.add(tab);
            if (!tabs.length) continue;
            await page.goto(tab);
            assert.equal(await page.locator('.c-tabs a[aria-current=page]').getAttribute('href'), tab, tab);
            assert.equal(await page.locator('.c-places a[aria-current]').getAttribute('href'), item, `${tab} leaves its item`);
          }
        }
      }
      // The search knows every page, the menu leads to every page.
      assert.deepEqual([...met].map((url) => new URL(url).pathname).sort(), (await places(page)).filter((url) => !url.endsWith('/create')).sort());
      // A phone on its side: the open area is in view, though it is far down.
      await page.setViewportSize({ width: 812, height: 375 });
      await open('/admin/currencies');
      const spot = await page.locator('.c-rail a[aria-current]').boundingBox();
      assert.ok(spot.y >= 0 && spot.y + spot.height <= 375, JSON.stringify(spot));
      await page.setViewportSize({ width: 1440, height: 900 });
      // With the keyboard, without a reload; and a record is in its item, without the tabs.
      await open('/admin/services/services');
      await page.evaluate(() => { window.before = true; });
      await page.locator('.c-tabs a').last().focus();
      await page.keyboard.press('Enter');
      await page.waitForURL('**/service-cancellations');
      assert.ok(await page.evaluate(() => window.before));
      await open('/admin/compose/coupons');
      assert.equal(await page.locator('.c-tabs').count(), 0);
      assert.match(await page.locator('.c-places a[aria-current=true]').getAttribute('href'), /\/admin\/coupons$/);
    });
    await step('a dashboard is arranged, kept, exported and imported', async () => {
      await open('/admin/today');
      await page.getByRole('button', { name: 'Arrange' }).click();
      await page.locator('.c-studio-parts button', { hasText: 'What sells' }).click();
      await page.locator('[data-part=sellers]').getByRole('button', { name: 'Move earlier' }).click();
      await page.waitForFunction(() => [...document.querySelectorAll('[data-part]')].at(-2)?.dataset.part === 'sellers');
      await page.waitForLoadState('networkidle');
      await page.locator('.c-studio form input').fill('Morning');
      await page.getByRole('button', { name: 'Rename' }).click();
      await page.waitForFunction(() => document.querySelector('.c-pick select').value === 'Morning');
      const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Export' }).click()]);
      const file = path.join(os.tmpdir(), `paywarr-${process.pid}.json`);
      await download.saveAs(file);
      await page.locator('.c-file input').setInputFiles(file);
      await page.waitForFunction(() => document.querySelector('.c-pick select').value === 'Morning 2');
      fs.writeFileSync(file, '{"items":[{"w":"money"}]}');
      await page.locator('.c-file input').setInputFiles(file);
      await page.getByText('That is not a dashboard file').waitFor();
      fs.unlinkSync(file);
      await open('/admin/today');
      assert.equal(await page.locator('.c-pick select').inputValue(), 'Morning 2');
      assert.equal(await page.locator('[data-part=sellers]').count(), 1);
    });
    for (const [language, title, first] of [['en', 'New product', 'Basics'], ['da', 'Nyt produkt', 'Det grundlæggende']]) {
      await step(`a product is asked for in all its steps (${language})`, async () => {
        await open('/admin/today');
        await page.evaluate(`window.Livewire.find(${calls}).$call('prefer', 'language', '${language}')`);
        await open('/admin/products/create');
        assert.match(page.url(), /\/admin\/compose\/products$/);
        assert.equal((await page.locator('.c-guided h1').innerText()).trim(), title);
        const steps = (await page.locator('.fi-sc-wizard-header-step-label').allInnerTexts()).map((s) => s.trim());
        assert.equal(steps.length, 10, steps.join());
        assert.equal(steps[0], first);
      });
    }
    await step('the shop does not take the console\'s language', async () => {
      await open('/');
      assert.equal(await page.evaluate(() => document.documentElement.lang), 'en');
      await open('/admin/today');
      await page.evaluate(`window.Livewire.find(${calls}).$call('prefer', 'language', null)`);
    });
    await step('a coupon is created and changed', async () => {
      await open('/admin/coupons/create');
      const form = page.locator('.c-composer-form');
      await form.locator('input[id$="code"]').first().fill('WINTER');
      // The type changes the form; the answer must be in before the next click.
      await Promise.all([page.waitForResponse((r) => r.url().includes('/update')), form.locator('select[id$="type"]').selectOption('percentage')]);
      await page.waitForTimeout(500);
      await form.locator('input[id$="value"]').fill('15');
      for (const seen of ['input[id$="max_uses"]', '.c-review']) {
        await page.getByRole('button', { name: 'Next' }).click();
        await page.locator(`${seen}:visible`).first().waitFor();
        await page.waitForLoadState('networkidle');
      }
      assert.match(await page.locator('.c-review').innerText(), /WINTER/);
      await form.getByRole('button', { name: 'Create', exact: true }).click();
      await page.waitForURL(/\/compose\/coupons\/\d+/);
      await page.getByText('Created', { exact: true }).waitFor();
      // Opened afresh, "networkidle" covers all of it. After a change without a reload it is already past: a save then
      // meets the page's lazy part, both write the session, and Filament's "Saved" can be lost (the change is not).
      await page.reload({ waitUntil: 'networkidle' });
      // The lazy part loads once it is scrolled to, which filling in the field may do: bring it in first.
      await page.waitForFunction(() => { const lazy = document.querySelector('[x-intersect*="__lazyLoad"]'); lazy?.scrollIntoView(); return !lazy; });
      await page.waitForLoadState('networkidle');
      await page.locator('input[id$="value"]').fill('20');
      await page.getByRole('button', { name: 'Save changes' }).click();
      await page.getByText('Saved', { exact: true }).waitFor();
      await page.reload({ waitUntil: 'networkidle' });
      assert.equal(Number(await page.locator('input[id$="value"]').inputValue()), 20);
    });
    await step('the product list shows price, integration, state and subscriptions', async () => {
      await open('/admin/products');
      const heads = (await page.locator('.fi-ta-header-cell').allInnerTexts()).map((t) => t.trim());
      for (const head of ['Price', 'Billed', 'Integration', 'Status', 'Active subscriptions']) assert.ok(heads.includes(head), `${head} is missing: ${heads}`);
      await open('/admin/products?search=nothing-is-called-this');
      await page.getByText('Nothing matches the search').waitFor();
    });
    await step('a customer is found, opened and given a subscription', async () => {
      await open('/admin/customers');
      await page.locator('.c-filter input').fill('sato');
      await page.waitForFunction(() => document.querySelectorAll('.c-list > button').length === 1);
      await page.locator('.c-list > button').click();
      await page.locator('.c-pane').getByRole('link', { name: 'New subscription' }).click();
      await page.waitForURL('**/compose/services?user_id=*');
      await page.locator('.c-composer-form').getByText('Mira Sato').first().waitFor();
      await open('/admin/money');
      assert.ok(await page.locator('.c-owed button:not(:disabled)').count() >= 2, 'late invoices are sorted by age');
    });
    await step('a chosen theme stays from page to page, and a page change draws no ring', async () => {
      // The device is dark and the account says "Auto": the head script of the first page must not come back.
      const dark = await signIn('smoke', { colorScheme: 'dark' });
      await dark.goto(base + '/admin/today', { waitUntil: 'networkidle' });
      assert.equal(await dark.evaluate(() => document.documentElement.classList.contains('dark')), true);
      await dark.locator('.c-me > button').last().click();
      await dark.locator('[data-c-theme=light]').click();
      await dark.keyboard.press('Escape');
      for (const place of ['money', 'today', 'customers', 'catalog', 'today']) {
        await dark.locator(`.c-rail a[href$="/admin/${place}"]`).click();
        await dark.waitForURL(`**/admin/${place}`);
        await dark.waitForFunction(() => document.activeElement?.id === 'fi-main-content');
        const seen = await dark.evaluate(() => ({ dark: document.documentElement.classList.contains('dark'), theme: document.documentElement.dataset.theme, ring: getComputedStyle(document.activeElement).outlineStyle }));
        assert.deepEqual(seen, { dark: false, theme: 'light', ring: 'none' }, place);
      }
      await dark.evaluate(`window.Livewire.find(${calls}).$call('prefer', 'theme', 'system')`);
    });
    await step('a chosen accent colors the console, reads well and stays', async () => {
      const own = await signIn('smoke', { colorScheme: 'light' });
      await own.goto(base + '/admin/access', { waitUntil: 'networkidle' });
      // Colors as drawn: the main button and its text, the open area's icon, a primary field color on the page.
      const seen = () => own.evaluate(() => {
        const pen = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
        const rgb = (color) => { pen.clearRect(0, 0, 1, 1); pen.fillStyle = color; pen.fillRect(0, 0, 1, 1); return [...pen.getImageData(0, 0, 1, 1).data].slice(0, 3) };
        const light = (c) => { const [r, g, b] = c.map((v) => (v /= 255) <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b };
        const ratio = (a, b) => { const [x, y] = [light(rgb(a)), light(rgb(b))].sort((m, n) => n - m); return (x + .05) / (y + .05) };
        // A probe on the body, where dialogs are too.
        const probe = document.body.appendChild(Object.assign(document.createElement('i'), { style: 'transition: none' }));
        const token = (name) => { probe.style.color = `var(${name})`; return getComputedStyle(probe).color };
        const button = getComputedStyle(document.querySelector('.c-new .c-button')), accent = token('--c-accent'), rail = token('--c-mint');
        const out = {
          button: rgb(button.backgroundColor), gradient: button.backgroundImage !== 'none', rail, accent,
          reads: { button: button.backgroundImage === 'none' ? ratio(button.color, button.backgroundColor) : 21, text: Math.min(...['--c-canvas', '--c-paper'].map((on) => ratio(accent, token(on)))), on: ratio(token('--c-on'), accent), rail: ratio(rail, '#25233f') },
        };
        probe.remove();
        return out;
      });
      const pick = (color) => own.locator('[data-c-accent]').evaluate((input, value) => { input.value = value; input.dispatchEvent(new Event('input', { bubbles: true })); input.dispatchEvent(new Event('change', { bubbles: true })) }, color);
      const rgb = (hex) => [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16));
      const standard = await seen();
      assert.equal(standard.gradient, true);
      for (const theme of ['light', 'dark']) {
        await own.locator(`[data-c-theme=${theme}]`).evaluate((b) => b.click());
        for (const color of ['#8b5a3c', '#2563eb', '#00ff00', '#ffff00', '#0000ff', '#ff0000', '#777777', '#000000', '#ffffff']) {
          await pick(color);
          await own.waitForTimeout(350); // the button's own transition
          const now = await seen();
          assert.deepEqual(now.button, rgb(color), `${theme} ${color}`);
          assert.notEqual(now.rail, standard.rail);
          for (const [part, ratio] of Object.entries(now.reads)) assert.ok(ratio >= 4.5, `${theme} ${color} ${part} ${ratio.toFixed(2)}`);
        }
      }
      const kept = own.waitForResponse((r) => r.url().includes('/update') && (r.request().postData() || '').includes('#2563eb'));
      await pick('#2563eb');
      await kept;
      for (const place of ['customers', 'today']) {
        await own.locator(`.c-rail a[href$="/admin/${place}"]`).click();
        await own.waitForURL(`**/admin/${place}`);
        await own.waitForFunction(() => document.activeElement?.id === 'fi-main-content');
        assert.deepEqual((await seen()).button, rgb('#2563eb'), place);
      }
      await own.reload({ waitUntil: 'networkidle' });
      assert.deepEqual((await seen()).button, rgb('#2563eb'), 'after a reload');
      await shot(own, 'accent');
      await own.locator('.c-me > button').last().click();
      await Promise.all([own.waitForNavigation(), own.locator('[data-c-accent-clear]').click()]);
      await own.waitForLoadState('networkidle');
      assert.equal((await seen()).gradient, true, 'Standard brings the console\'s own color back');
      await own.evaluate(`window.Livewire.find(${calls}).$call('prefer', 'theme', 'system')`);
    });
    await step('the Integration Center opens everything it lists, and stays the place it belongs to', async () => {
      for (const [url, least] of [['/admin/integrations', 5], ['/admin/integrations?add=1', 12]]) {
        await open(url);
        const cards = await page.locator('.c-link-what h3 a, .c-pick a').evaluateAll((all) => [...new Set(all.map((a) => a.href))]);
        assert.ok(cards.length >= least, `${url}: ${cards.join()}`);
        for (const card of cards) {
          assert.equal((await page.goto(card)).status(), 200, card);
          if (/\/(paywarr-seasons-effects|theme-studio)$/.test(card)) continue; // These have one page of their own, in the place it belongs.
          assert.match(await page.locator('.c-places a.is-on').getAttribute('href'), /\/admin\/integrations$/, `${card} leaves Integrations`);
        }
      }
      assert.equal((await page.request.get(base + '/admin/integrations/nothing')).status(), 404);
    });
    await step('a new payment method asks for what the chosen provider needs', async () => {
      await open('/admin/gateways/create');
      await page.locator('.fi-select-input-btn:visible').first().click();
      await page.getByRole('option', { name: 'Mollie' }).click();
      await page.locator('[id$=".name"]').fill('Cards');
      await page.getByRole('button', { name: 'Next', exact: true }).click();
      await page.locator('[id$=".settings.api_key"]').waitFor();
    });

    await step('a role sees and opens only its own', async () => {
      const desk = await signIn('desk');
      await desk.goto(base + '/admin/today');
      const mine = await places(desk);
      assert.ok(mine.includes('/admin/tickets') && !mine.some((url) => /products|gateways|settings|money/.test(url)), mine.join());
      assert.doesNotMatch(await desk.locator('.c-content').innerText(), /[$€£]\s?\d/, 'amounts');
      for (const url of ['/admin/money', '/admin/integrations', '/admin/integrations/discord', '/admin/setup', '/admin/compose/products', '/admin/compose/products/1', '/admin/compose/users/1', '/admin/compose/nothing']) {
        assert.ok([403, 404].includes((await desk.request.get(base + url)).status()), `${url} is open to the ticket desk`);
      }
      const shopper = await signIn('customer');
      assert.ok([403, 404].includes((await shopper.request.get(base + '/admin/today')).status()), 'a customer opens the console');
    });
    await step('all settings: found by an old name, opened at the very field, and saved from any group at once', async () => {
      await page.goto(base + '/admin/setup?setting=mail_host', { waitUntil: 'networkidle' });
      const field = (id) => page.locator(`[data-c-field="${id}"]`), bar = page.locator('[data-c-set-save]');
      await page.waitForFunction(() => document.activeElement?.closest('[data-c-field="data.mail_host"]'));
      assert.equal(await bar.isVisible(), false, 'nothing is changed yet');
      await page.locator('[data-c-setting]').fill('App URL');
      const hit = page.locator('.c-set-hits a').first();
      assert.match(await hit.innerText(), /Shop address[\s\S]*before: App URL/);
      await hit.click();
      await page.waitForFunction(() => document.activeElement?.closest('[data-c-field="data.app_url"]'));
      await page.locator('[data-c-setting]').fill('zzzz');
      await page.getByText('No setting has these words.').waitFor();
      assert.equal(await page.locator('.c-set-hits a').count(), 0);
      await page.locator('[data-c-setting]').fill('');
      await page.locator('.c-set-body').waitFor();
      // An answer the server was still working on does not bring the group before back.
      let late;
      await page.route(/\/update$/, async (route) => { await new Promise((go) => { late = go; }); await route.continue(); }, { times: 1 });
      const asked = page.waitForResponse(/\/update$/);
      await page.evaluate(() => { window.Livewire.find(document.querySelector('[data-c-settings]').closest('[wire\\:id]').getAttribute('wire:id')).$refresh(); });
      await page.locator('[data-c-to-group="subscriptions"]').click();
      while (!late) await page.waitForTimeout(50);
      late();
      await asked;
      await page.waitForTimeout(500);
      assert.equal(await page.locator('[data-c-to-group][aria-current]').getAttribute('data-c-to-group'), 'subscriptions', 'a late answer changes the group');
      assert.ok(await field('ours.pause_max_days').isVisible(), 'a late answer hides the group');
      // One of Paymenter's and one of Paywarr's, in two groups, with one Save.
      const old = [await field('data.company_name').locator('input').inputValue()];
      await page.locator('[data-c-to-group="shop"]').click();
      await field('data.company_name').locator('input').fill('Saved from here');
      await page.locator('[data-c-to-group="subscriptions"]').click();
      const pause = field('ours.pause_max_days').locator('input');
      old.push(await pause.inputValue());
      await pause.fill('21');
      await bar.getByText('2 changes not saved').waitFor();
      await bar.getByRole('button', { name: 'Save' }).click();
      await bar.waitFor({ state: 'hidden' });
      await page.reload({ waitUntil: 'networkidle' });
      assert.deepEqual([await field('data.company_name').locator('input').inputValue(), await pause.inputValue()], ['Saved from here', '21']);
      await field('data.company_name').locator('input').evaluate((i, v) => { i.value = v; i.dispatchEvent(new Event('input', { bubbles: true })) }, old[0]);
      await pause.evaluate((i, v) => { i.value = v; i.dispatchEvent(new Event('input', { bubbles: true })) }, old[1]);
      await bar.getByRole('button', { name: 'Save' }).click();
      await bar.waitFor({ state: 'hidden' });
      await page.goto(base + '/admin/paywarr-settings');
      assert.match(page.url(), /\/admin\/setup/, 'the old address leads here');
    });
    await step('getting started: a guide stops at a wrong answer, goes back, and is taken up again without the password', async () => {
      await page.goto(base + '/admin/start', { waitUntil: 'networkidle' });
      assert.deepEqual(await page.locator('[data-c-start]').evaluateAll((all) => all.map((one) => one.dataset.cStart)), ['shop', 'media', 'product', 'payment', 'mail', 'discord']);
      const next = () => page.getByRole('button', { name: 'Next', exact: true }).click(), field = (id) => page.locator(`[id$=".${id}"]`);
      await page.locator('[data-c-start="mail"] a').click();
      await page.waitForURL(/\/admin\/start\/mail$/);
      await page.getByLabel('Gmail or Google Workspace').check();
      await next();
      await field('mail_host').waitFor();
      assert.equal(await field('mail_host').inputValue(), 'smtp.gmail.com');
      await field('mail_host').fill('127.0.0.1');
      await field('mail_port').fill('1');
      await field('mail_username').fill('shop@example.com');
      await field('mail_password').fill('not-kept');
      await next();
      await page.getByText('The mail server cannot be reached.').waitFor();
      assert.ok(await field('mail_host').isVisible(), 'a wrong answer does not go on');
      await page.getByRole('button', { name: 'Back', exact: true }).click();
      await page.getByLabel('Gmail or Google Workspace').waitFor();
      await page.getByRole('button', { name: 'Save draft' }).click();
      await page.getByText('Draft saved').first().waitFor();
      await page.goto(base + '/admin/start/mail', { waitUntil: 'networkidle' });
      await next();
      await field('mail_host').waitFor();
      assert.deepEqual([await field('mail_host').inputValue(), await field('mail_username').inputValue(), await field('mail_password').inputValue()], ['127.0.0.1', 'shop@example.com', '']);
      await page.getByRole('button', { name: 'Start over' }).click();
      await page.getByText('This is your draft.').waitFor({ state: 'detached' });
      await page.goto(base + '/admin/setup?setting=mail_host', { waitUntil: 'networkidle' });
      assert.notEqual(await field('mail_host').inputValue(), '127.0.0.1', 'nothing was saved on the way');
    });
    await step('nothing moves for people who asked for less motion', async () => {
      const still = await signIn('smoke', { reducedMotion: 'reduce' });
      await still.goto(base + '/admin/today', { waitUntil: 'networkidle' });
      assert.equal(await still.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length), 0);
    });
    await step('Theme Studio opens from the menu, with every page, in both languages, on a computer and a phone', async () => {
      const lost = [];
      const watch = (r) => { if (r.status() >= 400) lost.push(`${r.status()} ${decodeURI(r.url())}`); };
      const popped = (p) => lost.push(`a window: ${decodeURI(p.url())}`);
      page.on('response', watch);
      page.context().on('page', popped);
      for (const [language, title, width] of [['da', 'Forside', 1440], ['da', 'Forside', 390], ['en', 'Front page', 390], ['en', 'Front page', 1440]]) {
        await page.setViewportSize({ width, height: 844 });
        await open('/admin/today');
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.evaluate((code) => document.querySelector(`[data-c-language="${code}"]`).click(), language)]).catch(() => {});
        await open('/admin/today');
        // As a person arrives: a page change without a reload.
        await page.evaluate(() => { window.before = true; document.querySelector('a[href$="/admin/theme-studio"]').click(); });
        await page.waitForURL(/theme-studio/);
        const pages = page.locator('.ts select[x-model="page"]');
        await page.waitForFunction(() => document.querySelector('iframe[title="Preview"]')?.contentDocument.body?.inert);
        assert.ok(await page.evaluate(() => window.before), 'without a reload');
        assert.equal((await pages.locator('option').first().innerText()).trim(), title);
        for (const at of await pages.locator('option').evaluateAll((all) => all.map((one) => one.value))) {
          await pages.evaluate((el, value) => { el.value = value; el.dispatchEvent(new Event('change')); }, at);
          await page.waitForFunction(() => !document.querySelector('iframe[title="Next preview"]'));
          assert.ok(await page.evaluate(() => document.querySelector('iframe[title="Preview"]').contentDocument.body.inert), at);
        }
        await shot(page, `studio-${language}-${width}`);
      }
      await open('/cart');
      assert.equal(await page.locator('main').getByText('Remove', { exact: true }).count(), 0, 'looking at the checkout buys nothing');
      page.off('response', watch);
      page.context().off('page', popped);
      assert.deepEqual(lost, [], 'no name of a page or a group is opened as an address');
    });
    await step('one thing is put off for one person, and taken back; Health says whether the shop is ready to sell', async () => {
      await open('/admin/waiting');
      const put = page.locator('.c-off', { hasText: 'Put off' });
      const before = await put.count();
      assert.ok(before > 0, 'something can be put off');
      await put.first().click();
      await page.locator('[data-when=put-off]').waitFor();
      assert.equal(await put.count(), before - 1, 'one less waits');
      await page.getByRole('button', { name: /^Take back/ }).first().click();
      await page.locator('[data-when=put-off]').waitFor({ state: 'detached' });
      assert.equal(await put.count(), before, 'it waits again');
      await page.getByRole('button', { name: /^Don't remind me/ }).first().click();
      await page.locator('[data-when=put-off]').getByText('Hidden until you take it back').waitFor();
      await page.getByRole('button', { name: /^Take back/ }).first().click();
      await page.locator('[data-when=put-off]').waitFor({ state: 'detached' });
      await open('/admin/paywarr-checks');
      assert.equal(await page.locator('[data-ready] li').count(), 6, 'six steps to a sale');
    });

    await step('the staff list says who signs in with a password only, and opens the account', async () => {
      await open('/admin/staff');
      const desk = page.locator('.c-staff li', { hasText: 'desk@example.com' });
      await desk.getByText('Password only').waitFor();
      await desk.locator('a').click();
      await page.waitForURL(/\/admin\/.*users\/\d+/);
    });
    await step('Seasons: from the Integration Center to one page where effects are chosen, planned, seen and saved', async () => {
      for (const [width, height] of [[1440, 900], [390, 844]]) {
        await page.setViewportSize({ width, height });
        const shop = async () => (await (await page.request.get(base + '/')).text()).match(/window\.PaywarrSeasons = (\{.*?\});/)?.[1];
        const tab = (name) => page.locator('.se > .fi-tabs').getByText(name, { exact: true }).click();
        const seen = (key, value) => page.waitForFunction(([key, value]) => String(document.querySelector('.se-desk iframe').contentWindow.PaywarrSeasons?.[key]) === value, [key, value]);
        await open('/admin/integrations');
        const card = page.locator('li', { has: page.getByRole('heading', { name: 'Seasons', exact: true }) });
        assert.equal(await card.getByRole('switch', { name: 'Seasons' }).getAttribute('aria-checked'), 'true');
        await card.getByRole('link', { name: 'Settings' }).click();
        await page.waitForURL('**/admin/paywarr-seasons-effects');
        await tab('Effects');
        await page.locator('.se-modes label', { hasText: 'One effect' }).click();
        await page.locator('.se-gallery button', { hasText: 'Halloween' }).click();
        await seen('effect', 'halloween');
        assert.ok(!(await shop())?.includes('halloween'), 'looking at an effect changes nothing in the shop');
        await page.locator('.se-save').getByRole('button', { name: 'Save' }).click();
        await page.locator('.se-save').waitFor({ state: 'hidden' });
        assert.ok((await shop()).includes('"effect":"halloween"'), 'saved: customers get it');
        await tab('Settings');
        await page.locator('.se').getByText('Lots', { exact: true }).click();
        await seen('amount', 'lots');
        await page.locator('.se-save').getByRole('button', { name: 'Undo' }).click();
        await seen('amount', 'normal');
        await tab('Effects');
        await page.locator('.se-modes label', { hasText: 'Off' }).click();
        await page.locator('.se-gallery button', { hasText: 'Winter' }).click();
        await page.getByRole('button', { name: 'Plan this effect' }).click();
        const form = page.locator('.fi-modal-window:visible');
        await form.getByLabel('Name (for you)').fill('Snow weekend');
        assert.equal(await form.getByLabel('Effect').inputValue().catch(() => 'winter'), 'winter');
        await form.getByRole('button', { name: 'Save' }).click();
        await page.locator('.fi-ta').getByText('Shows now').waitFor();
        await tab('Overview');
        await page.locator('.se-order li.is-on', { hasText: 'Snow weekend' }).getByText('Decides now').waitFor();
        assert.ok((await shop()).includes('"effect":"winter"'), 'a planned effect comes before the usual one');
        await shot(page, `seasons-${width}`);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'too wide');
        await tab('Schedule');
        assert.ok(await page.locator('.se-year [data-planned][data-effect=winter]').count() >= 7, 'the year shows it');
        await page.locator('.fi-ta-row, .fi-ta tr', { hasText: 'Snow weekend' }).getByRole('button', { name: 'Delete' }).click();
        await page.locator('.fi-modal-window:visible').getByRole('button', { name: /Confirm|Delete/ }).click();
        await page.locator('.fi-ta', { hasText: 'Snow weekend' }).waitFor({ state: 'detached' });
        await tab('Effects');
        await page.locator('.se-modes label', { hasText: 'Automatic' }).click();
        await page.locator('.se-save').getByRole('button', { name: 'Save' }).click();
        await page.locator('.se-save').waitFor({ state: 'hidden' });
      }
      // Paymenter's own page for the module has the switch and the way here, and saving it keeps what was set.
      await page.setViewportSize({ width: 1440, height: 900 });
      await open('/admin/paywarr-seasons-effects?tab=settings');
      await page.locator('.se').getByText('Calm', { exact: true }).click();
      await page.locator('.se-save').getByRole('button', { name: 'Save' }).click();
      await page.locator('.se-save').waitFor({ state: 'hidden' });
      await page.getByRole('link', { name: 'Open the module' }).click();
      await page.getByRole('link', { name: 'Open Seasons' }).waitFor();
      assert.equal(await page.locator('main select').count(), 0, 'no second set of the same settings');
      await page.getByRole('button', { name: 'Save changes' }).click();
      await page.getByText('Saved', { exact: true }).first().waitFor();
      await page.getByRole('link', { name: 'Open Seasons' }).click();
      await page.waitForFunction(() => document.querySelector('.se-desk iframe')?.contentWindow.PaywarrSeasons?.amount === 'calm');
    });
    await step('on a phone every place fits, stays clear of the bar and the status bar, and can be touched', async () => {
      const phone = await signIn('smoke', { viewport: { width: 390, height: 760 }, hasTouch: true, isMobile: true });
      shown = phone;
      await phone.goto(base + '/admin/today');
      const wide = () => phone.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      for (const url of [...await places(phone), '/admin/products/create', '/admin/coupons/create', '/admin/users/create']) {
        await phone.goto(base + url);
        assert.ok(await wide() <= 1, `${url} is too wide at 390`);
        const wrong = await phone.evaluate(async () => {
          const row = document.querySelector('.c-tabs'), tab = row?.querySelector('[aria-current]')?.getBoundingClientRect();
          if (tab && (tab.left < -1 || tab.right > innerWidth + 1 || tab.height < 43.5)) return [`the open tab: ${JSON.stringify(tab)}`];
          const main = document.querySelector('main'), seen = (e) => e.checkVisibility({ visibilityProperty: true, opacityProperty: true }) && e.getBoundingClientRect().width > 1, name = (e) => `${e.className} "${(e.textContent || e.placeholder || '').trim().slice(0, 30)}"`;
          const small = [...main.querySelectorAll('.fi-btn, .fi-tabs-item, .c-button')].filter(seen).filter((e) => e.getBoundingClientRect().height < 43.5).map((e) => 'hard to touch: ' + name(e));
          const zooms = [...main.querySelectorAll('input:not([type=checkbox], [type=radio], [type=color], [type=range], [type=file], [type=hidden]), select, textarea')].filter(seen).filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16).map((e) => 'an iPhone zooms in on: ' + name(e));
          const lists = [...main.querySelectorAll('.fi-ta-content-ctn')].filter((e) => e.scrollWidth > e.clientWidth + 1).map(() => 'a list has to be pushed sideways');
          if (document.querySelector('.ts-switch')) return [...small, ...lists]; // Theme Studio has the whole window.
          scrollTo(0, document.documentElement.scrollHeight); await new Promise((done) => { requestAnimationFrame(() => requestAnimationFrame(done)); setTimeout(done, 1000); }); // A page that is not drawn gives no frame.
          const end = Math.max(0, ...[...main.querySelectorAll('button, a, input, select, p, td, h2, h3, label')].filter(seen).map((e) => e.getBoundingClientRect().bottom)), bar = document.querySelector('.c-bar').getBoundingClientRect().top;
          return [...small, ...zooms, ...lists, ...(end > bar ? [`the page ends ${Math.round(end - bar)} px under the bar`] : []), ...(document.elementFromPoint(12, 4)?.closest('.c-top') ? [] : ['the page shows under the status bar'])];
        });
        assert.deepEqual(wrong, [], url);
        await phone.setViewportSize({ width: 320, height: 640 });
        assert.ok(await wide() <= 1, `${url} is too wide at 320`);
        await phone.setViewportSize({ width: 390, height: 760 });
      }

      // The notch and the home bar.
      await phone.goto(base + '/admin/paywarr-at-risk');
      assert.match(await phone.locator('meta[name=viewport]').last().getAttribute('content'), /viewport-fit=cover/);
      await phone.addStyleTag({ content: 'html:root { --c-safe-t: 47px; --c-safe-b: 34px }' });
      const edges = await phone.evaluate(() => [document.querySelector('.c-top .c-menu').getBoundingClientRect().top, innerHeight - document.querySelector('.c-bar a').getBoundingClientRect().bottom]);
      assert.ok(edges[0] >= 47 && edges[1] >= 34, `the edges: ${edges}`);

      // A long explanation opens and closes.
      const about = phone.locator('.fi-header-subheading'), low = (await about.boundingBox()).height;
      await phone.getByRole('button', { name: 'Read more' }).first().click();
      assert.ok((await about.boundingBox()).height > low + 20);
      await phone.getByRole('button', { name: 'Show less' }).first().click();
      assert.equal((await about.boundingBox()).height, low);
      await shot(phone, 'phone-explained');

      // Filters are a sheet over the bar, and so is a dialog, with its buttons in view.
      await phone.goto(base + '/admin/services/services');
      await phone.locator('.fi-ta-filters-dropdown button').first().click();
      const sheet = phone.locator('.fi-ta-filters-dropdown .fi-dropdown-panel').first();
      await sheet.waitFor();
      await phone.waitForTimeout(400);
      let box = await sheet.boundingBox();
      assert.deepEqual([box.x, box.width, Math.round(box.y + box.height)], [0, 390, 760]);
      assert.ok(await phone.evaluate(() => !!document.elementFromPoint(195, 740).closest('.fi-dropdown-panel')), 'the bar lies over the filters');
      await shot(phone, 'phone-filters');
      await phone.goto(base + '/admin/paywarr-seasons-event-cards');
      await phone.getByRole('button', { name: 'New event card' }).first().click();
      const dialog = phone.locator('.fi-modal-open .fi-modal-window');
      await dialog.waitFor();
      await phone.waitForTimeout(500);
      box = await dialog.boundingBox();
      const save = await dialog.getByRole('button', { name: 'Save', exact: true }).boundingBox();
      assert.ok(box.y >= 20 && Math.round(box.y + box.height) === 760 && save.y + save.height <= 760, JSON.stringify([box, save]));

      // The bar makes room for the keyboard, and what saves a form stays in view.
      await phone.goto(base + '/admin/setup');
      await phone.waitForTimeout(800);
      const bar = phone.locator('.c-bar'), name = phone.locator('[data-c-field="data.company_name"] input'), was = await name.inputValue();
      await name.fill('Another name');
      assert.equal(await bar.isVisible(), false);
      await phone.evaluate(() => document.activeElement.blur());
      assert.equal(await bar.isVisible(), true);
      const saving = phone.locator('[data-c-set-save]');
      await saving.waitFor();
      const kept = await saving.boundingBox();
      assert.ok(kept.y + kept.height <= (await bar.boundingBox()).y, 'Save is out of sight');
      await name.fill(was);
      await saving.waitFor({ state: 'hidden' });

      // A chosen value that is too long is written out under its field.
      await phone.goto(base + '/admin/coupons/create');
      const long = 'A discount on the price and on the setup fee, for every product in the shop';
      await phone.evaluate((text) => { const s = document.querySelector('.fi-input-wrp select'); s.selectedOptions[0].textContent = text; s.dispatchEvent(new Event('change', { bubbles: true })) }, long);
      assert.equal(await phone.locator('.fi-input-wrp[data-c-full]').first().getAttribute('data-c-full'), long);
      await phone.context().close();
      shown = page;
    });
    await step('Crimson saves a draft from a freshly opened mobile editor', async () => {
      const studio = await signIn('smoke', { viewport: { width: 390, height: 760 } });
      shown = studio;
      try {
        await studio.goto(base + '/admin/theme-studio?design=paywarr-crimson', { waitUntil: 'networkidle' });
        assert.equal(await studio.getByLabel('Design', { exact: true }).inputValue(), 'paywarr-crimson');
        await studio.getByRole('button', { name: 'Save draft', exact: true }).click();
        await studio.getByRole('heading', { name: /^Draft saved[.]/ }).waitFor();
        await studio.reload({ waitUntil: 'networkidle' });
        await studio.getByText('Draft without changes', { exact: true }).waitFor();
      } finally {
        await studio.context().close();
        shown = page;
      }
    });
    await step('the classic admin is one choice away, and back', async () => {
      await open('/admin?shell=classic');
      assert.equal(await page.locator('.c-shell').count(), 0);
      assert.ok(await page.locator('.fi-sidebar').count());
      await open('/admin/money');
      assert.equal(new URL(page.url()).pathname, '/admin');
      await open('/admin/products/create');
      assert.equal(new URL(page.url()).pathname, '/admin/products/create');
      await open('/admin?shell=console');
      assert.equal(new URL(page.url()).pathname, '/admin/today');
    });
    assert.deepEqual(errors, []);
    console.log('Paywarr Console passed');
  } finally {
    await browser.close();
  }
})().catch((error) => { console.error(error); process.exit(1); });
