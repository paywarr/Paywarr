// After an upgrade: the customer from before signs in, sees their subscription and invoice, and can order.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(20000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const base = process.env.BASE;
    assert.equal((await page.goto(base + '/')).status(), 200);
    assert.match(await page.locator('body').innerText(), new RegExp(process.env.UPGRADE_HEADLINE), "the shop's own headline");
    await page.goto(base + '/login');
    await page.locator('input[type=email]').fill(process.env.UPGRADE_EMAIL);
    await page.locator('input[type=password]').fill(process.env.UPGRADE_PASSWORD);
    await page.locator('form button[type=submit]').click();
    await page.waitForURL(url => url.pathname !== '/login');
    for (const path of ['/dashboard', '/services', '/invoices', '/tickets', '/account']) {
      assert.equal((await page.goto(base + path, { waitUntil: 'networkidle' })).status(), 200, path);
      if (path === '/services') assert.match(await page.locator('body').innerText(), new RegExp(process.env.UPGRADE_PRODUCT), 'the subscription is there');
    }
    await page.goto(base + process.env.UPGRADE_ORDER, { waitUntil: 'networkidle' });
    if (!page.url().endsWith('/cart')) {
      await page.locator('main [wire\\:click="checkout"]').click();
      await page.waitForURL('**/cart');
    }
    await page.locator('main [wire\\:click="checkout"]').click();
    await page.waitForURL(/\/invoices\/[^/]+$/);
    assert.deepEqual(errors, []);
    console.log('upgrade-customer-passed');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
