const { chromium } = require('playwright');
const {execFileSync} = require('child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = process.env.BASE;
const shot = process.env.SHOTS;
const button = (page, name) => page.getByRole('button', { name, exact: true });
// No page-local palettes: these views must inherit the active theme's tokens.
for (const view of ['client/shop-access', 'client/shop-application', 'client/shop-buy', 'admin/shop-access']) {
  const html = fs.readFileSync(path.resolve(__dirname, '../../../extensions/Servers/Paywarr/resources/views', view + '.blade.php'), 'utf8');
  for (const style of html.matchAll(/<style>([\s\S]*?)<\/style>/g)) {
    assert.doesNotMatch(style[1], /#[\da-f]{3,8}\b|(?:rgb|hsl)a?\(\s*[\d.]/i, view);
  }
}
async function themeTokenChanges(locator, token, value, css, property = 'backgroundColor') {
  const colors = await locator.evaluate(async (element, args) => {
    const body = document.body;
    const previous = body.style.getPropertyValue(args.token);
    const priority = body.style.getPropertyPriority(args.token);
    const before = getComputedStyle(element)[args.property];
    const probe = document.createElement('span');
    try {
      body.style.setProperty(args.token, args.value);
      probe.style[args.property] = args.css;
      body.appendChild(probe);
      const expected = getComputedStyle(probe)[args.property];
      // Theme changes may animate on interactive controls. Check the actual settled
      // value, not the first frame; still fail if the token never controls the view.
      const deadline = performance.now() + 1500;
      let after = getComputedStyle(element)[args.property];
      while (after !== expected && performance.now() < deadline) {
        await new Promise(resolve => requestAnimationFrame(resolve));
        after = getComputedStyle(element)[args.property];
      }
      return { before, after, expected };
    } finally {
      probe.remove();
      if (previous) body.style.setProperty(args.token, previous, priority);
      else body.style.removeProperty(args.token);
    }
  }, {token, value, css, property});
  assert.equal(colors.after, colors.expected, token + ' must control ' + property);
  assert.notEqual(colors.before, colors.after, token + ' must update the view');
}
const openTab = async (page, key) => {
  await page.locator(`[data-tab=${key}]`).click();
  await page.locator(`[data-panel=${key}]`).waitFor();
  assert.equal(await page.locator(`[data-tab=${key}]`).getAttribute('aria-selected'), 'true');
};
const fits = async (page) => assert.ok(await page.locator('[data-admission-admin]').evaluate(e => e.scrollWidth <= e.clientWidth + 1), 'no horizontal overflow');
// The search and filter controls share one height; on a desktop also one row.
const filtersAlign = async (page, oneRow) => {
  const boxes = await page.locator('.pa-filters').locator('input,select,button').evaluateAll(controls => controls.map(control => {
    const box = control.getBoundingClientRect();
    return {height: Math.round(box.height), bottom: Math.round(box.bottom)};
  }));
  assert.ok(boxes.length >= 3, 'search and filters are shown');
  assert.deepEqual([...new Set(boxes.map(box => box.height))], [44], 'filter controls share one height');
  if (oneRow) assert.equal(new Set(boxes.map(box => box.bottom)).size, 1, 'filter controls share one row');
};
const snap = async (page, name) => {
  if (shot) await page.screenshot({path: shot + '/' + name + '.png', fullPage: true});
};
async function login(page, email, fromPortal = false) {
  if (fromPortal) {
    await page.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await page.locator('[data-shop-access]').getByRole('link', {name:'Sign in', exact:true}).click();
    await page.waitForURL(url => url.pathname === '/login');
  } else {
    await page.goto(base + '/login', {waitUntil:'networkidle'});
  }
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'Portal-pass-12345');
  await page.click('form button[type=submit]');
  await page.waitForURL(url => url.pathname !== '/login');
  await page.waitForLoadState('networkidle');
  const decline = page.locator('#paywarr-ask button[data-on="0"]');
  if (await decline.isVisible()) await decline.click();
}
async function fillRegistration(page, email) {
  await page.locator('#register input[name=first_name]').fill('New');
  await page.locator('#register input[name=last_name]').fill('Customer');
  await page.locator('#register input[name=email]').fill(email);
  await page.locator('#register input[name=password]').fill('Portal-pass-12345');
  await page.locator('#register input[name=password_confirm]').fill('Portal-pass-12345');
}
(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const pending = new Map();
  const pageFor = async (width, height) => {
    const page = await browser.newPage({viewport:{width,height}});
    page.setDefaultTimeout(12000);
    page.on('pageerror', err => errors.push(err.name + ' on ' + new URL(page.url()).pathname));
    page.on('console', msg => {
      if (msg.type() === 'error' && !msg.text().startsWith('Failed to load resource:')) {
        errors.push('Console error on ' + new URL(page.url()).pathname);
      }
    });
    page.on('response', r => { if (r.status() >= 500) errors.push(r.status() + ' ' + new URL(r.url()).pathname); });
    page.on('dialog', d => d.accept());
    // Only this shop: waiting for networkidle must not depend on gravatar.com.
    await page.route(url => url.origin !== new URL(base).origin, route => route.abort());
    page.on('request', request => pending.set(request, Date.now()));
    for (const end of ['requestfinished', 'requestfailed']) page.on(end, request => pending.delete(request));
    return page;
  };
  const admin = await pageFor(1440,1080);
  const guest = await pageFor(390,844);
  const customer = await pageFor(390,844);
  const stale = await pageFor(390,844);
  const registrant = await pageFor(390,844);
  const buyer = await pageFor(1440,960);
  try {
    await stale.goto(base + '/register', {waitUntil:'networkidle'});
    await stale.locator('#register').waitFor();
    await fillRegistration(stale, 'stale-registration@example.com');
    await login(admin, 'admin@example.com');
    // Delete a user on a phone. Filament keeps the deleted user's page alive until
    // the Users list has loaded; scrolling there loads its Properties list, whose
    // user is gone (404). That must not add an error to "Deleted".
    await admin.setViewportSize({width:390,height:664});
    const toast = admin.getByText('Error while loading page', {exact:true});
    let showList;
    const listHeld = new Promise(resolve => { showList = resolve; });
    const isList = url => url.pathname === '/admin/users';
    const isUpdate = response => new URL(response.url()).pathname === '/paymenter/update';
    try {
      await admin.goto(base + '/admin/users?search=delete-check%40example.com', {waitUntil:'networkidle'});
      const row = admin.getByRole('row').filter({hasText:'delete-check@example.com'});
      await row.waitFor();
      await row.locator('a[href$="/edit"]').first().click();
      await admin.waitForURL(url => /^\/admin\/users\/[^/]+\/edit$/.test(url.pathname));
      await admin.waitForLoadState('networkidle');
      await admin.route(isList, async route => { await listHeld; await route.continue(); });
      await button(admin, 'Delete').click();
      const modal = admin.locator('.fi-modal-window:visible');
      const listRequested = admin.waitForRequest(request => isList(new URL(request.url())));
      await modal.getByRole('button', {name:'Delete', exact:true}).click();
      await listRequested;
      await modal.waitFor({state:'hidden'});
      const followUp = admin.waitForResponse(isUpdate);
      // Now and then the list has loaded before the deletion and scrolling asks for nothing: refresh it instead.
      const loaded = admin.getByText('No properties', {exact:true});
      if (await loaded.count()) {
        await loaded.first().evaluate(e => { window.Livewire.find(e.closest('[wire\\:id]').getAttribute('wire:id')).$refresh(); });
      } else {
        await admin.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
      }
      assert.equal((await followUp).status(), 404, 'the old page asks for the deleted user');
      // Sending a toast is a Livewire round trip of its own.
      await admin.waitForTimeout(1500);
      assert.equal(await toast.count(), 0, 'no error toast while the Users list loads');
      showList();
      await admin.waitForURL(isList);
      await admin.getByText('Deleted', {exact:true}).waitFor();
      await admin.waitForLoadState('networkidle');
      assert.equal(await toast.count(), 0, 'no error toast on the Users list');
      await admin.goto(base + '/admin/users?search=delete-check%40example.com', {waitUntil:'networkidle'});
      assert.equal(await row.count(), 0, 'the deleted user is absent from the list');
      // The expected 404 also rejects Livewire's own promise: an object without an
      // error name, which staff never see.
      errors.splice(0, errors.length, ...errors.filter(error => !/^ on \/admin\/users\/[^/]+\/edit$/.test(error)));
      console.log('  ok    native admin deletion returns to users without an error');
    } finally {
      showList();
      await admin.unroute(isList);
      await admin.setViewportSize({width:1440,height:1080});
    }
    await admin.goto(base + '/admin/paywarr-shop-access', {waitUntil:'networkidle'});
    await admin.locator('[data-admission-admin]').waitFor();
    const settings = admin.locator('.pw-access-admin');
    await settings.locator('[data-access-summary]').waitFor();
    assert.equal(await admin.locator('[role=tab]').count(), 5, 'one page, five tabs');
    await themeTokenChanges(settings.locator('section').first(), '--studio-panel', 'rgb(27, 38, 49)', 'var(--studio-panel)');
    await openTab(admin, 'settings');
    await themeTokenChanges(button(admin, 'Save shop access'), '--studio-accent', 'rgb(38, 110, 178)', 'var(--studio-accent)');
    await settings.getByLabel('Access mode').selectOption('application');
    await settings.getByLabel('Accept applications').check();
    await settings.getByLabel('Questions, one per line').fill('Why join?');
    await settings.getByLabel('Type application to confirm').fill('application');
    await button(admin, 'Save shop access').click();
    await settings.locator('[data-summary-mode=application]').waitFor();
    console.log('  ok    confirmed mode change in Filament');
    const pendingBefore = Number(await settings.locator('[data-pending-count]').getAttribute('data-pending-count'));
    await openTab(admin, 'texts');
    assert.equal(await admin.locator('[data-panel=texts] details').count(), 0, 'text groups are always open');
    const copy = settings.locator('[data-portal-copy]');
    await copy.getByLabel('Application page heading').fill('Welcome to our community');
    await button(admin, 'Save portal texts').click();
    await admin.getByText('Portal texts saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.locator('[data-shop-access]').getByRole('heading', {name:'Welcome to our community', exact:true}).waitFor();
    const staleResponse = stale.waitForResponse(r => new URL(r.url()).pathname === '/paymenter/update' && r.request().method() === 'POST');
    await stale.locator('#register').getByRole('button', {name:'Sign up', exact:true}).click();
    assert.equal((await staleResponse).status(),403);
    await stale.close();
    await guest.goto(base + '/register', {waitUntil:'networkidle'});
    assert.equal(new URL(guest.url()).pathname, '/shop-access');
    assert.equal(await guest.locator('a[href$="/register"]').count(), 0);
    await guest.locator('[data-private-navigation]').waitFor();
    for (const url of ['/status','/coming-soon','/catalog','/cart','/paywarr/guide/plex']) {
      await guest.goto(base + url, {waitUntil:'networkidle'});
      assert.equal(new URL(guest.url()).pathname, '/shop-access', url);
    }
    console.log('  ok    direct URLs and stale registration are blocked');
    await guest.goto(base + '/', {waitUntil:'networkidle'});
    assert.equal(new URL(guest.url()).pathname, '/shop-access');
    const landing = guest.locator('[data-shop-access]');
    assert.equal(await landing.getAttribute('data-entry-screen'), 'home');
    assert.equal(await landing.locator('[data-buy-entry]').isVisible(), true, 'available paid access is a primary landing action');
    assert.equal(await landing.locator('[data-apply-entry]').isVisible(), true, 'open applications are a primary landing action');
    assert.equal(await guest.locator('#shop-application, #entry-register-email').count(), 0, 'landing has actions only');
    await themeTokenChanges(landing.locator('.pw-entry-panel'), '--color-background-secondary', '218 20% 27%', 'hsl(var(--color-background-secondary))');
    await themeTokenChanges(landing.getByRole('link', {name:'Reset password', exact:true}), '--color-primary', '218 80% 47%', 'hsl(var(--color-primary))', 'color');
    for (const width of [320, 768, 1024, 1440]) {
      await guest.setViewportSize({width,height:900});
      assert.ok(await landing.evaluate(e => e.scrollWidth <= e.clientWidth + 1), 'portal overflow at '+width);
    }
    await guest.setViewportSize({width:390,height:844});
    await snap(guest,'welcome-mobile');
    await landing.locator('[data-invitation-choice]').click();
    await guest.locator('#entry-register-email').waitFor();
    assert.equal(await landing.getAttribute('data-entry-screen'), 'invitation');
    assert.equal(await guest.locator('#shop-application').count(), 0);
    await landing.locator('.pw-entry-back').click();
    await landing.locator('[data-apply-entry]').click();
    await guest.locator('#entry-email').waitFor();
    assert.equal(await landing.getAttribute('data-entry-screen'), 'apply');
    assert.equal(await guest.locator('#entry-register-email').count(), 0);
    await themeTokenChanges(button(guest, 'Send application'), '--color-primary', '218 80% 47%', 'hsl(var(--color-primary))');
    for (const width of [320, 768, 1024, 1440]) {
      await guest.setViewportSize({width,height:900});
      assert.ok(await landing.evaluate(e => e.scrollWidth <= e.clientWidth + 1), 'application overflow at '+width);
    }
    await guest.setViewportSize({width:390,height:844});
    await guest.locator('#entry-email').fill('apply@example.com');
    await guest.getByLabel('Why join?').fill('To join the club.');
    assert.ok(await guest.locator('[data-shop-access]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
    await snap(guest,'application-mobile');
    await button(guest,'Send application').click();
    await guest.getByText('If eligible,', {exact:false}).waitFor();
    console.log('  ok    mobile application submitted using native Livewire');
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator(`[data-pending-count="${pendingBefore + 1}"]`).waitFor();
    await openTab(admin, 'applications');
    await settings.locator('.pa-record').filter({hasText:'apply@example.com'}).click();
    await settings.getByText('To join the club.').waitFor();
    await snap(admin,'review-desktop');
    await button(admin,'Decline').click();
    await button(admin,'Reopen for review').click();
    await button(admin,'Approve and invite').click();
    await settings.locator(`[data-pending-count="${pendingBefore}"]`).waitFor();
    await button(admin,'Issue new code').waitFor();
    await button(admin,'Delete answers').click();
    await settings.getByText('To join the club.').waitFor({state:'detached'});
    await button(admin,'Issue new code').waitFor();
    console.log('  ok    decline, reopen and erase answers after approval');
    await openTab(admin, 'settings');
    await settings.getByLabel('Accept applications').uncheck();
    await button(admin,'Save shop access').click();
    await admin.getByText('Shop access saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.getByText('Applications are currently closed.', {exact:false}).waitFor();
    assert.equal(await guest.locator('#shop-application, [data-apply-entry]').count(),0);
    await guest.goto(base + '/shop-access?view=apply', {waitUntil:'networkidle'});
    assert.equal(await guest.locator('[data-shop-access]').getAttribute('data-entry-screen'), 'home');
    assert.equal(await guest.locator('#shop-application').count(), 0, 'direct application link cannot bypass closure');
    await openTab(admin, 'applications');
    await settings.locator('[data-panel=applications]').getByLabel('Status').selectOption('all');
    await settings.getByLabel('Recipient email').fill('direct@example.com');
    await button(admin,'Send invitation').click();
    await settings.locator('.pa-record').filter({hasText:'direct@example.com'}).waitFor();
    console.log('  ok    review, close applications and issue a direct invite');
    await registrant.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await registrant.locator('[data-invitation-choice]').click();
    await registrant.locator('#entry-register-email').fill('wrong-registration@example.com');
    await registrant.locator('#entry-register-code').fill(process.env.TEST_REGISTRATION_CODE);
    await button(registrant,'Continue to registration').click();
    await registrant.getByRole('alert').filter({hasText:'Registration requires a valid shop invitation.'}).waitFor();
    await registrant.locator('#entry-register-email').fill('new-registration@example.com');
    await registrant.locator('#entry-register-code').fill(process.env.TEST_REGISTRATION_CODE);
    await button(registrant,'Continue to registration').click();
    await registrant.waitForURL(url => url.pathname === '/register');
    await fillRegistration(registrant, 'wrong-registration@example.com');
    await registrant.locator('#register').getByRole('button', {name:'Sign up', exact:true}).click();
    await registrant.getByText('Registration requires a valid shop invitation.', {exact:true}).waitFor();
    await fillRegistration(registrant, 'new-registration@example.com');
    await registrant.locator('#register').getByRole('button', {name:'Sign up', exact:true}).click();
    await registrant.waitForURL(url => url.pathname !== '/register');
    await registrant.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await registrant.locator('[data-shop-access]').getByText('new-registration@example.com', {exact:true}).waitFor();
    await registrant.goto(base + '/cart', {waitUntil:'networkidle'});
    assert.notEqual(new URL(registrant.url()).pathname, '/cart');
    console.log('  ok    invitation unlocks registration for only its own address, not purchases');
    await login(customer,'recipient@example.com',true);
    assert.equal(new URL(customer.url()).pathname,'/shop-access');
    await customer.locator('[data-admission-status=invited]').waitFor();
    await snap(customer,'invitation-mobile');
    await customer.locator('#entry-invitation').fill(process.env.TEST_CODE);
    const redeem = customer.locator('form').filter({has:customer.locator('#entry-invitation')});
    await redeem.getByRole('button', {name:'Use invitation', exact:true}).click().catch(async error => {
      await snap(customer, 'invitation-click-failure');
      throw error;
    });
    await customer.waitForURL(url => url.pathname === '/');
    const cart = await customer.goto(base + '/cart');
    assert.equal(cart.status(),200);
    assert.equal(new URL(customer.url()).pathname,'/cart');
    console.log('  ok    verified customer redeems invitation with applications closed');
    await admin.reload({waitUntil:'networkidle'});
    assert.equal(new URL(admin.url()).searchParams.get('tab'), 'applications', 'the open tab survives a reload');
    await settings.locator('[data-panel=applications]').getByLabel('Status').selectOption('all');
    await settings.locator('.pa-record').filter({hasText:'recipient@example.com'}).click();
    await button(admin,'Revoke').click();
    await settings.locator('.pa-record').filter({hasText:'recipient@example.com'}).locator('[data-state=revoked]').waitFor();
    await customer.goto(base + '/cart');
    assert.equal(new URL(customer.url()).pathname,'/dashboard');
    await customer.goto(base + '/shop-access');
    await customer.locator('[data-admission-status=revoked]').waitFor();
    await button(admin,'Restore shop access').click();
    await settings.locator('.pa-record').filter({hasText:'recipient@example.com'}).locator('[data-state=approved]').waitFor();
    await customer.goto(base + '/cart');
    assert.equal(new URL(customer.url()).pathname,'/cart');
    console.log('  ok    explicit restoration works in an existing session');
    // Premium Access V2: browser-setup offers a Plex and a Jellyfin product with one shared place.
    // The way in: choose a product on the access page, then Paymenter's product checkout and cart.
    const nativeCheckout = async (page, slug) => {
      // Paymenter skips its configure step when the product has nothing to choose and adds it to the cart.
      await page.waitForURL(url => url.pathname === '/cart' || url.pathname === `/products/media-access/${slug}/checkout`);
      if (new URL(page.url()).pathname !== '/cart') {
        await button(page, 'Add to cart').click();
        await page.waitForURL(url => url.pathname === '/cart');
      }
      await page.locator('.pw-progress [aria-current=step]').filter({hasText:'Payment'}).waitFor();
      assert.equal(await page.locator('.hub-flow:visible').count(), 0, 'only one checkout progress indicator');
      await snap(page, 'payment-' + slug);
      await button(page, 'Place order').click();
      await page.waitForURL(url => /^\/invoices\/[^/]+$/.test(url.pathname)).catch(async e => {
        // Paymenter reports a refused checkout as a notification on the cart page.
        throw new Error('checkout stayed on the cart: ' + (await page.locator('body').innerText()).slice(0, 1200).replace(/\s+/g, ' '));
      });
    };
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator('[data-pool-count=premium][data-available="1"]').waitFor();
    await openTab(admin, 'texts');
    await copy.getByLabel('Buy access link on the portal').fill('Become a member');
    await button(admin, 'Save portal texts').click();
    await admin.getByText('Portal texts saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-entry]').filter({hasText:'Become a member'}).click();
    await guest.waitForURL(url => url.pathname === '/shop-access/buy');
    assert.equal(await guest.locator('[data-buy-service]').count(), 2, 'every offered service is listed');
    await guest.locator('[data-buy-service]').filter({hasText:'Plex'}).locator('[data-buy-plan]').filter({hasText:'9.00'}).waitFor();
    await guest.locator('[data-buy-service]').filter({hasText:'Jellyfin'}).locator('[data-buy-free="1"]').waitFor();
    await guest.locator('[data-buy-terms]').waitFor();
    assert.ok(await guest.locator('[data-shop-buy]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
    await themeTokenChanges(guest.locator('.pw-entry-panel'), '--color-background-secondary', '218 20% 27%', 'hsl(var(--color-background-secondary))');
    await snap(guest,'buy-guest-mobile');
    for (const width of [320, 768, 1440, 390]) {
      await guest.setViewportSize({width,height:900});
      assert.ok(await guest.locator('[data-shop-buy]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
      if (width === 1440) await snap(guest,'catalog-desktop');
    }
    console.log('  ok    guests see each service with its Paymenter products, prices and free places');
    const altered = guest.locator('[data-buy-product]').first();
    await altered.evaluate(form => {
      const url = new URL(form.action);
      url.searchParams.set('server', '0');
      form.action = url.href;
    });
    await altered.locator('input[name=accept]').check();
    await altered.getByRole('button', {name:'Choose'}).click();
    await guest.locator('[data-shop-buy] [role=alert]').waitFor();
    await guest.waitForLoadState('networkidle');
    assert.equal(await guest.locator('[data-buy-chosen]').count(), 0);
    await guest.goto(base + '/products/media-access/plex-access', {waitUntil:'networkidle'});
    assert.notEqual(new URL(guest.url()).pathname, '/products/media-access/plex-access', 'the product page stays closed without a choice');

    await buyer.goto(base + '/products/media-access/plex-access', {waitUntil:'networkidle'});
    assert.notEqual(new URL(buyer.url()).pathname, '/products/media-access/plex-access', 'an offered product is not a way around the access page');
    await buyer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    const plexForm = buyer.locator('[data-buy-product]').filter({hasText:'Plex access'});
    await plexForm.locator('input[name=accept]').check();
    await plexForm.getByRole('button', {name:'Choose', exact:true}).click();
    await buyer.locator('[data-shop-buy]').getByRole('link', {name:'Sign in'}).click();
    await buyer.waitForURL(url => url.pathname === '/login');
    await buyer.fill('input[type=email]', 'buyer@example.com');
    await buyer.fill('input[type=password]', 'Portal-pass-12345');
    await buyer.click('form button[type=submit]');
    await nativeCheckout(buyer, 'plex-access');
    const invoicePath = new URL(buyer.url()).pathname;
    await buyer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    assert.equal(new URL(buyer.url()).pathname, invoicePath, 'a second visit resumes the same invoice');
    await buyer.goto(base + '/cart', {waitUntil:'networkidle'});
    assert.notEqual(new URL(buyer.url()).pathname, '/cart', 'an unpaid purchase grants nothing');
    await buyer.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await buyer.locator('[data-buy-resume]').waitFor();
    assert.equal(await buyer.locator('[data-buy-entry]').count(), 0);
    console.log('  ok    choose, sign in, cart and checkout: one invoice, resumable, no access before payment');
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    assert.equal(await guest.locator('[data-buy-entry]').count(), 0, 'the full shared limit hides the buy entry');
    await guest.locator('[data-shop-access]').getByRole('link', {name:'Sign in', exact:true}).waitFor();
    await guest.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-unavailable]').waitFor();
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator('[data-pool-count=premium][data-reserved="1"][data-available="0"][data-status=full]').waitFor();
    await openTab(admin, 'members');
    await settings.locator('.pa-seat[data-seat=reserved][data-pool=premium]').filter({hasText:'Plex'}).waitFor();
    await openTab(admin, 'premium');
    const premium = settings.locator('[data-paid-access]');
    await settings.locator('[data-premium-services]').locator('[data-premium-count][data-reserved="1"]').filter({hasText:'Plex'}).waitFor();
    await premium.getByLabel('Premium places for all services').fill('2');
    await button(admin, 'Save Premium Access').click();
    await admin.getByText('Premium Access saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-entry]').waitFor();
    console.log('  ok    the buy entry hides when full and reappears with a free place (Shop Access, Premium Access tab)');
    await customer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await customer.locator('[data-buy-ineligible]').waitFor();
    console.log('  ok    an admitted customer cannot buy again');
    // A new customer's whole way in: choice, registration, the link from Paymenter's verification
    // mail opened in another browser (sign in first, then verified), and the native checkout.
    const fresh = await pageFor(390,844);
    await fresh.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    const jellyForm = fresh.locator('[data-buy-product]').filter({hasText:'Jellyfin access'});
    await jellyForm.locator('input[name=accept]').check();
    await jellyForm.getByRole('button', {name:'Choose', exact:true}).click();
    await fresh.waitForURL(url => url.pathname === '/shop-access/buy');
    await fresh.locator('[data-buy-chosen]').filter({hasText:'Jellyfin access'}).waitFor();
    assert.equal(await fresh.locator('[data-shop-buy] input[type=email]').count(), 0);
    await snap(fresh, 'summary');
    await fresh.setViewportSize({width:320,height:740});
    assert.ok(await fresh.locator('[data-shop-buy]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
    await snap(fresh, 'summary-320');
    await button(fresh, 'Create account').click();
    await fresh.waitForURL(url => url.pathname === '/register');
    await fresh.locator('.pw-progress [aria-current=step]').filter({hasText:'Account'}).waitFor();
    await fillRegistration(fresh, 'fresh-buyer@example.com');
    await fresh.locator('#register').getByRole('button', {name:'Sign up', exact:true}).click();
    await fresh.waitForURL(url => url.pathname !== '/register');
    await fresh.getByText('Verify your email address before you buy access.').waitFor();
    await fresh.locator('[data-buy-chosen]').filter({hasText:'Jellyfin access'}).waitFor();
    await snap(fresh, 'verification');
    await fresh.locator('[data-premium-wait]').waitFor({state:'attached'});
    const checkState = verified => {
      const out = execFileSync('docker', ['exec', '-w', '/app', process.env.IT_CONTAINER, 'sh', '-ec',
        '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \\"/it/verification-state.php\\";"']).toString();
      assert.deepEqual(JSON.parse(out.match(/^STATE (.+)$/m)[1]), {verified, product:'jellyfin-access'});
      console.log('  ok    database email_verified_at set:', verified, 'and Jellyfin choice retained');
    };
    checkState(false);
    const blocked = await fresh.request.get(base + '/products/media-access/jellyfin-access/checkout', {maxRedirects:0});
    assert.equal(blocked.status(), 302, 'unverified customer cannot start product checkout');
    const notice = await fresh.request.get(base + '/email/verify');
    assert.match(await notice.text(), /data-premium-wait=/, 'the native resend page also follows verification');
    const mailOut = execFileSync('docker', ['exec', '-e', 'MAIL_TO=fresh-buyer@example.com', '-w', '/app', process.env.IT_CONTAINER, 'sh', '-ec',
      '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \\"/it/mail-link.php\\";"']).toString();
    const mailed = mailOut.match(/^LINK (\S+)$/m)?.[1];
    assert.ok(mailed && mailed.startsWith(base + '/email/verify/'), 'the verification mail holds a link: ' + mailOut.replace(/signature=\w+/g, 'signature=…'));
    const phone = await pageFor(390,844);
    await phone.goto(mailed, {waitUntil:'networkidle'});
    assert.equal(new URL(phone.url()).pathname, '/login', 'another browser signs in first');
    await phone.fill('input[type=email]', 'fresh-buyer@example.com');
    await phone.fill('input[type=password]', 'Portal-pass-12345');
    await phone.click('form button[type=submit]');
    await phone.waitForURL(url => url.pathname !== '/login');
    await phone.waitForLoadState('networkidle');
    assert.notEqual(await phone.locator('[data-verify-link]').count(), 1, 'the link verifies after signing in');
    // The choice made before registering survived registration and verification in another browser.
    await phone.waitForURL(url => url.pathname === '/cart');
    checkState(true);
    await fresh.bringToFront();
    await fresh.waitForURL(url => url.pathname === '/cart');
    await fresh.locator('.hub-cart-item').filter({hasText:'Jellyfin access'}).waitFor();
    assert.equal(await fresh.locator('.hub-cart-item').count(), 1);
    await nativeCheckout(fresh, 'jellyfin-access');
    const invoice = new URL(fresh.url()).pathname;
    await fresh.route('https://*.paypal.com/**', route => route.fulfill({status:200, body:'Gateway handoff'}));
    await fresh.getByText('Browser sandbox', {exact:true}).click();
    await fresh.locator('button[wire\\:click="processPayment"]').click();
    await fresh.waitForURL(url => url.hostname === 'www.sandbox.paypal.com');
    const payment = new URL(fresh.url());
    assert.equal(payment.pathname, '/cgi-bin/webscr');
    assert.equal(payment.searchParams.get('amount'), '9.00');
    assert.equal(new URL(payment.searchParams.get('return')).pathname, invoice);
    assert.equal(payment.searchParams.get('business'), 'sandbox@example.com');
    console.log('  ok    original browser reaches PayPal IPN sandbox redirect');
    await phone.goto(mailed.replace('signature=', 'signature=0'), {waitUntil:'networkidle'});
    await phone.locator('[data-verify-link=invalid]').waitFor();
    await snap(phone, 'verify-invalid-mobile');
    await phone.close();
    await fresh.close();
    console.log('  ok    choose, register, verify from the mail in another browser, then the native checkout');
    // Members & places: more than one page, search, filters, paging and an exact release.
    await openTab(admin, 'members');
    const list = settings.locator('[data-seat-list]');
    assert.ok(Number(await list.locator('[data-seat-total]').getAttribute('data-seat-total')) > 40);
    assert.equal(await list.locator('.pa-seat').count(), 25);
    await button(admin, 'Next').click();
    await list.locator('[data-seat-page="2"]').waitFor();
    await list.getByLabel('Search by email').fill('bulk-7@example.com');
    await list.locator('[data-seat-total="1"]').waitFor();
    await list.locator('.pa-seat').filter({hasText:'bulk-7@example.com'}).getByRole('button', {name:'Release', exact:true}).click();
    await list.locator('[data-seat-total="0"]').waitFor();
    await list.getByLabel('Status').selectOption('released');
    await list.locator('.pa-seat[data-seat=released]').filter({hasText:'bulk-7@example.com'}).waitFor();
    await list.getByLabel('Search by email').fill('');
    await list.getByLabel('Status').selectOption('current');
    await list.getByLabel('Pool').selectOption('premium');
    await list.locator('[data-seat-total="2"]').waitFor();
    await list.locator('.pa-seat[data-pool=premium]').filter({hasText:'Jellyfin'}).waitFor();
    await list.locator('.pa-seat[data-pool=premium]').filter({has:admin.getByRole('button', {name:'buyer@example.com', exact:true})}).getByRole('button').first().click();
    await settings.locator('[data-seat-detail=reserved]').waitFor();
    assert.doesNotMatch(await settings.locator('[data-panel=members]').innerText(), /[0-9a-f]{64}/, 'no token on the page');
    await list.getByLabel('Pool').selectOption('all');
    console.log('  ok    members: paging, search, filters, exact release and customer detail');
    // An unsaved draft survives switching tabs.
    await openTab(admin, 'texts');
    await copy.getByLabel('Buy access link on the portal').fill('Draft kept across tabs');
    await openTab(admin, 'members');
    await openTab(admin, 'texts');
    assert.equal(await copy.getByLabel('Buy access link on the portal').inputValue(), 'Draft kept across tabs');
    console.log('  ok    tabs keep unsaved drafts');
    // One-time Access next to Product Access: staff turn it on, a new kind of buyer pays the fee.
    await admin.reload({waitUntil:'networkidle'});
    await openTab(admin, 'premium');
    await premium.locator('select').first().selectOption('both');
    await premium.locator('[data-one-time]').waitFor();
    await premium.getByLabel('One-time fee').fill('abc');
    await button(admin, 'Save Premium Access').click();
    await premium.locator('[role=alert]').filter({hasText:'Enter the fee as an amount'}).waitFor();
    await premium.getByLabel('One-time fee').fill('25,00');
    await premium.getByLabel('Fee currency').selectOption({index:1});
    await premium.getByLabel('One-time places').fill('1');
    await premium.getByLabel('Terms of one-time access').fill('The fee is paid once.');
    await button(admin, 'Save Premium Access').click();
    await settings.locator('[data-pool-count=onetime][data-available="1"][data-status=open]').waitFor();
    assert.equal(await premium.locator('[data-premium-products] input:checked').count(), 2, 'the chosen products are kept');
    const payer = await pageFor(390, 844);
    await payer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await payer.locator('[data-buy-once]').getByRole('link', {name:'Sign in'}).click();
    await payer.waitForURL(url => url.pathname === '/login');
    await payer.waitForLoadState('networkidle');
    await payer.fill('input[type=email]', 'fee-buyer@example.com');
    await payer.fill('input[type=password]', 'Portal-pass-12345');
    await payer.click('form button[type=submit]');
    await payer.waitForURL(url => url.pathname === '/shop-access/buy');
    await payer.locator('[data-buy-total="25.00"]').waitFor();
    for (const width of [320, 768, 1440, 390]) {
      await payer.setViewportSize({width, height:844});
      assert.ok(await payer.locator('[data-shop-buy]').evaluate(e => e.scrollWidth <= e.clientWidth + 1), 'the two offers fit at ' + width);
    }
    await snap(payer, 'buy-both-mobile');
    await payer.locator('[data-buy-once] input[name=accept]').check();
    await payer.locator('[data-buy-once]').getByRole('button', {name:'Continue to payment'}).click();
    await payer.waitForURL(url => /^\/invoices\/[^/]+$/.test(url.pathname));
    await payer.getByText('Shop access').first().waitFor();
    await payer.goto(base + '/cart', {waitUntil:'networkidle'});
    assert.notEqual(new URL(payer.url()).pathname, '/cart', 'an unpaid fee grants nothing');
    await guest.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    assert.equal(await guest.locator('[data-buy-once]').count(), 0, 'the full one-time pool hides its offer');
    await payer.close();
    console.log('  ok    one-time access: admin form, both offers, one native invoice, its own places');
    // Screenshots of the summary and every tab, desktop and 390px mobile.
    const adminMobile = await pageFor(390, 844);
    await login(adminMobile, 'admin@example.com');
    for (const [page, size] of [[admin, 'desktop'], [adminMobile, 'mobile']]) {
      for (const key of ['applications', 'members', 'settings', 'premium', 'texts']) {
        await page.goto(base + '/admin/paywarr-shop-access?tab=' + key, {waitUntil:'networkidle'});
        await page.locator(`[data-panel=${key}]`).waitFor();
        await fits(page);
        if (key === 'applications' || key === 'members') await filtersAlign(page, size === 'desktop');
        await snap(page, `admin-${key}-${size}`);
      }
    }
    await adminMobile.setViewportSize({width:320,height:740});
    for (const key of ['applications', 'members']) {
      await adminMobile.goto(base + '/admin/paywarr-shop-access?tab=' + key, {waitUntil:'networkidle'});
      await adminMobile.locator(`[data-panel=${key}]`).waitFor();
      await fits(adminMobile);
      await filtersAlign(adminMobile, false);
    }
    await adminMobile.close();
    console.log('  ok    admin tabs fit on mobile and desktop (screenshots saved)');
    assert.deepEqual(errors,[]);
    console.log('ADMISSION-BROWSER-OK');
  } catch (e) {
    for (const [name,page] of Object.entries({admin,guest,customer,registrant,buyer})) {
      console.error(name, new URL(page.url()).pathname, (await page.locator('body').innerText({timeout:1500}).catch(()=>'')).slice(-700));
    }
    console.error(errors);
    for (const [request, since] of pending) {
      const url = new URL(request.url());
      console.error('unfinished after', Date.now() - since, 'ms:', request.method(), url.origin + url.pathname);
    }
    throw e;
  } finally {
    await browser.close();
  }
})().catch(err => {console.error(err.message.replace(/[0-9a-f]{64}/g, '[redacted]'));process.exitCode=1;});
