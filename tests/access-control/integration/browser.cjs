const { chromium } = require('playwright');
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
  const colors = await locator.evaluate((element, args) => {
    const body = document.body;
    const previous = body.style.getPropertyValue(args.token);
    const priority = body.style.getPropertyPriority(args.token);
    const before = getComputedStyle(element)[args.property];
    const probe = document.createElement('span');
    try {
      body.style.setProperty(args.token, args.value);
      probe.style[args.property] = args.css;
      body.appendChild(probe);
      return { before, after: getComputedStyle(element)[args.property], expected: getComputedStyle(probe)[args.property] };
    } finally {
      probe.remove();
      if (previous) body.style.setProperty(args.token, previous, priority);
      else body.style.removeProperty(args.token);
    }
  }, {token, value, css, property});
  assert.equal(colors.after, colors.expected, token + ' must control ' + property);
  assert.notEqual(colors.before, colors.after, token + ' must update the view');
}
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
  const pageFor = async (width, height) => {
    const page = await browser.newPage({viewport:{width,height}});
    page.setDefaultTimeout(12000);
    page.on('response', r => { if (r.status() >= 500) errors.push(r.status() + ' ' + new URL(r.url()).pathname); });
    page.on('dialog', d => d.accept());
    return page;
  };
  const admin = await pageFor(1440,1080);
  const guest = await pageFor(390,844);
  const customer = await pageFor(390,844);
  const stale = await pageFor(390,844);
  const registrant = await pageFor(390,844);
  const buyer = await pageFor(390,844);
  try {
    await stale.goto(base + '/register', {waitUntil:'networkidle'});
    await stale.locator('#register').waitFor();
    await fillRegistration(stale, 'stale-registration@example.com');
    await login(admin, 'admin@example.com');
    await admin.goto(base + '/admin/paywarr-shop-access', {waitUntil:'networkidle'});
    await admin.locator('[data-admission-admin]').waitFor();
    const settings = admin.locator('.pw-access-admin');
    await themeTokenChanges(settings.locator('section').first(), '--studio-panel', 'rgb(27, 38, 49)', 'var(--studio-panel)');
    await themeTokenChanges(button(admin, 'Save shop access'), '--studio-accent', 'rgb(38, 110, 178)', 'var(--studio-accent)');
    await settings.getByLabel('Access mode').selectOption('application');
    await settings.getByLabel('Accept applications').check();
    await settings.getByLabel('Questions, one per line').fill('Why join?');
    await settings.getByLabel('Type application to confirm').fill('application');
    await button(admin, 'Save shop access').click();
    await settings.getByText('Live · Application only').waitFor();
    console.log('  ok    confirmed mode change in Filament');
    const pendingBefore = Number(await settings.locator('[data-pending-count]').getAttribute('data-pending-count'));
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
    await themeTokenChanges(button(guest, 'Send application'), '--color-primary', '218 80% 47%', 'hsl(var(--color-primary))');
    await themeTokenChanges(guest.locator('.pw-entry-panel'), '--color-background-secondary', '218 20% 27%', 'hsl(var(--color-background-secondary))');
    await themeTokenChanges(guest.locator('[data-shop-access]').getByRole('link', {name:'Reset password', exact:true}), '--color-primary', '218 80% 47%', 'hsl(var(--color-primary))', 'color');
    await guest.locator('#entry-email').fill('apply@example.com');
    await guest.getByLabel('Why join?').fill('To join the club.');
    assert.ok(await guest.locator('[data-shop-access]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
    await snap(guest,'application-mobile');
    await button(guest,'Send application').click();
    await guest.getByText('If eligible,', {exact:false}).waitFor();
    console.log('  ok    mobile application submitted using native Livewire');
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator(`[data-pending-count="${pendingBefore + 1}"]`).waitFor();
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
    await settings.getByLabel('Accept applications').uncheck();
    await button(admin,'Save shop access').click();
    await admin.getByText('Shop access saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.getByText('Applications are currently closed.', {exact:false}).waitFor();
    assert.equal(await guest.locator('#shop-application').count(),0);
    await settings.getByLabel('Recipient email').fill('direct@example.com');
    await button(admin,'Send invitation').click();
    await settings.locator('.pa-record').filter({hasText:'direct@example.com'}).waitFor();
    console.log('  ok    review, close applications and issue a direct invite');
    await registrant.goto(base + '/shop-access', {waitUntil:'networkidle'});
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
    await button(customer,'Use invitation').click();
    await customer.waitForURL(url => url.pathname === '/');
    const cart = await customer.goto(base + '/cart');
    assert.equal(cart.status(),200);
    assert.equal(new URL(customer.url()).pathname,'/cart');
    console.log('  ok    verified customer redeems invitation with applications closed');
    await admin.reload({waitUntil:'networkidle'});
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
    // Paid access (issue #151): browser-setup enabled one premium place with a fee.
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator('[data-pool-count=premium][data-available="1"]').waitFor();
    await copy.locator('summary', {hasText:'Paid access'}).click();
    await copy.getByLabel('Buy access link on the portal').fill('Become a member');
    await button(admin, 'Save portal texts').click();
    await admin.getByText('Portal texts saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-entry]').filter({hasText:'Become a member'}).click();
    await guest.waitForURL(url => url.pathname === '/shop-access/buy');
    await guest.locator('[data-buy-total="9.00"]').waitFor();
    await guest.locator('[data-buy-terms]').waitFor();
    assert.ok(await guest.locator('[data-shop-buy]').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
    await themeTokenChanges(guest.locator('.pw-entry-panel'), '--color-background-secondary', '218 20% 27%', 'hsl(var(--color-background-secondary))');
    await snap(guest,'buy-guest-mobile');
    console.log('  ok    guests see the buy entry with editable text and the final amount');
    await login(buyer, 'buyer@example.com');
    await buyer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await buyer.locator('input[name=accept]').check();
    await button(buyer, 'Continue to payment').click();
    await buyer.waitForURL(url => /^\/invoices\/[^/]+$/.test(url.pathname));
    const invoicePath = new URL(buyer.url()).pathname;
    await buyer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    assert.equal(new URL(buyer.url()).pathname, invoicePath, 'a second visit resumes the same invoice');
    await buyer.goto(base + '/cart', {waitUntil:'networkidle'});
    assert.notEqual(new URL(buyer.url()).pathname, '/cart', 'an unpaid attempt grants nothing');
    await buyer.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await buyer.locator('[data-buy-resume]').waitFor();
    assert.equal(await buyer.locator('[data-buy-entry]').count(), 0);
    console.log('  ok    one invoice per attempt, resumable, no access before payment');
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    assert.equal(await guest.locator('[data-buy-entry]').count(), 0, 'full premium pool hides the buy entry');
    await guest.locator('[data-shop-access]').getByRole('link', {name:'Sign in', exact:true}).waitFor();
    await guest.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-unavailable]').waitFor();
    await admin.reload({waitUntil:'networkidle'});
    await settings.locator('[data-pool-count=premium][data-reserved="1"][data-available="0"]').waitFor();
    await settings.locator('[data-seat=reserved][data-pool=premium]').waitFor();
    await snap(admin,'capacity-desktop');
    await settings.locator('[data-paid-access]').getByLabel('Premium places').fill('2');
    await button(admin, 'Save paid access').click();
    await admin.getByText('Paid access saved').first().waitFor();
    await guest.goto(base + '/shop-access', {waitUntil:'networkidle'});
    await guest.locator('[data-buy-entry]').waitFor();
    console.log('  ok    the buy entry hides when full and reappears with a free place');
    await customer.goto(base + '/shop-access/buy', {waitUntil:'networkidle'});
    await customer.locator('[data-buy-ineligible]').waitFor();
    console.log('  ok    an admitted customer cannot buy again');
    assert.deepEqual(errors,[]);
    console.log('ADMISSION-BROWSER-OK');
  } catch (e) {
    for (const [name,page] of Object.entries({admin,guest,customer,registrant,buyer})) {
      console.error(name, new URL(page.url()).pathname, (await page.locator('body').innerText({timeout:1500}).catch(()=>'')).slice(-700));
    }
    console.error(errors);
    throw e;
  } finally {
    await browser.close();
  }
})().catch(err => {console.error(err.message.replace(/[0-9a-f]{64}/g, '[redacted]'));process.exitCode=1;});
