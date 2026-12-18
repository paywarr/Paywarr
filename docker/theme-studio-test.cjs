// Theme Studio in the started image: who may open it, every design opens, a draft stays
// out of the shop until it is published, and an outdated page cannot overwrite a newer draft.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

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
    return { design: await page.locator('body').getAttribute('data-paywarr-theme'), headline: await page.locator('.hub-intro h1').innerText() };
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
  console.log('Theme Studio: access, drafts and publishing passed');
})();
