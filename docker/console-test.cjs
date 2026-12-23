// Which admin staff get: PAYWARR_SHELL=classic (Paywarr Console off) or console (on). Used by docker/smoke-test.sh.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.BASE;
const shell = process.env.PAYWARR_SHELL;
(async () => {
  assert.ok(['classic', 'console'].includes(shell), 'PAYWARR_SHELL');
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    const errors = [];
    page.on('response', (r) => r.status() >= 400 && errors.push(`${r.status()} ${r.url()}`));
    page.on('pageerror', (e) => errors.push(e.message));
    const is = async (wanted) => {
      assert.equal(await page.locator('.c-shell').count(), wanted === 'console' ? 1 : 0);
      assert.equal(await page.locator('link[href*="paywarr-console"]').count() > 0, wanted === 'console');
      if (wanted === 'classic') assert.ok(await page.locator('.fi-sidebar').count());
    };
    const open = async (path) => { await page.goto(base + path, { waitUntil: 'networkidle' }); return new URL(page.url()).pathname; };
    await page.goto(base + '/login');
    await page.fill('input[type=email]', 'smoke@example.com');
    await page.fill('input[type=password]', 'Smoke-pass-12345');
    await Promise.all([page.waitForURL((u) => u.pathname !== '/login'), page.click('form button[type=submit]')]);
    assert.equal(await open('/admin'), shell === 'console' ? '/admin/today' : '/admin');
    await is(shell);
    await open('/admin/paywarr-settings');
    await is(shell);
    assert.equal(await open('/admin/products/create'), shell === 'console' ? '/admin/compose/products' : '/admin/products/create');
    await is(shell);
    if (shell === 'console') {
      await open('/admin?shell=classic');
      await is('classic');
      assert.equal(await open('/admin?shell=console'), '/admin/today');
      await is('console');
    }
    assert.deepEqual(errors, []);
    console.log(`The admin is the ${shell} one`);
  } finally {
    await browser.close();
  }
})().catch((error) => { console.error(error); process.exit(1); });
