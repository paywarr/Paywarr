// Signs in as the smoke-test admin and opens the pages; fails on any error.
const { chromium } = require('playwright');
(async () => {
  const base = process.env.BASE;
  const fresh = process.env.PAYWARR_FRESH === '1';
  const themed = process.env.PAYWARR_THEMED === '1';
  const browser = await chromium.launch();
  const page = await browser.newPage(fresh ? { viewport: { width: 390, height: 844 }, colorScheme: 'dark' } : {});
  const errors = [];
  page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url()}`); });
  page.on('pageerror', (e) => errors.push('script: ' + e.message));
  // The theme's and the admin theme's own files must all load.
  const assets = new Map();
  const watchAssets = (target) => target.on('response', (r) => {
    if (/\/paywarr(-admin)?\//.test(new URL(r.url()).pathname)) assets.set(new URL(r.url()).pathname, r.status());
  });
  watchAssets(page);
  // Colours on the page that are violet or pink (the old defaults), as "rgb(…) on <tag.class>".
  const purple = (target) => target.evaluate(() => {
    const found = new Set();
    const hue = (c) => {
      const m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/);
      if (!m || (m[4] !== undefined && Number(m[4]) < 0.15)) return null;
      const [r, g, b] = [m[1], m[2], m[3]].map((v) => v / 255);
      const max = Math.max(r, g, b), min = Math.min(r, g, b), l = (max + min) / 2, d = max - min;
      if (d < 0.12) return null;
      const s = d / (1 - Math.abs(2 * l - 1));
      if (s < 0.3) return null;
      let h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
      h = (h * 60 + 360) % 360;
      return h >= 255 && h <= 340 ? h : null;
    };
    for (const el of document.querySelectorAll('body *')) {
      const cs = getComputedStyle(el);
      for (const prop of ['color', 'backgroundColor', 'borderTopColor', 'outlineColor']) {
        if (hue(cs[prop]) !== null && el.getClientRects().length) found.add(`${cs[prop]} on ${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 2).join('.')}`);
      }
      const bg = cs.backgroundImage;
      for (const c of bg.match(/rgba?\([^)]*\)/g) || []) if (hue(c) !== null) found.add(`${c} in a gradient on ${el.tagName.toLowerCase()}`);
    }
    return [...found].slice(0, 10);
  });
  if (process.env.PAYWARR_PACK) {
    const assert = require('node:assert/strict');
    const fs = require('node:fs/promises');
    const path = require('node:path');
    const pack = process.env.PAYWARR_PACK;
    const screenshotDir = process.env.PAYWARR_THEME_SHOTS;
    const radius = (await fs.readFile(path.join(__dirname, '../theme-packs', pack, 'appearance.css'), 'utf8')).match(/--pw-dash-card-radius: ([^;]+);/)[1];
    const checkPage = async (url) => {
      const response = await page.goto(base + url, { waitUntil: 'domcontentloaded' });
      assert.equal(response?.status(), 200, pack + ' ' + url);
      assert.equal(new URL(page.url()).pathname, url, pack + ' unexpected redirect');
      assert.equal(await page.locator('body').getAttribute('data-paywarr-theme'), pack);
      const css = page.locator('link[rel="stylesheet"][href*="/' + pack + '/assets/appearance-"]');
      assert.equal(await css.count(), 1, pack + ' appearance stylesheet');
      await page.waitForFunction(theme => Array.from(document.styleSheets).some(sheet =>
        sheet.href?.includes('/' + theme + '/assets/appearance-') && sheet.cssRules.length > 0), pack);
    };
    const shot = async (name, width) => {
      if (!screenshotDir) return;
      await fs.mkdir(screenshotDir, { recursive: true });
      await page.screenshot({ path: path.join(screenshotDir, [pack, name, width].join('-') + '.png'), fullPage: true,
        // Show what appears on scrolling, and what the mail question covers.
        style: '#paywarr-ask{display:none!important}[data-pw-reveal]{opacity:1!important;translate:none!important;scale:none!important;transition:none!important}' });
    };
    try {
      await checkPage('/');
      await signIn(page, 'customer@example.com');
      for (const width of [1440, 320]) {
        await page.setViewportSize({ width, height: width === 320 ? 800 : 1000 });
        await checkPage('/dashboard');
        assert.equal(await page.locator('.pw-dash').count(), 1, pack + ' dashboard hook');
        assert.equal(await page.locator('.pw-dash-card').first().evaluate(el => getComputedStyle(el).borderTopLeftRadius),
          radius, pack + ' active theme overrides the shared card');
        assert.equal(await page.locator('.hub-dashboard-grid').count(), 1, pack + ' account summary');
        assert.ok(await page.locator('.hub-dashboard-grid a[href$="/invoices"]').isVisible(), pack + ' invoice link');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), pack + ' overflows at ' + width);
        await shot('dashboard', width);
        await checkPage('/');
        assert.equal(await page.locator('article.pw-price').count(), 3, pack + ' product cards');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), pack + ' shop overflows at ' + width);
        await shot('shop', width);
      }
      for (const url of ['/services', '/invoices', '/account']) {
        await checkPage(url);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), pack + ' ' + url + ' overflows on mobile');
      }
      assert.deepEqual(errors, [], pack + ' browser errors');
      console.log(pack + ' storefront, sign-in, member dashboard, billing, account and mobile checks passed');
    } finally {
      await browser.close();
    }
    return;
  }
  if (themed) {
    // The Paywarr theme is chosen: the customer's pages with Paywarr Theme V2.
    await signIn(page, 'customer@example.com');
    for (const path of ['/', '/dashboard', '/services', '/invoices', '/tickets', '/tickets/create', '/account', '/cart', '/login']) {
      if (path === '/login') await page.context().clearCookies();
      const r = await page.goto(base + path, { waitUntil: 'networkidle' });
      console.log(`${r ? r.status() : 0} ${path} (Paywarr Theme)`);
      if (!r || r.status() !== 200) errors.push(`${r ? r.status() : 0} ${path} with the Paywarr theme`);
      if (!await page.locator('body.wh-v2').count()) errors.push(`${path}: not Paywarr Theme V2`);
      if (!await page.locator('link[rel=stylesheet][href*="/paywarr/assets/v2-"]').count()) errors.push(`${path}: the V2 stylesheet is not loaded`);
      for (const p of await purple(page)) errors.push(`${path}: violet/pink colour ${p}`);
    }
    // Mobile layout: authenticated pages must remain within the viewport.
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'customer@example.com');
    for (const path of ['/dashboard', '/services', '/invoices', '/account']) {
      const r = await page.goto(base + path, { waitUntil: 'networkidle' });
      if (r?.status() !== 200 || new URL(page.url()).pathname !== path) errors.push(`${path}: mobile page unavailable`);
      if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)) errors.push(`${path}: mobile viewport overflows at 320px`);
    }
    const accent = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim());
    if (accent !== '213 85% 65%') errors.push(`The default accent is "${accent}", not the blue default`);
    for (const [path, status] of assets) if (status !== 200) errors.push(`${status} ${path}`);
    if (![...assets.keys()].some((p) => /^\/paywarr\/assets\/app-.*\.css$/.test(p))) errors.push('The theme stylesheet was not requested');
    await browser.close();
    if (errors.length) { console.error('Smoke test failed:\n' + errors.join('\n')); process.exit(1); }
    return;
  }
  async function signIn(target, email) {
    await target.goto(base + '/login', { waitUntil: 'networkidle' });
    await target.fill('input[type=email]', email);
    await target.fill('input[type=password]', 'Smoke-pass-12345');
    await target.click('form button[type=submit]');
    await target.waitForURL(url => url.pathname !== '/login');
  }
  await signIn(page, 'smoke@example.com');
  const paths = fresh ? ['/admin'] : ['/', '/admin', '/admin/extensions', '/admin/settings', '/admin/servers', '/admin/products',
    '/admin/paywarr-overview', '/admin/paywarr-settings', '/admin/paywarr-customers', '/admin/paywarr-invitations', '/admin/paywarr-libraries',
    '/admin/paywarr-plex', '/admin/paywarr-users', '/admin/paywarr-media-operations', '/admin/paywarr-updates', '/admin/paywarr-checks', '/admin/paywarr-notices'];
  for (const path of paths) {
    const r = await page.goto(base + path, { waitUntil: 'networkidle' });
    const status = r ? r.status() : 0;
    console.log(`${status} ${path}`);
    if (status !== 200 || new URL(page.url()).pathname === '/login') errors.push(`${status} ${path} at ${page.url()}`);
    if (path === '/admin' && status === 200) {
      // Paywarr Admin Theme: its files, versioned by their content, and the Control Center.
      for (const file of ['admin.css', 'vendor/gridstack.css', 'vendor/gridstack.js', 'vendor/motion.js', 'vendor/echarts.js', 'vendor/lucide.js', 'interactive.js', 'visual-engine.js']) {
        const tag = page.locator(`link[href*="/paywarr-admin/${file}?v="], script[src*="/paywarr-admin/${file}?v="]`);
        if (await tag.count() !== 1) errors.push(`The admin theme's ${file} is not loaded once with a version`);
      }
      if (!fresh) {
        await page.locator('.wa-v10').first().waitFor({ timeout: 15000 });
        await page.getByText('Business performance', { exact: true }).waitFor();
        await page.waitForFunction(() => window.echarts && window.GridStack && window.lucide && window.Motion && window.waInteractive, null, { timeout: 15000 });
        for (const p of await purple(page)) errors.push(`/admin: violet/pink colour ${p}`);
      }
      const prompt = page.locator('[data-paywarr-dashboard-setup]');
      if (await prompt.isVisible() !== fresh) errors.push('Dashboard setup must only be visible before the first Paywarr server');
      if (!fresh) {
        const next = page.locator('[data-paywarr-setup-next]');
        await next.getByRole('link', { name: 'Open setup checks' }).waitFor();
        await next.getByRole('link', { name: 'Create a product' }).waitFor();
      }
      if (fresh && await prompt.isVisible()) {
        if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)) {
          errors.push('The dashboard overflows on mobile');
        }
        await prompt.getByRole('link', { name: 'Add a media server' }).click();
        await page.waitForURL('**/admin/servers/create');
        await prompt.waitFor({ state: 'detached' });
        await page.getByText('Connection type*', { exact: true }).waitFor();
        // Filament versions differ in whether the accessible name includes the required marker.
        // Fall back only to the actual extension field, never to an unrelated combobox.
        const byName = page.getByRole('combobox', { name: /^Server\s*\*?$/ });
        const byId = page.locator('button[id="form.extension"], [id="data.extension"]').filter({ visible: true });
        const serverField = byName.or(byId).first();
        try {
          await serverField.click({ timeout: 10000 });
        } catch (error) {
          console.error('Server select diagnostics:', await page.locator('form').evaluateAll(forms => forms.flatMap(form => [...form.querySelectorAll('select, [role="combobox"], [aria-controls], [id$=".extension"]')].map(el => ({ tag: el.tagName, id: el.id, role: el.getAttribute('role'), ariaLabel: el.getAttribute('aria-label'), labelledBy: el.getAttribute('aria-labelledby'), controls: el.getAttribute('aria-controls'), visible: !!el.getClientRects().length })))));
          throw error;
        }
        const dropdownId = await serverField.getAttribute('aria-controls');
        const serverOptions = page.locator(`#${dropdownId}`).getByRole('option');
        await serverOptions.getByText('Paywarr', { exact: true }).waitFor();
        if (await serverOptions.count() !== 1) errors.push('Paywarr must be the only option for a new server');
        await serverField.press('Escape');

        await page.getByPlaceholder('Enter the name of the server').fill('Smoke media server');
        const connectionType = page.getByLabel(/Connection type/);
        await connectionType.selectOption('plex');
        const plexSignIn = page.getByText('Sign in with Plex', { exact: true });
        await plexSignIn.waitFor();
        await page.getByLabel(/Plex token/).waitFor();
        await connectionType.selectOption('jellyfin');
        await plexSignIn.waitFor({ state: 'detached' });
        await page.getByLabel(/Internal URL/).fill('http://127.0.0.1:9');
        await page.getByLabel(/Customer URL/).fill('https://media.example.com');
        await page.getByLabel(/API key/).fill('smoke-test-key');
        await page.getByRole('button', { name: 'Create', exact: true }).click();
        await page.waitForURL(url => url.pathname !== '/admin/servers/create');
        await page.goto(base + '/admin/servers', { waitUntil: 'networkidle' });
        await page.getByText('Smoke media server', { exact: true }).waitFor({ state: 'visible' });
        // Existing records must offer Plex sign-in too; do not save a different
        // connection or invoke real Plex authentication in this smoke test.
        const existing = page.getByRole('row').filter({ hasText: 'Smoke media server' });
        await existing.getByRole('link', { name: 'Edit' }).click();
        await page.waitForURL(/\/admin\/servers\/[^/]+\/edit$/);
        const existingType = page.getByLabel(/Connection type/);
        await existingType.selectOption('plex');
        await page.getByText('Sign in with Plex', { exact: true }).waitFor();
        await page.getByLabel(/Plex token/).waitFor();
        await existingType.selectOption('jellyfin');
        await page.getByText('Sign in with Plex', { exact: true }).waitFor({ state: 'detached' });
      }
    }
    if (path === '/admin/paywarr-invitations' && status === 200) {
      await page.getByRole('button', { name: 'Create shared link' }).waitFor({ timeout: 10000 });
    }
    if (path === '/admin/paywarr-checks' && status === 200) {
      await page.getByRole('button', { name: 'Setup guide' }).click();
      await page.getByText('Send a test invitation.', { exact: true }).waitFor();
      await page.getByRole('link', { name: 'Open Invitations' }).waitFor();
    }
    if ((path === '/admin/paywarr-overview' || path === '/admin') && status === 200 && !fresh) {
      // The Paywarr groups as open sections of links (also on the dashboard), the same groups as the sidebar.
      const section = page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: 'Paywarr: Customers', exact: true }) });
      await section.getByRole('link', { name: 'Invitations', exact: true }).waitFor({ state: 'visible' });
      // Pages that belong together share one sidebar item ("Status") and are tabs at the top.
      const group = page.locator('.fi-sidebar-group').filter({ hasText: 'Paywarr: Setup and status' });
      await group.getByRole('link', { name: /^Status(\s+\d+)?$/ }).click();
      await page.waitForURL(/\/admin\/paywarr-status/);
      await page.locator('.fi-tabs').getByRole('link', { name: 'Status page' }).waitFor({ state: 'visible' });
      if (await group.getByRole('link', { name: /^Connection status/ }).count()) {
        throw new Error('Connection status is both a sidebar item and a tab');
      }
    }
    if (path === '/admin/paywarr-settings' && status === 200) {
      for (const [tab, help] of [
        ['Shop', 'Control the storefront'],
        ['Reminders', 'Choose when Paywarr sends reminders'],
        ['Loyalty', 'Manage subscription pauses'],
        ['Discord', 'Connect Discord for sign-in'],
        ['Connections', 'Open an integration to edit it'],
        ['Alerts and clean-up', 'Set up service alerts'],
      ]) {
        await page.getByRole('tab', { name: tab, exact: true }).click();
        await page.getByText(help, { exact: false }).waitFor({ state: 'visible' });
      }
      await page.getByRole('tab', { name: 'Connections', exact: true }).click();
      for (const [title, label] of [['Sonarr', 'Sonarr URL (internal)'], ['Radarr', 'Root folder for movie requests']]) {
        const section = page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
        // Open from the start: nothing is folded away (CLAUDE.md).
        await section.getByLabel(label, { exact: true }).waitFor({ state: 'visible' });
        if (await section.locator('button[aria-expanded]').count()) errors.push(`${title} must not be foldable`);
      }
    }
  }
  if (!fresh) {
    const reader = await browser.newPage();
    await signIn(reader, 'reader@example.com');
    const invitations = await reader.goto(base + '/admin/paywarr-invitations', { waitUntil: 'networkidle' });
    if (invitations?.status() !== 200 || new URL(reader.url()).pathname !== '/admin/paywarr-invitations') {
      errors.push('View Services must allow staff to open Invitations');
    } else if (await reader.getByRole('button', { name: 'Create shared link' }).count() ||
      await reader.getByText('Shared invitation links', { exact: true }).count()) {
      errors.push('View Services must not expose shared links or invite management');
    }
    const overviewReader = await browser.newPage();
    await signIn(overviewReader, 'overview@example.com');
    const overview = await overviewReader.goto(base + '/admin', { waitUntil: 'networkidle' });
    if (overview?.status() !== 200 || new URL(overviewReader.url()).pathname !== '/admin') {
      errors.push('Overview-only staff must be able to access the dashboard');
    } else {
      const widget = overviewReader.locator('.wa-v10').first();
      await widget.waitFor({ timeout: 15000 });
      for (const label of ['Revenue', 'Pending invoices', 'Open tickets', 'New orders', 'Registered users']) {
        const metric = widget.locator('.wa-metric').filter({ has: overviewReader.getByText(label, { exact: true }) });
        if (await metric.count() && !['—', ''].includes((await metric.locator('strong').innerText()).trim())) {
          errors.push(`Overview staff without resource permission sees ${label}`);
        }
      }
    }
    await overviewReader.close();
    const guest = await browser.newPage();
    for (const path of ['/paywarr/requests', '/paywarr/requests/direct', '/wizarr/requests', '/wizarr/requests/direct']) {
      const response = await guest.request.get(base + path, { maxRedirects: 0 });
      if (![301, 302, 303, 307, 308, 401, 403].includes(response.status())) errors.push(`Guest must be refused ${path}: ${response.status()}`);
    }
    await guest.close();
    const customer = await browser.newPage();
    await signIn(customer, 'customer@example.com');
    for (const path of ['/paywarr/requests', '/paywarr/requests/direct', '/wizarr/requests', '/wizarr/requests/direct']) {
      const response = await customer.request.get(base + path);
      if (response.status() !== 404) errors.push(`Customer without a request subscription must receive 404 for ${path}: ${response.status()}`);
    }
    const forbidden = await customer.goto(base + '/admin/paywarr-invitations');
    if (forbidden?.status() !== 403) errors.push('Customer accounts must be denied access to admin invitations');
  }
  for (const [path, status] of assets) if (status !== 200) errors.push(`${status} ${path}`);
  await browser.close();
  if (errors.length) {
    console.error('Smoke test failed:\n' + errors.join('\n'));
    process.exit(1);
  }
})();
