// What a customer needs to get through signing in, asking for help and paying, in one design (PAYWARR_PACK): messages where something
// is missing, the passkey, what an invoice's total is made of, and a payment window that works with the keyboard alone.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const { BASE: base, PAYWARR_PACK: pack, PAYWARR_THEME_SHOTS: shots, PAYWARR_SCHEME: scheme } = process.env;
const ids = process.env.PAYWARR_THEME_IDS.split(' ');
const [service, invoice, ticket, credited, overdue] = [ids[0], ids[1], ids[2], ids[5], ids[6]];

(async () => {
  const browser = await chromium.launch(process.env.CHROME ? { executablePath: process.env.CHROME } : {});
  const problems = [];
  // The widths at the same time: most of it is waiting.
  await Promise.all([1440, 768, 375].map(async (width) => {
    const context = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce', ...(scheme ? { colorScheme: scheme } : {}) });
    await context.route((url) => url.origin !== new URL(base).origin, (route) => route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', (e) => /^\w{20}$/.test(e.message) || problems.push(`${width}px script: ${e.message}`));
    const open = (url) => page.goto(base + url, { waitUntil: 'networkidle' });
    const step = async (name, run) => {
      try { await run(); } catch (error) { problems.push(`${width}px ${name}: ${error.message.split('\n').slice(0, 14).join(' ')}`); }
      if (shots) { fs.mkdirSync(shots, { recursive: true }); await page.screenshot({ path: path.join(shots, `${pack}-journey-${name.replace(/\W+/g, '-')}-${width}${scheme ? '-' + scheme : ''}.png`) }); }
    };
    const focused = (what) => page.waitForFunction((selector) => document.activeElement?.matches(selector), what);
    const inWindow = () => page.evaluate(() => !!document.activeElement.closest('[role=dialog][aria-modal=true]'));
    const fits = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'the page is wider than the screen');

    await step('sign in', async () => {
      await open('/login');
      assert.equal(await page.locator('[x-data="passkeyLogin"]').count(), 1, 'one passkey sign-in');
      const passkey = page.getByRole('button', { name: 'Sign in with a passkey' });
      await passkey.waitFor();
      const asked = page.waitForRequest((r) => /passkey/i.test(r.url()));
      await passkey.click();
      await asked;
      assert.equal(await page.locator('input[type=email]').getAttribute('autocomplete'), 'email webauthn');
      await page.getByLabel('Remember me').waitFor();
      await fits();
    });
    const readable = async () => width < 768 && assert.deepEqual(await page.evaluate(() => [...document.querySelectorAll('input:not([type=checkbox], [type=radio], [type=range]), select, textarea')]
      .filter((el) => el.checkVisibility() && parseFloat(getComputedStyle(el).fontSize) < 16).map((el) => el.id || el.name)), [], 'a phone zooms into these fields');
    const described = (selector) => page.locator(selector).first().evaluate((el) => (el.getAttribute('aria-describedby') || '').split(' ').map((id) => document.getElementById(id)?.innerText || '').join(' | '));
    await step('sent to sign in', async () => {
      await open('/invoices');
      await page.getByText('Sign in to go on to the page you opened.').waitFor();
      await open('/login');
    });
    await step('creating an account', async () => {
      await open('/register');
      const password = page.locator('#password');
      assert.match(await described('#password'), /At least 8 characters, with letters and numbers/, 'what a password has to be is said first');
      assert.deepEqual(await page.evaluate(() => ['first_name', 'email', 'password', 'password_confirm'].map((id) => document.getElementById(id).autocomplete)), ['given-name', 'email', 'new-password', 'new-password']);
      for (const [field, value] of [['#first_name', 'New'], ['#last_name', 'Customer'], ['#email', `new-${width}@example.com`], ['#password', 'short'], ['#password_confirm', 'short']]) await page.fill(field, value);
      const show = page.locator('button[aria-controls=password]');
      assert.equal(await show.getAttribute('aria-label'), 'Show password');
      await show.click();
      assert.equal(await password.getAttribute('type'), 'text');
      await password.press('Enter');
      await page.locator('#password-error').waitFor();
      await focused('#password');
      assert.equal(await password.getAttribute('aria-invalid'), 'true');
      assert.match(await described('#password'), /At least 8 characters.*\|.*at least 8/i);
      assert.equal(await password.getAttribute('type') === 'text', await show.getAttribute('aria-pressed') === 'true', 'the button says what the field does');
      const links = page.locator('main a[href$="/login"]');
      assert.match(await links.last().evaluate((el) => getComputedStyle(el).textDecorationLine), /underline/);
      await readable();
      await fits();
    });
    await open('/login');
    await page.fill('input[type=email]', 'customer@example.com');
    await page.fill('input[type=password]', 'Smoke-pass-12345');
    await page.click('#login button[type=submit]');
    await page.waitForURL((url) => url.pathname !== '/login');

    const editor = '.EasyMDEContainer .CodeMirror textarea';
    const missing = async () => {
      const message = page.locator('#ticket-message-error');
      await message.waitFor();
      assert.match(await message.innerText(), /message/i);
      assert.equal(await message.getAttribute('role'), 'alert');
      assert.equal(await page.locator(editor).getAttribute('aria-invalid'), 'true');
      assert.equal(await page.locator(editor).getAttribute('aria-describedby'), 'ticket-message-error');
    };
    await step('new ticket without a message', async () => {
      await open('/tickets/create');
      await page.locator('label[for="editor"]').getByText('Message', { exact: true }).waitFor();
      assert.equal(await page.locator('#subject').evaluate((field) => field.form?.id), 'new-ticket', 'the subject belongs to the form');
      const create = page.locator('form:has(.EasyMDEContainer) button:not([type=button])');
      await create.click();
      await missing();
      await focused('#subject');
      await page.fill('#subject', 'Help');
      for (const select of ['#department', '#priority']) if (await page.locator(select).count()) await page.locator(select).selectOption({ index: 1 });
      await create.click();
      await focused(editor);
      await missing();
      await focused(editor);
      await fits();
    });
    await step('reply without a message', async () => {
      await open(`/tickets/${ticket}`);
      const send = page.locator('form:has(.EasyMDEContainer) button[type=submit]');
      await send.click();
      await missing();
      await focused(editor);
      await page.keyboard.type(`Still waiting ${pack} ${width}`);
      await send.click();
      await page.getByText(`Still waiting ${pack} ${width}`).first().waitFor();
      await page.locator('#ticket-message-error').waitFor({ state: 'detached' });
      assert.equal(await page.locator(editor).getAttribute('aria-invalid'), null);
    });
    await step('the bell and the password on the account', async () => {
      await open('/account/security');
      const bell = page.getByRole('button', { name: /Notifications/ }).first();
      const box = await bell.boundingBox();
      assert.ok(box.width >= 40 && box.height >= 40, `the bell is ${box.width} x ${box.height}`);
      assert.match(await described('#password'), /At least 8 characters/);
      assert.equal(await page.locator('#current_password').getAttribute('autocomplete'), 'current-password');
      await readable();
    });
    await step('what the total is made of', async () => {
      await open(`/invoices/${credited}`);
      const text = (await page.locator('main').innerText()).replace(/\s+/g, ' ');
      assert.match(text, /adjustments[^0-9]*-[^0-9]*5[.,]00[^0-9]*total[^0-9]*14[.,]00/i);
      assert.match(text, /refunded/i);
      const row = page.locator('tr:has-text("FIXTURE-1")');
      assert.match(await row.innerText(), /19[.,]00[\s\S]*5[.,]00/);
    });
    await step('paying with the keyboard', async () => {
      await open(`/invoices/${invoice}`);
      const pay = page.locator('[wire\\:click="openPaymentModal"], [wire\\:click*="PayModal"]').first();
      await pay.focus();
      await page.keyboard.press('Enter');
      const dialog = page.locator('[role=dialog][aria-modal=true]');
      await dialog.waitFor();
      await focused('[role=dialog][aria-modal=true]');
      assert.ok(await dialog.getAttribute('aria-label'), 'the window has a name');
      assert.equal(await dialog.locator('button[aria-label="Close"]').count(), 1, 'its cross has a name');
      for (const key of ['Shift+Tab', ...Array(14).fill('Tab'), 'Shift+Tab']) {
        await page.keyboard.press(key);
        assert.ok(await inWindow(), `${key} leaves the window for ${await page.evaluate(() => document.activeElement.outerHTML.slice(0, 120))}`);
      }
      for (const box of await page.locator('#wizarr-banner').all()) assert.equal(await box.isVisible(), false, 'a box lies over the window');
      assert.ok(await page.evaluate(() => !!document.querySelector('main').closest('[inert]')), 'the page behind it can be used');
      // A message while the window is open is over it, as wide as a phone, read aloud, and goes away when pressed.
      await page.evaluate(() => window.Livewire.dispatch('notify', [{ message: 'The payment was refused.', type: 'error' }]));
      const notice = page.locator('[role=status][data-pw-notices] > div');
      await notice.waitFor();
      assert.ok(await notice.evaluate((el) => !el.closest('[inert]')), 'the message is held back by the window');
      if (width < 768) assert.ok((await notice.boundingBox()).width >= width - 30, 'the message is narrow');
      await notice.click();
      await notice.waitFor({ state: 'detached' });
      // What a payment provider adds while the window is open can be used.
      assert.ok(await page.evaluate(() => { const added = document.body.appendChild(document.createElement('div')); const inert = added.closest('[inert]'); added.remove(); return !inert; }));
      // Leaving asks first, as the cross does: no keeps the window.
      page.once('dialog', (ask) => ask.dismiss());
      await page.keyboard.press('Escape');
      assert.ok(await dialog.isVisible(), 'no keeps the window');
      page.once('dialog', (ask) => ask.accept());
      await page.keyboard.press('Escape');
      await dialog.waitFor({ state: 'detached' });
      await page.waitForFunction(() => !document.querySelector('[inert]'));
      await focused('[wire\\:click*="Modal"]');
      await page.keyboard.press('Enter');
      await dialog.waitFor();
      await focused('[role=dialog][aria-modal=true]');
    });
    const cancel = page.getByRole('button', { name: 'Cancel subscription' });
    const asked = page.locator('[role=dialog][aria-modal=true]');
    await step('cancelling a subscription', async () => {
      await open(`/services/${service}`);
      await cancel.click();
      await asked.waitFor();
      assert.match(await asked.getAttribute('aria-label'), /^Cancel .+\?$/);
      // The day it ends is the day Paymenter has, and it is chosen from the start.
      const period = asked.getByRole('radio', { name: /^On \d+ \w+ \d{4}/ });
      assert.ok(await period.isChecked(), 'the end of the period is chosen first');
      const now = asked.getByRole('radio', { name: /^Now/ });
      await period.focus();
      await page.keyboard.press('ArrowDown');
      assert.ok(await now.isChecked(), 'the arrow keys choose');
      assert.match(await asked.innerText(), /You keep your access until then[\s\S]*not refunded automatically/);
      // A reason is asked for by Paymenter itself; without one nothing is cancelled.
      await period.check();
      page.once('dialog', (ask) => ask.accept());
      await asked.getByRole('button', { name: 'Cancel subscription' }).click();
      await asked.getByText(/reason field is required/i).waitFor();
      await fits();
    });
    await step('keeping the subscription', async () => {
      await asked.getByRole('button', { name: 'Keep subscription' }).click();
      await asked.waitFor({ state: 'detached' });
      await page.reload({ waitUntil: 'networkidle' });
      await cancel.waitFor();
    });
    if (width === 1440) await step('cancelled at the end of the period', async () => {
      await open(`/services/${overdue}`);
      await cancel.click();
      await asked.getByRole('radio', { name: /^When the period is over/ }).waitFor();
      await asked.locator('[name=reason]').fill('Too expensive');
      page.once('dialog', (ask) => ask.accept());
      await asked.getByRole('button', { name: 'Cancel subscription' }).click();
      await asked.waitFor({ state: 'detached' });
      await page.waitForLoadState('networkidle');
      assert.equal(await cancel.count(), 0, 'it can only be cancelled once');
    });
    await step('the pencil at the name is big enough to press', async () => {
      await open(`/services/${service}`);
      const pencil = page.locator('[wire\\:click="$set(\'editLabel\', true)"]');
      assert.equal(await pencil.evaluate((button) => {
        button.scrollIntoView({ block: 'center' });
        const box = button.getBoundingClientRect();
        const hit = document.elementFromPoint(box.x + box.width / 2, box.bottom + 5);
        return hit === button ? 'pencil' : `${hit?.tagName}.${hit?.className}`;
      }), 'pencil', 'a press just below it');
    });
    await step('one word for one thing', async () => {
      await open(`/services/${service}`);
      const facts = await page.locator('main').innerText();
      assert.match(facts, /Subscription:\s*Active/, 'the subscription says how it is');
      assert.doesNotMatch(facts, /Status:/, 'two different answers are both called Status');
      for (const url of ['/dashboard', '/services', '/invoices', '/tickets', `/services/${service}`, `/invoices/${invoice}`, `/tickets/${ticket}`]) {
        await open(url);
        assert.doesNotMatch(await page.locator('body').innerText(), /\b(Active Services|Services|Suspended)\b/, `${url} has another word for subscriptions`);
      }
    });
    await step('every subscription once', async () => {
      await open('/services');
      // By name: a button in the same row ("View", "Manage") says whose it is to a screen reader only, and the notice about a new one links to it too.
      const links = await page.locator('main a[href*="/services/"]').evaluateAll((all) => all.filter((el) => el.checkVisibility() && /\/services\/\d+$/.test(el.href) && !el.getAttribute('aria-label') && !el.querySelector('.sr-only') && !el.closest('#wizarr-banner')).map((el) => el.href));
      assert.deepEqual(links.filter((url, at) => links.indexOf(url) !== at), [], 'a subscription stands there twice');
      // A design may show one as a row with only a button.
      assert.ok(await page.locator('main a[href*="/services/"]:visible').evaluateAll((all) => all.some((el) => /\/services\/\d+$/.test(el.href) && !el.closest('#wizarr-banner'))), 'no subscription is shown');
      await fits();
    });
    await step('the question about news stays on Home', async () => {
      await open('/services');
      assert.equal(await page.locator('#paywarr-ask').count(), 0);
      await open('/dashboard');
      const news = page.locator('main #paywarr-ask');
      if (await news.count()) assert.equal(await news.evaluate((el) => getComputedStyle(el).position), 'static', 'it lies over the page');
      await fits();
    });
    await step('a page with nothing on it leads on', async () => {
      for (const url of ['/paywarr/challenge', '/paywarr/movie-night', '/paywarr/whats-new', '/paywarr/yearly', '/paywarr/friend-pass']) {
        await open(url);
        const on = page.locator('main').getByRole('link', { name: /^(See what you can watch|Your subscriptions|See subscriptions)$/ });
        assert.equal(await on.count(), 1, `${url} has no way on`);
      }
      await fits();
    });
    await step('the only product of its group', async () => {
      await open('/');
      const narrow = await page.locator('.pw-offer-what, .pw-offer-buy').evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().width)).filter((w) => w > 0 && w < 240));
      assert.ok(await page.locator('.pw-offer').count() > 0, 'no such card');
      assert.deepEqual(narrow, [], 'a part of the card is too narrow to read');
      await fits();
    });
    await step('from a plan to the cart', async () => {
      await open('/products/streaming/standard');
      await page.locator('main').getByRole('link', { name: 'Choose', exact: true }).first().click();
      await page.waitForURL(/checkout/);
      await page.getByRole('button', { name: 'Add to cart', exact: true }).click();
      await page.waitForURL(/\/cart/);
      await page.getByRole('button', { name: 'Place order', exact: true }).waitFor();
      await fits();
    });
    await step('every page has its own title', async () => {
      const titles = [];
      for (const url of ['/', '/dashboard', '/services', '/invoices', '/tickets']) { await open(url); titles.push((await page.title()).replace(/\s+/g, ' ')); }
      assert.equal(new Set(titles).size, titles.length, titles.join(' | '));
    });
    await context.close();
  }));
  // What Paymenter's own pages can do, drawn by the design. Once and last: a new password logs the others out.
  const words = 'Smoke-pass-12345';
  const signIn = async (password) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
    await context.route((url) => url.origin !== new URL(base).origin, (route) => route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', (e) => /^\w{20}$/.test(e.message) || problems.push(`account script: ${e.message}`));
    await page.goto(`${base}/login`, { waitUntil: 'networkidle' });
    await page.fill('input[type=email]', 'customer@example.com');
    await page.fill('#password', password);
    await page.locator('#login button[type=submit]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
    return page;
  };
  const step = async (name, run) => { try { await run(); } catch (error) { problems.push(`account, ${name}: ${error.message.split('\n').slice(0, 8).join(' ')}`); } };
  const page = await signIn(words);
  const open = (url) => page.goto(base + url, { waitUntil: 'networkidle' });
  const confirm = (name) => page.locator('.fixed').getByRole('button', { name, exact: true }).click();
  await step('one heading and one menu on every page', async () => {
    for (const url of ['/account', '/account/security', '/account/credits', '/account/payment-methods', '/account/notifications']) {
      await open(url);
      assert.equal(await page.locator('h1:visible').count(), 1, `headings on ${url}`);
      assert.equal(await page.locator('.pw-subtabs a[aria-current=page]:visible').count(), 1, `the menu says where you are on ${url}`);
    }
  });
  await step('changing plan', async () => {
    await open(`/services/${service}/upgrade`);
    const go = page.locator('.pw-swap-sum button');
    assert.ok(await go.isDisabled(), 'the plan the customer has cannot be bought again');
    await page.locator('.pw-swap-plan input').nth(1).check();
    await page.waitForFunction(() => !document.querySelector('.pw-swap-sum button').disabled);
    const sum = await page.locator('.pw-swap-sum').innerText();
    assert.match(sum, /You get back/, 'a cheaper plan gives something back');
    assert.doesNotMatch(sum, /-\d/, 'a sum below zero');
  });
  await step('notifications', async () => {
    await open('/account/notifications');
    const box = page.getByLabel(/^Mail: /).first();
    const was = await box.isChecked();
    await box.evaluate((el) => el.click());
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByText('preferences updated', { exact: false }).first().waitFor();
    await open('/account/notifications');
    assert.equal(await box.isChecked(), !was, 'the choice was not saved');
  });
  await step('a saved card', async () => {
    await open('/account/payment-methods');
    await page.getByRole('button', { name: 'Remove: Visa **** 4242' }).click();
    await confirm('Yes, Remove');
    await page.getByRole('button', { name: 'Remove: Visa **** 4242' }).waitFor({ state: 'detached' });
  });
  await step('logging out another device', async () => {
    const other = await signIn(words);
    await open('/account/security');
    const rows = page.getByRole('button', { name: /^Log out: / });
    const before = await rows.count();
    await rows.first().click();
    await page.waitForFunction((n) => document.querySelectorAll('[aria-label^="Log out: "]').length < n, before);
    await other.context().close();
  });
  await step('a new password', async () => {
    const change = async (from, to) => {
      await open('/account/security');
      for (const [field, value] of [['#current_password', from], ['#password', to], ['#password_confirmation', to]]) await page.fill(field, value);
      await page.getByRole('button', { name: 'Change password' }).click();
    };
    await change('not-my-password-1', 'Other-pass-12345');
    await page.getByText('password is incorrect').first().waitFor();
    await change(words, 'Other-pass-12345');
    await page.waitForFunction(() => document.querySelector('#current_password').value === '');
    await (await signIn('Other-pass-12345')).context().close();
    await change('Other-pass-12345', words);
    await page.waitForFunction(() => document.querySelector('#current_password').value === '');
  });
  await step('two-factor', async () => {
    const code = (secret, ahead = 0) => {
      const bits = [...secret].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
      const time = Buffer.alloc(8);
      time.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + ahead));
      const hash = crypto.createHmac('sha1', Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)))).update(time).digest();
      return String((hash.readUInt32BE(hash[19] & 15) & 0x7fffffff) % 1e6).padStart(6, '0');
    };
    await open('/account/security');
    await page.getByRole('button', { name: 'Enable two-factor authentication' }).click();
    const secret = (await page.locator('.pw-set-qr code').innerText()).trim();
    await page.fill('#two_factor_code', code(secret));
    await page.locator('#two_factor_code').press('Enter');
    await page.getByRole('button', { name: 'Disable two-factor authentication' }).waitFor();
    const other = await signIn(words);
    assert.match(other.url(), /2fa/, 'a code is asked for');
    await other.fill('#code', '000000');
    await other.locator('#code-error').waitFor();
    await other.fill('#code', code(secret)); // The sixth digit sends it.
    await other.waitForURL((url) => !/2fa/.test(url.pathname));
    await other.context().close();
    await page.getByRole('button', { name: 'Disable two-factor authentication' }).click();
    await confirm('Disable two-factor authentication');
    await page.getByRole('button', { name: 'Enable two-factor authentication' }).waitFor();
  });
  await step('adding credit', async () => {
    await open('/account/credits');
    await page.fill('#amount', '0.01'); // Too little: an invoice here would wait for the next design.
    await page.getByRole('button', { name: 'Add credit' }).click();
    await page.locator('#amount-error').waitFor();
  });
  await browser.close();
  if (problems.length) {
    console.error(`${pack}: ${problems.length} problems in the customer's way\n  ${problems.join('\n  ')}`);
    process.exit(1);
  }
  console.log(`${pack}: signing in, asking for help, subscriptions, invoices, the account pages and the payment window passed`);
})();
