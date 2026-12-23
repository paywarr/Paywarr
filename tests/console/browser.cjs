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
  const step = async (name, run) => {
    try { await run(); } catch (error) {
      const seen = shown && await shown.evaluate(() => [location.href, ...[...document.querySelectorAll('.fi-no, .fi-fo-field-wrp-error-message, input[id$="value"]')].map((e) => e.value ?? e.innerText)]).catch(() => 'the page is gone');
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
      assert.ok(all.length > 60, `only ${all.length} places`);
      for (const url of all) {
        const answer = await page.goto(base + url);
        assert.equal(answer.status(), 200, url);
        assert.equal(await page.locator('.c-shell').count(), 1, `${url} is outside the console`);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${url} is too wide`);
      }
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
    for (const [language, title, first] of [['en', 'New product', 'What it is'], ['da', 'Nyt produkt', 'Hvad det er']]) {
      await step(`a product is asked for in all its steps (${language})`, async () => {
        await open('/admin/today');
        await page.evaluate(`window.Livewire.find(${calls}).$call('prefer', 'language', '${language}')`);
        await open('/admin/products/create');
        assert.match(page.url(), /\/admin\/compose\/products$/);
        assert.equal((await page.locator('.c-guided h1').innerText()).trim(), title);
        const steps = (await page.locator('.fi-sc-wizard-header-step-label').allInnerTexts()).map((s) => s.trim());
        assert.equal(steps.length, 5, steps.join());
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
      await page.locator('input[id$="value"]').fill('20');
      await page.getByRole('button', { name: 'Save changes' }).click();
      await page.getByText('Saved', { exact: true }).waitFor();
      await page.reload({ waitUntil: 'networkidle' });
      assert.equal(Number(await page.locator('input[id$="value"]').inputValue()), 20);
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
    await step('a role sees and opens only its own', async () => {
      const desk = await signIn('desk');
      await desk.goto(base + '/admin/today');
      const mine = await places(desk);
      assert.ok(mine.includes('/admin/tickets') && !mine.some((url) => /products|gateways|settings|money/.test(url)), mine.join());
      assert.doesNotMatch(await desk.locator('.c-content').innerText(), /[$€£]\s?\d/, 'amounts');
      for (const url of ['/admin/money', '/admin/integrations', '/admin/setup', '/admin/compose/products', '/admin/compose/products/1', '/admin/compose/users/1', '/admin/compose/nothing']) {
        assert.ok([403, 404].includes((await desk.request.get(base + url)).status()), `${url} is open to the ticket desk`);
      }
      const shopper = await signIn('customer');
      assert.ok([403, 404].includes((await shopper.request.get(base + '/admin/today')).status()), 'a customer opens the console');
    });
    await step('nothing moves for people who asked for less motion', async () => {
      const still = await signIn('smoke', { reducedMotion: 'reduce' });
      await still.goto(base + '/admin/today', { waitUntil: 'networkidle' });
      assert.equal(await still.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length), 0);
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
