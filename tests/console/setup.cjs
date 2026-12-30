// Setting a shop up from nothing in a real Paymenter (tests/overlay/run.sh setup): two of the same integration, a media
// server, a product with what it lacks added beside it, an option, and the shop put in order. STUB is where
// tests/stub_server.py answers as Sonarr, Radarr and Jellyfin.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium, webkit } = require('playwright');

const base = process.env.BASE;
const stub = process.env.STUB;
const shots = process.env.PAYWARR_CONSOLE_SHOTS;

(async () => {
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const errors = [];
  // Tall, so that what is dragged and where it goes are both on the screen.
  const signIn = async (who, where = browser, options = { viewport: { width: 1440, height: 1700 } }) => {
    const context = await where.newContext(options);
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    page.on('pageerror', (e) => errors.push(`${page.url()}: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url()}`); });
    // What the page still waits for; a page that is left never hears of it.
    const waits = page.waits = new Set();
    page.on('request', (r) => { if (r.url().endsWith('/update')) waits.add(r); });
    for (const end of ['requestfinished', 'requestfailed']) page.on(end, (r) => waits.delete(r));
    page.on('framenavigated', (frame) => { if (frame === page.mainFrame()) waits.clear(); });
    await page.goto(base + '/login');
    await page.fill('input[type=email]', `${who}@example.com`);
    await page.fill('input[type=password]', 'Smoke-pass-12345');
    await page.click('form button[type=submit]');
    await page.waitForURL((url) => url.pathname !== '/login');
    return page;
  };
  let page;
  const shot = async (name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await page.screenshot({ path: path.join(shots, `${name}.png`), fullPage: true }); } };
  const step = async (name, run) => {
    try { await run(); } catch (error) {
      await shot('failed');
      console.error(`FAIL ${name}`, await page.evaluate(() => [location.href, ...[...document.querySelectorAll('.fi-no, .fi-fo-field-wrp-error-message, .c-test')].map((e) => e.innerText)]).catch(() => 'the page is gone'), errors);
      throw error;
    }
    console.log(`ok ${name}`);
  };
  try {
    page = await signIn('smoke');
    const open = (url) => page.goto(base + url, { waitUntil: 'networkidle' });
    // "networkidle" is past for good once a page has loaded, so a slow server's answers are waited for by themselves.
    const settle = async () => {
      await page.waitForLoadState('networkidle');
      for (let quiet = 0, left = 400; quiet < 8 && left > 0; left--) { await page.waitForTimeout(50); quiet = page.waits.size ? 0 : quiet + 1; }
    };
    const field = (name) => page.locator(`[id$="${name}"]:visible`).first();
    const panel = page.locator('.fi-modal-window:visible');
    // The card and not its hidden circle, so that a panel still on its way in is waited for.
    const card = (value, where = page) => where.locator('.c-cards label', { has: page.locator(`input[value=${value}]`) });
    const press = (name, where = page) => where.getByRole('button', { name, exact: true }).last().click();
    const next = async (step) => { await press('Next'); await page.locator('.fi-sc-wizard-header-step.fi-active', { hasText: step }).waitFor(); await settle(); };
    const closed = async () => { await panel.waitFor({ state: 'hidden' }); await settle(); };

    // A saved key stays with its address, or whoever may edit could have it sent to a machine of their own.
    const sameHome = async (address) => {
      await field(address).fill('http://elsewhere.example:8096');
      await page.getByRole('button', { name: /^Save/ }).first().click();
      await page.getByText('The address is new. Enter the key for it too.').first().waitFor();
      await page.reload({ waitUntil: 'networkidle' });
      await settle();
      assert.ok((await field(address).inputValue()).startsWith(stub), 'the address was not saved');
    };
    await step('two Sonarrs are connected, tested, copied and deleted', async () => {
      const add = async (name, url, key) => { await field('.name').fill(name); await field('sonarr_url').fill(stub + url); await field('sonarr_api_key').fill(key); };
      await open('/admin/integrations');
      await page.getByRole('link', { name: 'Add integration' }).first().click();
      await page.getByPlaceholder('Find an integration').fill('sona');
      await page.locator('.c-pick li', { hasText: 'Sonarr' }).locator('a').click();
      await page.waitForURL(/integrations\/sonarr/);
      await add('Sonarr 1080p', '/sonarr', 'nope');
      await press('Next');
      await page.locator('.c-ask .c-test[data-tone=bad]').waitFor();
      await field('sonarr_api_key').fill('arr-key');
      await press('Next');
      await page.locator('.c-review:visible').waitFor();
      assert.ok(!(await page.locator('.c-review').innerText()).includes('arr-key'), 'the key is in the summary');
      await press('Save and turn on');
      await page.waitForURL(/integrations$/);
      await open('/admin/integrations/sonarr?new=1');
      await add('Sonarr 4K', '/sonarr4k', 'arr-key');
      await press('Next');
      await page.getByText('Used wherever nothing else is chosen.').waitFor();
      await press('Next');
      await page.locator('.c-review:visible').waitFor();
      await press('Save and turn on');
      await page.waitForURL(/integrations$/);
      const row = page.locator('li[wire\\:key="connection:sonarr:2"]');
      await row.getByRole('button', { name: /More for/ }).click();
      await row.getByRole('button', { name: 'Make it the default' }).click();
      await row.locator('.c-word', { hasText: 'Default' }).waitFor();
      await shot('integrations');
      await row.getByRole('button', { name: /More for/ }).click();
      await row.getByRole('button', { name: 'Duplicate' }).click();
      await page.waitForURL(/sonarr-3/);
      await settle();
      assert.ok(!(await page.content()).includes('arr-key'), 'the key is in the page');
      await sameHome('sonarr_url');
      await press('Delete');
      await panel.getByRole('button', { name: /Confirm|Delete/ }).click();
      await page.waitForURL(/integrations$/);
      await settle();
      assert.equal(await page.locator('li[wire\\:key^="connection:sonarr"]').count(), 2);
    });
    await step('a saved secret is never shown, is kept by an empty save, and goes with its connection', async () => {
      await open('/admin/integrations/alerts');
      const secret = field('alert_webhook');
      assert.equal(await secret.getAttribute('autocomplete'), 'new-password');
      await secret.fill('https://discord.com/api/webhooks/1/stray-password');
      // Discord does not know this address, so the guide says so and goes on only when told to.
      await press('Next');
      await page.locator('.c-anyway input').check();
      await settle();
      await press('Next');
      await page.locator('.c-review:visible').waitFor();
      assert.ok(!(await page.locator('.c-review').innerText()).includes('stray-password'), 'the secret is in the summary');
      await press('Save and turn on');
      await page.waitForURL(/integrations$/);
      for (let i = 0; i < 2; i++) {
        await open('/admin/integrations/alerts');
        assert.equal(await secret.inputValue(), '');
        assert.ok(await secret.evaluate((el) => el.placeholder), 'the field says that a value is saved');
        assert.ok(!(await page.content()).includes('stray-password'), 'the secret is in the page');
        await press('Save');
        await page.getByText('Saved', { exact: true }).last().waitFor();
      }
      await press('Delete');
      await panel.getByRole('button', { name: /Confirm|Delete/ }).click();
      await page.waitForURL(/integrations$/);
      assert.equal((await page.request.get(base + '/admin/integrations/nothing')).status(), 404);
    });
    await step('a media server is set up, kept and copied', async () => {
      await open('/admin/integrations?add=1');
      await page.locator('.c-pick a', { hasText: 'Jellyfin' }).click();
      // The type is chosen already, so it opens on the connection; Back still leads to it.
      await page.locator('.fi-sc-wizard-header-step.fi-active', { hasText: 'Connection' }).waitFor();
      await press('Back');
      await page.locator('.c-cards').waitFor();
      assert.ok(await page.locator('.c-cards input[value=jellyfin]').isChecked());
      await next('Connection');
      await field('settings.host').fill(stub + '/jellyfin');
      await field('settings.public_url').fill('https://watch.example.com');
      await field('settings.api_key').fill('wrong');
      await press('Next');
      await page.locator('.c-ask .c-test[data-tone=bad]').waitFor();
      await field('settings.api_key').fill('jf-key');
      await press('Next');
      await page.getByLabel('Movies').check();
      await press('Next');
      await settle();
      await press('Next');
      await page.getByLabel('Customers at most').fill('25');
      for (let i = 0; i < 6 && !await page.locator('.c-review:visible').count(); i++) { await press('Next'); await settle(); }
      await shot('media-server');
      await press('Create');
      await page.waitForURL(/servers\/\d+/);
      await page.locator('.c-stand[data-tone=good]').waitFor();
      assert.ok(!(await page.content()).includes('jf-key'), 'the key is in the page');
      await page.getByLabel('Customers at most').fill('30');
      await page.getByRole('button', { name: /Save/ }).first().click();
      await page.getByText('Saved', { exact: true }).first().waitFor();
      await page.reload({ waitUntil: 'networkidle' });
      assert.equal(await page.getByLabel('Customers at most').inputValue(), '30');
      assert.ok(await page.getByLabel('Movies').isChecked());
      await sameHome('settings.host');
      await press('Duplicate');
      await press('Confirm', panel);
      await page.getByRole('heading', { name: 'Jellyfin copy' }).waitFor();
    });
    await step('Next takes a press at a person’s pace, and two presses are one step', async () => {
      // Leaving the name asks the server for the address. Slowly here, so the press ends before the answer.
      await page.route(/\/update$/, async (route) => { await new Promise((done) => setTimeout(done, 400)); await route.continue(); });
      await open('/admin/categories/create');
      const active = page.locator('.fi-sc-wizard-header-step.fi-active');
      await field('form.name').fill('Quick');
      const button = await page.getByRole('button', { name: 'Next', exact: true }).last().boundingBox();
      for (const wait of [0, 500]) { // The second press comes while Next itself is asking.
        await page.waitForTimeout(wait);
        await page.mouse.click(button.x + button.width / 2, button.y + button.height / 2, { delay: 100 });
      }
      await active.filter({ hasText: 'What customers read' }).waitFor();
      await page.waitForTimeout(1500);
      assert.match(await active.innerText(), /What customers read/);
      await page.unroute(/\/update$/);
    });
    await step('a product is made with its category, server and option beside it, as a draft and to the end', async () => {
      await open('/admin/products/create');
      await field('form.name').fill('Household');
      await field('form.slug').click();
      await settle();
      assert.equal(await field('form.slug').inputValue(), 'household');
      await next('Category and type');
      await press('New category');
      await panel.waitFor();
      await settle();
      await panel.locator('input[id$="name"]').fill('Films');
      await panel.locator('input[id$="slug"]').click();
      await settle();
      await panel.locator('.tiptap').first().fill('Watch at home');
      await page.waitForTimeout(600);
      await press('Create', panel);
      await closed();
      await next('Prices');
      await field('price').fill('79');
      await next('Servers and integrations');
      await press('Connect a media server');
      await panel.waitFor();
      await card('jellyfin', panel).click();
      await settle();
      await panel.locator('input[id$="name"]').fill('Cinema');
      await panel.locator('input[id$="host"]').fill(stub + '/jellyfin');
      await panel.locator('input[id$="public_url"]').fill('https://watch.example.com');
      await panel.locator('input[id$="api_key"]').fill('jf-key');
      await press('Test and save', panel);
      await closed();
      await next('Terms');
      await next('Access');
      await page.getByLabel('Movies').check();
      await page.getByLabel('Extra users: at most').fill('3');
      await next('Options');
      await press('New option');
      await panel.waitFor();
      await settle();
      await card('extra_users', panel).click();
      await settle();
      await press('Add the usual choices', panel);
      await settle();
      const prices = panel.locator('input[id$="price"]');
      assert.equal(await prices.count(), 3, 'a price for each extra user');
      for (let i = 0; i < 3; i++) await prices.nth(i).fill(String(20 * (i + 1)));
      await press('Create', panel);
      await closed();
      assert.equal(await page.locator('.c-choices li').count(), 4);
      await press('Save draft');
      await page.getByText('Draft saved').waitFor();
      await open('/admin/catalog');
      await page.locator('.c-drafts a').click();
      await page.waitForURL(/draft=/);
      await settle();
      assert.equal(await field('form.name').inputValue(), 'Household');
      assert.ok(!(await page.content()).includes('jf-key'), 'the key is in the draft');
      for (const at of ['Category and type', 'Prices', 'Servers and integrations', 'Terms', 'Access', 'Options', 'Appearance', 'Availability', 'Look it over']) await next(at);
      assert.match(await page.locator('.c-review').innerText(), /Cinema/);
      await shot('product');
      await press('Create');
      await page.waitForURL(/products\/\d+/);
      await page.reload({ waitUntil: 'networkidle' });
      for (let i = 0; i < 2; i++) {
        await page.locator('label', { hasText: 'Movies' }).locator('input:checked').waitFor(); // The library is kept.
        await settle();
        assert.equal(await page.getByLabel('Extra users: at most').inputValue(), '3');
        assert.equal(await page.locator('.c-choices li').count(), 4);
        await page.getByRole('button', { name: /Save/ }).first().click();
        await page.getByText('Saved', { exact: true }).first().waitFor();
        await page.reload({ waitUntil: 'networkidle' });
      }
      await open('/admin/catalog');
      assert.equal(await page.locator('.c-drafts').count(), 0, 'the draft is finished');
    });
    await step('an option takes only what the integration reads', async () => {
      await open('/admin/config-options/create');
      // A name of the shop's own is still taken, and says so.
      await card('other', page).click();
      await field('env_variable').fill('my_own_name');
      await field('env_variable').blur();
      await page.getByText('Not a name Paywarr knows.').waitFor();
      await card('extra_users', page).click();
      await settle();
      await next('What customers read');
      assert.equal(await field('form.name').inputValue(), 'Extra users');
      await next('The choices');
      await field('.name').fill('Two more');
      assert.ok((await page.locator('datalist option').evaluateAll((all) => all.map((one) => one.value))).includes('2'), 'values are offered');
      await field('env_variable').fill('two');
      await field('price').fill('5');
      await press('Next');
      await page.getByText('Use a whole number, 0 or more.').waitFor();
      await settle();
      await field('env_variable').fill('2');
      await next('Where it is used');
      await next('Look it over');
      await press('Create');
      await page.waitForURL(/config-options\/\d+/);
    });
    await step('the shop is put in order by dragging and from the menus', async () => {
      const shelf = (name) => page.locator('.c-shelf').filter({ has: page.locator(':scope > .c-shelf-head h3').getByText(name, { exact: true }) }).last();
      const head = (name) => shelf(name).locator(':scope > .c-shelf-head');
      const goods = (name) => shelf(name).locator(':scope > .c-goods strong').allInnerTexts();
      const top = () => page.locator('.is-top > .c-shelf > .c-shelf-head h3').allInnerTexts();
      const more = async (name, what) => { await head(name).getByRole('button', { name: `More for ${name}`, exact: true }).click(); await head(name).locator('.c-pop:visible').getByText(what, { exact: true }).click(); await settle(); };
      const make = async (name) => {
        await panel.waitFor();
        await settle();
        await panel.locator('input[id$="name"]').fill(name);
        await panel.locator('input[id$="slug"]').click();
        await settle();
        await panel.locator('.tiptap').first().fill(`All about ${name}`);
        await page.waitForTimeout(600);
        await press('Create', panel);
        await closed();
      };
      // A browser tells of a drag many times a second; here each move is one, and the lists need time to make room.
      const drag = async (from, to, y) => {
        const a = await from.boundingBox(), b = await to.boundingBox();
        await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
        await page.mouse.down();
        await page.mouse.move(a.x + a.width / 2 + 6, a.y + a.height / 2 + 6, { steps: 3 });
        await page.mouse.move(b.x + 60, b.y + y, { steps: 24 });
        for (const d of [1, 0, 1]) { await page.waitForTimeout(350); await page.mouse.move(b.x + 60 + d, b.y + y + d); }
        await page.mouse.up();
        await settle();
      };
      await open('/admin/catalog');
      for (const name of ['Extras', 'Gifts']) { await page.getByRole('button', { name: 'New category' }).first().click(); await make(name); }
      await more('Extras', 'New category inside');
      await make('Ultra HD');
      await drag(shelf('Films').locator(':scope > .c-goods .c-grip').first(), shelf('Ultra HD').locator(':scope > .c-goods'), 20);
      assert.deepEqual([await goods('Ultra HD'), await goods('Films')], [['Household'], []]);
      await drag(head('Gifts').locator('.c-grip'), page.locator('.is-top > .c-shelf').first(), 8);
      await page.reload({ waitUntil: 'networkidle' });
      assert.equal((await top())[0], 'Gifts', 'the order is kept');
      assert.deepEqual(await goods('Ultra HD'), ['Household'], 'the product is kept');
      await more('Gifts', 'Move down');
      assert.equal((await top())[1], 'Gifts');
      await more('Gifts', 'Move to…');
      await panel.locator('.fi-select-input-btn').first().click();
      await page.locator('.fi-select-input-option', { hasText: 'Extras / Ultra HD' }).click();
      await press('Move', panel);
      await closed();
      assert.equal(await shelf('Ultra HD').locator('.c-shelves h3').innerText(), 'Gifts');
      // Paymenter would follow such a ring for ever, so the server refuses it too.
      await page.evaluate(() => {
        const id = (name) => +[...document.querySelectorAll('.c-shelf')].filter((shelf) => shelf.querySelector('h3').innerText === name).pop().getAttribute('x-sortable-item');
        return Livewire.find(document.querySelector('.c-catalog').closest('[wire\\:id]').getAttribute('wire:id')).$call('put', 'category', id('Extras'), id('Gifts'), []);
      });
      await page.getByText('A category cannot be inside itself.').waitFor();
      await settle();
      assert.ok((await top()).includes('Extras'));
      const eye = shelf('Ultra HD').locator(':scope > .c-goods .c-eye');
      for (const state of ['false', 'true']) { await eye.click(); await settle(); assert.equal(await eye.getAttribute('aria-pressed'), state); }
      await head('Ultra HD').locator('h3 button').click();
      await settle();
      assert.match(await page.locator('.c-window').innerText(), /Household/);
      await shot('catalog');
      assert.match(await (await page.request.get(await page.locator('.c-window > a').getAttribute('href'))).text(), /Household/);
      await more('Extras', 'Delete');
      await page.getByText('Move what is in Extras first').waitFor();
      page.once('dialog', (dialog) => dialog.accept());
      await more('Gifts', 'Delete');
      assert.equal(await page.locator('.c-shelf h3', { hasText: 'Gifts' }).count(), 0);
    });
    await step('options are put on products together, as a set', async () => {
      await open('/admin/catalog?show=options');
      const pick = async (at, name) => { await panel.locator('.fi-select-input-btn').nth(at).click(); await page.locator('.fi-select-input-option:visible', { hasText: name }).first().click(); await panel.locator('.fi-modal-heading').click(); };
      await press('New set');
      await panel.locator('input[id$="name"]').fill('Usual');
      await pick(0, 'Extra users');
      await pick(1, 'Household');
      await press('Save', panel);
      await closed();
      await page.locator('.c-links-group h3', { hasText: 'Usual' }).waitFor();
      await shot('options');
      page.once('dialog', (dialog) => dialog.accept());
      await page.getByRole('button', { name: 'Delete Usual' }).click();
      await page.locator('.c-links-group h3', { hasText: 'Usual' }).waitFor({ state: 'detached' });
    });
    await step('who may only answer tickets reaches none of it', async () => {
      const desk = await signIn('desk');
      for (const url of ['/admin/catalog', '/admin/integrations', '/admin/integrations/sonarr', '/admin/compose/products']) assert.ok([403, 404].includes((await desk.goto(base + url)).status()), url);
    });
    assert.deepEqual(errors, []);
    if (process.env.PAYWARR_WEBKIT) {
      await step('the longest pages open on an iPhone, and answer at once', async () => {
        const safari = await webkit.launch();
        const phone = await signIn('smoke', safari, { viewport: { width: 390, height: 780 }, isMobile: true, hasTouch: true });
        for (const url of ['/admin/products/1/edit', '/admin/categories/1/edit', '/admin/setup', '/admin/catalog', '/admin/integrations']) {
          await phone.goto(base + url);
          // It froze after it was open: a second's work is a lot, ten is a page that never answers.
          for (let i = 0; i < 6; i++) {
            const began = Date.now();
            await phone.evaluate(() => 1);
            assert.ok(Date.now() - began < 3000, `${url} did not answer for ${Date.now() - began} ms`);
            await phone.waitForTimeout(300);
          }
        }
        await safari.close();
      });
    }
  } finally {
    await browser.close();
  }
})().catch((error) => { console.error(error); process.exit(1); });
