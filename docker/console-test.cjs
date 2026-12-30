// Which admin staff get: PAYWARR_SHELL=classic (Paywarr Console off) or console (on). Used by docker/smoke-test.sh.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.BASE;
const shell = process.env.PAYWARR_SHELL;
(async () => {
  assert.ok(['classic', 'console'].includes(shell), 'PAYWARR_SHELL');
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  try {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    const errors = [];
    page.on('response', (r) => r.status() >= 400 && errors.push(`${r.status()} ${r.url()}`));
    page.on('pageerror', (e) => errors.push(e.message));
    const is = async (wanted) => {
      assert.equal(await page.locator('.c-shell').count(), wanted === 'console' ? 1 : 0);
      assert.equal(await page.locator('link[href*="paywarr-console"]').count() > 0, wanted === 'console');
      if (wanted === 'classic') assert.ok(await page.locator('.fi-sidebar').count());
    };
    const open = async (path) => { await page.goto(base + path, { waitUntil: 'networkidle' }); return new URL(page.url()).pathname; };
    const signIn = async () => {
      await page.goto(base + '/login');
      await page.fill('input[type=email]', 'smoke@example.com');
      await page.fill('input[type=password]', 'Smoke-pass-12345');
      await Promise.all([page.waitForURL((u) => u.pathname !== '/login'), page.click('form button[type=submit]')]);
    };
    await signIn();
    assert.equal(await open('/admin'), shell === 'console' ? '/admin/today' : '/admin');
    await is(shell);
    await open('/admin/paywarr-settings');
    await is(shell);
    assert.equal(await open('/admin/products/create'), shell === 'console' ? '/admin/compose/products' : '/admin/products/create');
    await is(shell);
    if (shell === 'console') {
      // Choosing the provider of a payment method refreshes Paymenter's own form, which the guide has split into steps.
      await open('/admin/gateways/create');
      await page.locator('.fi-select-input-btn:visible').first().click();
      await page.getByRole('option', { name: 'Mollie' }).click();
      await page.locator('[id$=".name"]').fill('Cards');
      await page.getByRole('button', { name: 'Next', exact: true }).click();
      await page.locator('[id$=".settings.api_key"]').waitFor();
      await open('/admin?shell=classic');
      await is('classic');
      // The choice is the person's: still there after signing in again, also for a page of the console's own.
      await page.context().clearCookies();
      await signIn();
      assert.equal(await open('/admin/today'), '/admin');
      await is('classic');
      // Back again from the classic admin's own menu, and that is remembered too.
      await page.click('.fi-user-menu button');
      await Promise.all([page.waitForURL((u) => u.pathname === '/admin/today'), page.click('.fi-user-menu a[href*="shell=console"]')]);
      await is('console');
      await page.context().clearCookies();
      await signIn();
      assert.equal(await open('/admin'), '/admin/today');
      // Changing the look keeps the page.
      assert.equal(await open('/admin/paywarr-settings?shell=classic'), '/admin/paywarr-settings');
      await is('classic');
      assert.equal(await open('/admin/paywarr-settings?shell=console'), '/admin/paywarr-settings');
      await is('console');
      // Both ways from the menus, on a computer and on a phone: at once, as a new document, and nothing before the click is done.
      const way = async (menu, link, wanted) => {
        await page.evaluate(() => { window.before = true; });
        await page.locator(menu).first().click();
        const choice = page.locator(link);
        await choice.hover();
        await page.mouse.down();
        await page.waitForTimeout(400);
        await page.mouse.move(5, 600);
        await page.mouse.up();
        await page.reload({ waitUntil: 'networkidle' });
        await is(wanted === 'console' ? 'classic' : 'console');
        await page.evaluate(() => { window.before = true; });
        await page.locator(menu).first().click();
        await Promise.all([page.waitForFunction(() => !window.before && document.readyState === 'complete'), choice.click()]);
        await is(wanted);
      };
      for (const width of [1280, 390]) {
        await page.setViewportSize({ width, height: 844 });
        await way('.c-me > button[aria-label="Your menu"]', '.c-me a[href*="shell=classic"]', 'classic');
        await way('.fi-user-menu button', '.fi-user-menu a[href*="shell=console"]', 'console');
      }
      // Chosen in another tab: the next page change here is a whole new page too, without the other look's styles.
      await page.setViewportSize({ width: 1280, height: 900 });
      for (const [wanted, link] of [['classic', '.c-rail a[href$="/admin/users"], .c-rail a[href*="/admin/"]'], ['console', '.fi-sidebar a[href$="/admin/products"]']]) {
        const other = await page.context().newPage();
        await other.goto(`${base}/admin?shell=${wanted}`);
        await other.close();
        await page.evaluate(() => { window.before = true; });
        await page.locator(link).last().click();
        await page.waitForFunction(() => !window.before && document.readyState === 'complete');
        await is(wanted);
      }
    }
    assert.deepEqual(errors, []);
    console.log(`The admin is the ${shell} one`);
  } finally {
    await browser.close();
  }
})().catch((error) => { console.error(error); process.exit(1); });
