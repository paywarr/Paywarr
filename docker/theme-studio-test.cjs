// Theme Studio in the started image: who may open it, every design opens with a preview that
// only its staff member sees, a draft stays out of the shop until it is published, colors that
// are hard to read are refused, and an outdated page cannot overwrite a newer draft.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { inspect, upstream } = require('./theme-test.cjs');
// Paymenter's own bell has no name while nothing is unread, as for this staff member.
const bell = /^no name: <button class="flex flex-row items-center px-2 py-1 [^>]*open = !open/;

const { BASE: base, PAYWARR_PACK: pack } = process.env;
const studio = (design) => `${base}/admin/theme-studio?design=${design}`;

(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const open = async (email) => {
    const context = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 1440, height: 1000 } });
    await context.route((url) => url.origin !== new URL(base).origin, (route) => route.abort());
    const page = await context.newPage();
    page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${new URL(r.url()).pathname}`); });
    page.on('pageerror', (e) => errors.push(`${e.message} (${new URL(page.url()).pathname})`));
    if (email) {
      await page.goto(base + '/login', { waitUntil: 'networkidle' });
      await page.fill('input[type=email]', email);
      await page.fill('input[type=password]', 'Smoke-pass-12345');
      await page.click('form button[type=submit]');
      await page.waitForURL((url) => url.pathname !== '/login');
    }
    return page;
  };
  const shop = async (page) => {
    await page.goto(base + '/', { waitUntil: 'networkidle' });
    return { design: await page.locator('body').getAttribute('data-paywarr-theme'), headline: await page.locator('[data-pw-headline]').innerText() };
  };
  // Paymenter clears its settings cache just after it answers the save, so the next page may still be the old one.
  const published = async (page, wanted, what) => {
    for (let i = 0; i < 10; i++) {
      if (JSON.stringify(await shop(page)) === JSON.stringify(wanted)) return;
      await page.waitForTimeout(1000);
    }
    assert.deepEqual(await shop(page), wanted, what);
  };
  const button = (page, name) => page.getByRole('button', { name, exact: true });
  const said = (page, text) => page.locator('.fi-no-notification', { hasText: text }).first().waitFor();
  // One choice at a time, as a person makes them: the next one waits for the answer.
  const choose = (page, label, value) => Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/paymenter/update'), { timeout: 10000 }).catch(() => {}),
    page.getByLabel(label, { exact: true }).selectOption(value),
  ]);
  // Waits until the preview has loaded a page on which the check holds.
  const preview = (page, check, wanted) => page.waitForFunction(([source, value]) => {
    const inside = document.querySelector('iframe[title="Preview"]')?.contentWindow;
    return inside?.document.readyState === 'complete' && inside.document.body?.inert && new Function('w', 'value', `return (${source})(w, value)`)(inside, value);
  }, [check.toString(), wanted], { timeout: 20000 }).catch(async (e) => {
    const state = await page.evaluate(() => {
      const frame = document.querySelector('iframe[title="Preview"]');
      return { src: frame?.src, width: frame?.style.width, at: frame?.contentWindow.location.href, ready: frame?.contentDocument.readyState, text: frame?.contentDocument.body?.innerText.slice(0, 200) };
    });
    throw new Error(`The preview never showed ${JSON.stringify(wanted)}: ${JSON.stringify(state)}`, { cause: e });
  });
  const corners = (w, value) => w.getComputedStyle(w.document.body).getPropertyValue('--wh-radius').trim() === value;
  const confirm = (page, name) => page.locator('.fi-modal-window').getByRole('button', { name, exact: true }).click();
  try {
    const [guest, customer, admin] = [await open(), await open('customer@example.com'), await open('smoke@example.com')];
    for (const page of [guest, customer]) {
      const response = await page.goto(studio(pack));
      assert.ok(response.status() >= 400 || new URL(page.url()).pathname.endsWith('/login'), 'only staff open the studio');
    }

    const before = await shop(guest);
    assert.equal(before.design, pack);
    await admin.goto(studio(pack), { waitUntil: 'networkidle' });
    const designs = await admin.locator('select').first().evaluate((el) => [...el.options].map((o) => o.value).filter(Boolean));
    assert.ok(designs.length >= 6, `Paymenter's, Paywarr's and the four designs: ${designs}`);
    for (const design of designs) {
      const response = await admin.goto(studio(design), { waitUntil: 'networkidle' });
      assert.equal(response.status(), 200, design);
      await button(admin, 'Publish').waitFor();
      if (!design.startsWith('paywarr')) continue;
      // Every Paywarr design with the shape fields changed: the preview follows, and stays readable and inside the frame.
      await choose(admin, 'Corners of cards and panels', 'square');
      await preview(admin, corners, '0px');
      await choose(admin, 'Space in and between the dashboard\'s membership cards', 'roomy');
      await preview(admin, (w, value) => w.getComputedStyle(w.document.body).getPropertyValue('--pw-dash-card-padding').trim() === value, '28px 30px');
      await choose(admin, 'Headline on the front page and dashboard', 'serif');
      await preview(admin, (w, value) => w.getComputedStyle(w.document.querySelector('h1')).fontFamily.startsWith(value), 'Georgia');
      await choose(admin, 'Dashboard layout', 'board');
      for (const [view, path] of [['home', '/'], ['dashboard', '/dashboard']]) {
        await choose(admin, 'Preview', view);
        for (const width of ['390', '820', '1280']) {
          await choose(admin, 'Width', width);
          await preview(admin, (w, [at, wide, theme]) => w.location.pathname === at && w.innerWidth === wide && w.document.body.dataset.paywarrTheme === theme, [path, Number(width), design]);
          const frame = await (await admin.locator('iframe[title="Preview"]').elementHandle()).contentFrame();
          await frame.waitForLoadState('networkidle');
          if (view === 'dashboard') assert.equal(await frame.locator('.hub-arranged-board .hub-block').count(), 5, `${design}: the layout in the preview`);
          for (const what of (await frame.evaluate(inspect)).filter((found) => !upstream.test(found) && !bell.test(found))) errors.push(`${design} ${path} ${width}px in the preview: ${what}`);
        }
      }
    }
    // A part that is not on the design's list is refused.
    await admin.getByLabel('Front page: headline').evaluate((el) => window.Livewire.find(el.closest('[wire\\:id]').getAttribute('wire:id')).set('data.dashboard_blocks', ['summary', 'layouts.app']));
    await button(admin, 'Save draft').click();
    await said(admin, 'Not saved: check these fields');
    // The preview belongs to the staff member, and to addresses that ask for it.
    await choose(admin, 'Preview', 'home');
    await preview(admin, (w, value) => w.location.pathname === value, '/');
    const address = await admin.locator('iframe[title="Preview"]').getAttribute('src');
    assert.equal((await shop(admin)).design, pack, 'staff see the shop\'s own design outside the preview');
    await admin.goto(address, { waitUntil: 'networkidle' });
    assert.equal(await admin.locator('body').getAttribute('data-paywarr-theme'), designs.filter((d) => d.startsWith('paywarr')).pop());
    for (const page of [guest, customer]) {
      await page.goto(address, { waitUntil: 'networkidle' });
      assert.equal(await page.locator('body').getAttribute('data-paywarr-theme'), pack, 'no preview without the permission');
      assert.equal(await page.evaluate(() => document.body.inert), false);
    }
    const unknown = await admin.goto(studio('../../etc'), { waitUntil: 'networkidle' });
    assert.equal(unknown.status(), 200, 'an unknown design opens the shop\'s own');

    // A draft is kept, and stays out of the shop.
    const headline = (page) => page.getByLabel('Front page: headline');
    await admin.goto(studio(pack), { waitUntil: 'networkidle' });
    const second = await admin.context().newPage();
    await second.goto(studio(pack), { waitUntil: 'networkidle' });
    await headline(admin).fill('Draft <b>headline</b>');
    await button(admin, 'Save draft').click();
    await said(admin, 'Draft saved');
    assert.deepEqual(await shop(guest), before, 'a draft does not change the shop');
    await admin.reload({ waitUntil: 'networkidle' });
    assert.equal(await headline(admin).inputValue(), 'Draft <b>headline</b>', 'the draft is there after a reload');

    // The other page is from before that draft.
    await headline(second).fill('Outdated');
    await button(second, 'Save draft').click();
    await said(second, 'someone else changed this draft');
    await second.close();

    await button(admin, 'Discard draft').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Draft discarded');
    assert.equal(await headline(admin).inputValue(), '', 'the published values are back');

    await headline(admin).fill('Draft <b>headline</b>');
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Published');
    await published(guest, { design: pack, headline: 'Draft <b>headline</b>' }, 'published, as plain text');

    // Colors that cannot be read are named and not published; the defaults bring them back.
    const text = admin.getByLabel('Base - Text Color');
    const readable = await text.inputValue();
    await text.fill('hsl(220, 15%, 20%)');
    await text.press('Tab');
    await admin.getByRole('alert').filter({ hasText: 'Hard to read' }).waitFor();
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Not published: hard to read');
    await text.fill('red;} body{display:none');
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'must be a valid color');
    assert.deepEqual(await shop(guest), { design: pack, headline: 'Draft <b>headline</b>' }, 'nothing was published');
    await button(admin, 'Use the defaults').click();
    await said(admin, 'defaults');
    assert.equal(await text.inputValue(), readable);
    assert.equal(await headline(admin).inputValue(), '');
    await choose(admin, 'Corners of cards and panels', 'large');
    await preview(admin, corners, '22px');
    const earlier = await admin.locator('iframe[title="Preview"]').getAttribute('src');
    await choose(admin, 'Corners of cards and panels', 'square');
    await preview(admin, corners, '0px');
    // Each address keeps its own values, so a page that loads slowly cannot change a newer preview.
    const older = await admin.context().newPage();
    await older.goto(earlier, { waitUntil: 'networkidle' });
    assert.equal(await older.evaluate(() => getComputedStyle(document.body).getPropertyValue('--wh-radius').trim()), '22px');
    await older.close();
    await choose(admin, 'Corners of cards and panels', 'large');
    await preview(admin, corners, '22px');
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Published');
    await published(guest, before, 'the default headline is back');
    assert.equal(await guest.evaluate(() => getComputedStyle(document.body).getPropertyValue('--wh-radius').trim()), '22px', 'the corners are published');

    // A picture: in the preview first, in the shop when published, and gone again with the defaults.
    const picture = admin.locator('.fi-fo-field', { hasText: 'Picture behind every page' }).last();
    const behind = (w) => w.getComputedStyle(w.document.body).getPropertyValue('--pw-background').includes('/storage/');
    await picture.locator('input[type=file]').setInputFiles({ name: 'dot.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64') });
    await preview(admin, behind);
    await shop(guest);
    assert.equal(await guest.evaluate(() => getComputedStyle(document.body).getPropertyValue('--pw-background').includes('/storage/')), false, 'not in the shop yet');
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Published');
    await guest.waitForFunction(() => getComputedStyle(document.body).getPropertyValue('--pw-background').includes('/storage/') || (location.reload(), false), null, { polling: 1000 });
    const stored = await guest.evaluate(() => getComputedStyle(document.body).getPropertyValue('--pw-background').match(/"(.*)"/)[1]);
    assert.equal((await guest.request.get(new URL(stored, base).href)).status(), 200, 'customers can load the picture');

    // Settings → Theme only leads here, and saving other settings there changes nothing in the design.
    await admin.goto(base + '/admin/settings', { waitUntil: 'networkidle' });
    await admin.getByRole('tab', { name: 'Theme', exact: true }).click();
    await admin.getByRole('link', { name: 'Open Theme Studio' }).waitFor();
    assert.equal(await admin.getByLabel('Front page: headline').count(), 0, 'the design\'s fields are in one place');
    await admin.getByRole('tab', { name: 'General', exact: true }).click();
    const email = admin.locator('input[id$="system_email_address"]');
    if (await email.count() && !await email.inputValue()) await email.fill('shop@example.com');
    await button(admin, 'Save').click();
    await said(admin, 'Saved successfully');
    assert.deepEqual(await shop(guest), before, 'the design is as it was');
    assert.equal(await guest.evaluate(() => getComputedStyle(document.body).getPropertyValue('--pw-background').includes('/storage/')), true, 'and so is its picture');

    // Another design: its own values, and it becomes the shop's when asked to.
    await admin.goto(studio('paywarr'), { waitUntil: 'networkidle' });
    await headline(admin).fill('Other design');
    await button(admin, 'Publish').click();
    await confirm(admin, 'Confirm');
    await said(admin, 'Published');
    assert.equal((await shop(guest)).design, pack, 'publishing another design\'s values keeps the shop\'s design');
    await button(admin, 'Publish').click();
    await admin.locator('.fi-modal-window').getByLabel('Also make this the shop\'s design').check();
    await confirm(admin, 'Confirm');
    await said(admin, 'Published');
    await published(guest, { design: 'paywarr', headline: 'Other design' });
    assert.deepEqual(errors, []);
  } catch (e) {
    console.error('Theme Studio:', errors.join('; '));
    throw e;
  } finally {
    await browser.close();
  }
  console.log('Theme Studio: access, preview, drafts, contrast, pictures and publishing passed');
})();
