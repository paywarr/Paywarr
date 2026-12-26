// The Christmas calendar and the effects in a browser, in the Paymenter that
// tests/seasons/integration/run.sh started (BASE). The customer there opened
// doors 1, 2, 4, 5, 6 and 9 (door 5: a friend code); the effect is "winter" on
// every page except paying.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.BASE;
const year = new Date().getFullYear();
const december = new Date().getMonth() === 11;
const pass = (what) => console.log(`  ok    ${what}`);

(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const watch = (page, who) => {
    page.on('response', (r) => { if (r.status() >= 500) errors.push(`${who}: ${r.status()} ${r.url()}`); });
    page.on('pageerror', (e) => errors.push(`${who}: ${e.message}`));
  };
  const signIn = async (page, email) => {
    await page.goto(base + '/login', { waitUntil: 'networkidle' });
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', 'Calendar-pass-12345');
    await page.click('form button[type=submit]');
    await page.waitForURL((url) => url.pathname !== '/login');
  };
  let admin = null;
  try {
    // The customer.
    const context = await browser.newContext();
    await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: base });
    const page = await context.newPage();
    watch(page, 'customer');
    await signIn(page, 'calendar@example.com');
    if (process.env.THEMED) {
      // Paywarr's own design: the card at the top, and the number of doors in the menu, drawn by the built stylesheet.
      await page.goto(base + '/dashboard', { waitUntil: 'networkidle' });
      if (december) {
        const card = page.locator('a[data-seasons-calendar]');
        assert.equal(await card.count(), 1, 'one card for the calendar');
        assert.match(await card.innerText(), /\d+ door\(s\) ready to open/);
        const count = page.locator('a[href$="/christmas-calendar"] .pw-count').first();
        assert.match(await count.textContent(), /\d+ door\(s\) ready to open/, 'the menu says how many doors are ready');
        assert.equal(await count.evaluate((el) => getComputedStyle(el).minWidth), '20px', 'the shared stylesheet has the number\'s look');
      }
      assert.deepEqual(errors, []);
      pass('in Paywarr\'s own design: the calendar\'s card and its number in the menu');
      return;
    }
    await page.goto(base + '/christmas-calendar', { waitUntil: 'networkidle' });
    // Paywarr asks a new customer about mail in the bottom corner: answer it first.
    const ask = page.locator('#paywarr-ask button[data-on="0"]');
    if (await ask.count()) {
      await ask.click();
      await page.locator('#paywarr-ask').waitFor({ state: 'detached' });
    }
    if (process.env.SHOT) await page.screenshot({ path: process.env.SHOT.replace(/\.png$/, '-customer.png'), fullPage: true });

    // The calendar owns its holiday presentation; no global theme or extra snow canvas.
    const festive = page.locator('.xc.xc-festive');
    await festive.waitFor();
    assert.equal(await festive.locator('.xc-scene[aria-hidden=true]').count(), 1);
    assert.equal(await festive.locator('.xc-hero-art[aria-hidden=true]').count(), 1);
    assert.equal(await festive.locator('.xc-door').count(), 24);
    assert.equal(await festive.locator('.xc-24 .xc-eve-art[aria-hidden=true]').count(), 1);
    assert.equal(await festive.evaluate(el => getComputedStyle(el).getPropertyValue('--xc-accent').trim()), '#ffcf70');
    assert.equal(await festive.locator('.xc-hero').evaluate(el => getComputedStyle(el).backgroundImage !== 'none'), true);
    pass('the calendar has its own Christmas palette and decorative artwork');

    // The gift as stored, after a reload, and copying its code.
    const code = (await page.locator('.xc-won code').first().innerText()).trim();
    assert.match(code, /^XMAS-[A-Z0-9]{4}-[A-Z0-9]{4}$/, 'the friend code from door 5 is shown');
    await page.getByRole('button', { name: 'Copy code' }).first().click();
    await page.locator('.xc-copied', { hasText: 'Copied' }).first().waitFor();
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), code);
    pass('the gifts opened are on the page; "Copy code" copies the code and says so');

    // The result is always read from a previously stored gift, even outside December.
    await page.goto(base + '/christmas-calendar?opened=5', { waitUntil: 'networkidle' });
    const celebration = page.getByRole('dialog', { name: 'Your Christmas gift' });
    await celebration.waitFor();
    assert.equal(await celebration.locator('.xc-gift-lid').count(), 1);
    assert.ok(await celebration.locator('.xc-confetti i').count() >= 24);
    const reward = await page.locator('.xc-msg-ok').innerText();
    assert.equal(await celebration.locator('.xc-celebration-result').innerText(), reward);
    if (process.env.SHOT) await page.screenshot({ path: process.env.SHOT.replace(/\.png$/, '-celebration.png'), fullPage: false, animations: 'disabled' });
    await page.keyboard.press('Escape');
    await celebration.waitFor({ state: 'hidden' });
    await page.waitForURL(url => !url.searchParams.has('opened'));
    assert.ok(!new URL(page.url()).searchParams.has('opened'), 'dismissal removes the reveal marker');
    await page.reload({ waitUntil: 'networkidle' });
    assert.equal(await celebration.count(), 0, 'refresh does not replay a dismissed gift');
    await page.goto(base + '/christmas-calendar?opened=25', { waitUntil: 'networkidle' });
    assert.equal(await celebration.count(), 0, 'an invalid door cannot display a gift');
    await page.goto(base + '/christmas-calendar', { waitUntil: 'networkidle' });
    pass('a stored reward gets a big, dismissible celebration without replay after reload');

    if (december) {
      // A door with the keyboard: focus it, Enter, the gift shows and stays after a reload.
      const door = page.locator('form.xc-ready button[type=submit]').first();
      const label = await door.getAttribute('aria-label');
      const day = Number(label.replace(/\D+/g, ''));
      await door.focus();
      await Promise.all([page.waitForURL(/opened=/), page.keyboard.press('Enter')]);
      await page.locator('.xc-msg-ok').waitFor();
      await celebration.waitFor();
      await celebration.getByRole('button', { name: 'Continue' }).click();
      await celebration.waitFor({ state: 'hidden' });
      await page.waitForURL(url => !url.searchParams.has('opened'));
      await page.reload({ waitUntil: 'networkidle' });
      assert.equal(await page.locator(`#xc-door-${day}.xc-open`).count(), 1, `door ${day} is open after a reload`);
      assert.equal(await page.getByRole('button', { name: label }).count(), 0, 'and no longer a button');
      pass(`door ${day} opened with the keyboard; its gift is there after a reload`);
      const jump = page.locator('.xc-jump a');
      if (await jump.count()) {
        await jump.click();
        assert.match(page.url(), /#xc-door-\d+$/);
        pass('"Go to today\'s door" goes to it');
      }
    } else {
      console.log('  -     not December: opening a door in the browser is left out (the doors are locked); the scenarios cover opening');
    }

    // The effect: its own file, kept by the browser; the visitor's choice is remembered.
    const src = await page.locator('script[src*="/paywarr-seasons/"]').getAttribute('src');
    assert.match(src, /^\/paywarr-seasons\/[a-f0-9]{16}\/seasons\.js$/);
    const script = await page.request.get(base + src);
    assert.equal(script.status(), 200);
    assert.match(script.headers()['cache-control'], /immutable/);
    assert.match(script.headers()['content-type'], /javascript/);
    const toggle = page.locator('.paywarr-seasons-toggle');
    await toggle.waitFor();
    assert.equal(await page.locator('canvas[aria-hidden=true]').count(), 1);
    // Livewire navigation can retain the previous page's fixed overlay.
    await page.evaluate(() => {
      document.body.insertAdjacentHTML('beforeend', '<div data-shop-buy></div>');
      window.__paywarrSeasons.ensure();
    });
    assert.equal(await toggle.count(), 0);
    assert.equal(await page.locator('canvas[aria-hidden=true]').count(), 0);
    await page.evaluate(() => {
      document.querySelector('[data-shop-buy]').remove();
      window.__paywarrSeasons.ensure();
    });
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-pressed'), 'false');
    await page.goto(base + '/dashboard', { waitUntil: 'networkidle' });
    await toggle.waitFor();
    assert.equal(await page.locator('.xc-festive, .xc-scene').count(), 0, 'Christmas decoration stays on its page');
    assert.equal(await toggle.getAttribute('aria-pressed'), 'false', 'turned off stays off on the next page');
    if (december) assert.equal(await page.locator('a[data-seasons-calendar]').count(), 1, 'the calendar has one card on the dashboard');
    await toggle.click();
    pass('the effect script is its own file, kept a year; turning it off is remembered');

    await page.goto(base + '/cart', { waitUntil: 'networkidle' });
    assert.equal(await page.locator('[data-paywarr-seasons]').count(), 0, 'no effect in the cart');
    assert.equal(await page.locator('.paywarr-seasons-toggle').count(), 0);
    pass('"every page except paying": nothing in the cart');

    await page.goto(base + '/dashboard', { waitUntil: 'networkidle' });
    await toggle.waitFor();
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await toggle.waitFor({ state: 'detached' });
    await page.reload({ waitUntil: 'networkidle' });
    assert.equal(await page.locator('.paywarr-seasons-toggle').count(), 0, 'less motion: no button after a reload either');
    pass('asking for less motion takes the effect and its button away');
    await context.close();

    // The admin page.
    admin = await (await browser.newContext()).newPage();
    watch(admin, 'admin');
    await signIn(admin, 'admin@example.com');
    await admin.goto(base + '/admin/paywarr-seasons-calendar', { waitUntil: 'networkidle' });
    if (process.env.SHOT) await admin.screenshot({ path: process.env.SHOT, fullPage: false });
    await admin.getByRole('button', { name: 'Preview' }).click();
    await admin.getByRole('combobox', { name: 'December' }).selectOption('4');
    await admin.getByRole('button', { name: 'Show' }).click();
    await admin.getByText('On December 4 customers can open doors 1 to 4').waitFor();
    assert.ok((await admin.content()).includes('Discount on the next invoice'), 'the preview has the estimate');
    pass('"Preview": the doors open on December 4 and what a customer can expect');

    await admin.getByRole('button', { name: 'Customer\'s gifts' }).click();
    await admin.getByPlaceholder('ID or email').fill('calendar@example.com');
    await admin.getByRole('button', { name: 'Show' }).click();
    await admin.getByText(`seasons_calendar_${year}`).waitFor();
    if (process.env.SHOT) await admin.screenshot({ path: process.env.SHOT.replace(/\.png$/, '-gifts.png'), fullPage: true });
    const gifts = await admin.content();
    assert.ok(gifts.includes(code) && gifts.includes('15% used on invoice'), 'the customer\'s code and used discount');
    pass('"Customer\'s gifts": the doors, the code, the discount used on its invoice, and where it is kept');

    await admin.getByRole('button', { name: `Year: ${year}` }).click();
    await admin.getByRole('combobox', { name: 'Show the plan for' }).selectOption(String(year + 1));
    await admin.getByRole('button', { name: 'Show' }).click();
    await admin.getByText(`The plan for ${year + 1}: customers see it from December 1, ${year + 1}`).waitFor();
    pass('"Year": next year\'s plan can be shown and made ready');

    // Christmas rewards: the starter library (80 rewards).
    await admin.goto(base + '/admin/paywarr-seasons-rewards', { waitUntil: 'networkidle' });
    await admin.getByRole('button', { name: 'Install the starter library' }).click();
    await admin.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
    await admin.getByText('Added 80 reward(s)').waitFor();
    await admin.getByText('Cocoa day', { exact: true }).waitFor();
    pass('"Christmas rewards": the starter library installs');

    // Next year's plan (nothing opened there): the tabs, then Shuffle into a draft and Publish.
    await admin.goto(base + '/admin/paywarr-seasons-calendar', { waitUntil: 'networkidle' });
    await admin.getByRole('button', { name: `Year: ${year}` }).click();
    await admin.getByRole('combobox', { name: 'Show the plan for' }).selectOption(String(year + 1));
    await admin.getByRole('button', { name: 'Show' }).click();
    await admin.getByText(`The plan for ${year + 1}`).first().waitFor();
    await admin.getByRole('tab', { name: 'Odds & Rules' }).click();
    await admin.getByText('The library and these rules can fill a whole calendar.').waitFor();
    pass('"Odds & Rules": the odds as bars, checked against the library');
    await admin.getByRole('tab', { name: 'Calendar Builder' }).click();
    await admin.getByRole('button', { name: 'Gift pool' }).click();
    await admin.getByRole('heading', { name: 'Gift pool' }).waitFor();
    await admin.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await admin.getByText('Saved').first().waitFor();
    pass('"Gift pool": the ready pool opens and saves');
    await admin.getByRole('button', { name: 'Shuffle', exact: true }).click();
    await admin.getByRole('alertdialog').getByRole('button', { name: 'Shuffle' }).click();
    await admin.getByText('Shuffled 24 door(s) into the draft').waitFor();
    await admin.getByText('Draft.').first().waitFor();
    if (process.env.SHOT) await admin.screenshot({ path: process.env.SHOT.replace(/\.png$/, '-builder.png'), fullPage: true });
    pass('"Shuffle": next year\'s 24 doors get rewards in a draft');
    await admin.getByRole('button', { name: 'Publish' }).click();
    await admin.getByRole('alertdialog').getByRole('button', { name: 'Publish' }).click();
    await admin.getByText('Published 24 door(s)').waitFor();
    pass('"Publish": the draft becomes next year\'s plan');

    // Winners and claims: the customer's opened doors, with search.
    await admin.goto(base + '/admin/paywarr-seasons-winners', { waitUntil: 'networkidle' });
    await admin.getByText('calendar@example.com').first().waitFor();
    if (process.env.SHOT) await admin.screenshot({ path: process.env.SHOT.replace(/\.png$/, '-winners.png'), fullPage: true });
    pass('"Christmas winners": the doors customers opened, with who and what');

    // The customer's page on a phone, light and dark: nothing wider than the screen.
    for (const scheme of ['light', 'dark']) {
      const phone = await browser.newContext({ viewport: { width: 375, height: 812 }, colorScheme: scheme, reducedMotion: 'reduce' });
      const mobile = await phone.newPage();
      watch(mobile, 'phone');
      await signIn(mobile, 'calendar@example.com');
      await mobile.goto(base + '/christmas-calendar', { waitUntil: 'networkidle' });
      await mobile.goto(base + '/christmas-calendar?opened=5', { waitUntil: 'networkidle' });
      const mobileGift = mobile.getByRole('dialog', { name: 'Your Christmas gift' });
      await mobileGift.waitFor();
      assert.equal(await mobileGift.locator('.xc-gift-lid').evaluate(el => getComputedStyle(el).animationName), 'none');
      assert.equal(await mobileGift.locator('.xc-celebration-result').evaluate(el => getComputedStyle(el).opacity), '1');
      await mobileGift.getByRole('button', { name: 'Continue' }).click();
      await mobileGift.waitFor({ state: 'hidden' });
      const wide = await mobile.evaluate(() => document.documentElement.scrollWidth);
      assert.ok(wide <= 375, `the calendar fits a 375 px phone (${scheme}): ${wide} px`);
      if (process.env.SHOT) await mobile.screenshot({ path: process.env.SHOT.replace(/\.png$/, `-phone-${scheme}.png`), fullPage: true });
      await phone.close();
    }
    pass('the calendar on a phone, light and dark: no sideways scrolling');

    assert.deepEqual(errors, [], 'no server errors or script errors');
  } catch (error) {
    // What the admin page showed when it failed: errors, open dialogs, buttons and fields.
    console.error('errors so far:', errors);
    if (admin) {
      console.error('admin url:', admin.url());
      console.error('getByLabel December:', await admin.getByLabel('December').evaluateAll((els) => els.map((e) => `${e.tagName}#${e.id} labelledby=${e.getAttribute('aria-labelledby')}`)).catch((e) => String(e)));
      console.error('modal styles:', await admin.evaluate(() => ['.fi-modal-open', '.fi-modal-open .fi-modal-window', '.fi-modal-open label', '.fi-modal-open select'].map((q) => {
        const el = document.querySelector(q);
        if (!el) return q + ': none';
        const c = getComputedStyle(el);
        return `${q}: display=${c.display} visibility=${c.visibility} opacity=${c.opacity} inert=${el.closest('[inert]') ? 'yes' : 'no'} ariaHidden=${el.closest('[aria-hidden=true]') ? 'yes' : 'no'} cls=${el.className}`;
      })).catch((e) => String(e)));
      console.error('aria:', await admin.locator('.fi-modal-open').first().ariaSnapshot({ timeout: 1000 }).catch((e) => String(e)));
      console.error(await admin.evaluate(() => JSON.stringify({
        dialogs: [...document.querySelectorAll('[role=dialog], .fi-modal')].map((d) => ({ cls: d.className, open: d.offsetParent !== null, text: d.innerText.slice(0, 200), html: d.outerHTML.replace(/\s+/g, ' ').slice(0, 300) })),
        buttons: [...document.querySelectorAll('button')].filter((b) => b.offsetParent !== null).map((b) => b.innerText.trim()).filter(Boolean),
        wrappers: [...document.querySelectorAll('.fi-modal-open [data-field-wrapper]')].map((w) => w.outerHTML.replace(/\s+/g, ' ').slice(0, 3000)),
        fields: [...document.querySelectorAll('select, input')].map((f) => ({ id: f.id, name: f.name, label: f.labels?.[0]?.innerText, aria: f.getAttribute('aria-label'), visible: f.offsetParent !== null })),
      }, null, 1)).catch((e) => String(e)));
    }
    throw error;
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
