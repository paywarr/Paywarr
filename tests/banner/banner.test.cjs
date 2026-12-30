/*
 * Drives the banner's script in Chromium through its states, with the status
 * check answered by Playwright. Run through ./run.sh.
 */
const { chromium, devices } = require('playwright');
const base = 'http://127.0.0.1:' + (process.env.PORT || 8778);
let failures = 0;
const check = (cond, what) => { console.log((cond ? '  ok    ' : '  FAIL  ') + what); if (!cond) failures++; };

(async () => {
  const browser = await chromium.launch();
  const out = process.argv[2];

  // Mobile server list: emulate the real Filament wrappers (not just a bare button).
  for (const width of [320, 375, 390, 430]) {
    const page = await browser.newPage({ viewport: { width, height: 800 } });
    for (const dark of [true, false]) {
      await page.setContent(`<html class="${dark ? 'dark' : ''}"><head><style>
        body{margin:12px;font:14px system-ui} .fi-ta-table{width:100%;border-collapse:collapse}
        .fi-ta-header-row{background:#202a3c} .fi-ta-header-cell{background:#101827;padding:8px}
        .fi-ta-header-toolbar{display:flex;justify-content:flex-end}
        .fi-ta-header-toolbar>div{display:flex;width:70%}
        .fi-ta-search-field{width:100%}.fi-input-wrp{width:100%}
        .fi-ta-actions{display:flex;flex-wrap:wrap;justify-content:flex-end}
        .fi-link{display:inline-flex;flex-wrap:wrap;align-items:center;gap:6px;max-width:64px}
        .fi-link svg{width:16px;height:16px}.fi-link-label{white-space:nowrap}
      </style></head><body><div class="fi-ta-ctn">
      <div class="fi-ta-header-toolbar"><div><div class="fi-ta-search-field"><input class="fi-input-wrp" aria-label="Search servers"></div></div></div>
      <table class="fi-ta-table"><thead><tr class="fi-ta-header-row"><th class="fi-ta-header-cell"><input type="checkbox" aria-label="Select all"></th><th class="fi-ta-header-cell"><button>Name</button></th><th class="fi-ta-header-cell">Setup</th><th class="fi-ta-header-cell"></th></tr></thead>
      <tbody><tr class="fi-ta-row wa-catalog-row wa-server-row">
      <td class="fi-ta-cell"><input type="checkbox" aria-label="Select server"></td>
      <td class="fi-ta-cell fi-ta-cell-name"><div class="fi-ta-text"><b>Jellyfin</b><div>Jellyfin · #2</div></div></td>
      <td class="fi-ta-cell fi-ta-cell-setup"><div class="fi-ta-text">Not tested</div></td>
      <td class="fi-ta-cell"><div class="fi-ta-actions"><a class="fi-link" href="#edit"><svg aria-hidden="true" viewBox="0 0 16 16"><path d="M1 1L15 15"/></svg><span class="fi-link-label">Rediger</span></a></div></td>
      </tr><tr class="fi-ta-row wa-catalog-row wa-server-row"><td class="fi-ta-cell fi-ta-cell-name"><b>Read-only server</b></td><td class="fi-ta-cell fi-ta-cell-setup">Not tested</td></tr></tbody></table></div></body></html>`);
      await page.addStyleTag({ path: require('path').join(__dirname, '../../public/paywarr-admin/admin.css') });
      const row = page.locator('.wa-server-row').first();
      const name = await row.locator('.fi-ta-cell-name').boundingBox();
      const status = await row.locator('.fi-ta-cell-setup').boundingBox();
      const edit = await row.getByRole('link', {name:'Rediger'}).boundingBox();
      const icon = await row.locator('.fi-link svg').boundingBox();
      const label = await row.locator('.fi-link-label').boundingBox();
      const box = await row.boundingBox();
      const toolbar = await page.locator('.fi-ta-header-toolbar').boundingBox();
      const search = await page.getByRole('textbox', {name:'Search servers'}).boundingBox();
      const readOnly = page.locator('.wa-server-row').last();
      const readOnlyName = await readOnly.locator('.fi-ta-cell-name').boundingBox();
      const readOnlyStatus = await readOnly.locator('.fi-ta-cell-setup').boundingBox();
      const context = width + 'px ' + (dark ? 'dark' : 'light');
      check(name && status && edit && box && Math.abs(name.x - status.x) <= 2 &&
        Math.abs((edit.y + edit.height / 2) - (name.y + name.height / 2)) <= 2 &&
        edit.x >= name.x + name.width - 2 && edit.height >= 44 &&
        box.height <= 120 && box.x + box.width <= width + 1,
        'server name/status aligned, edit reachable and compact at ' + context);
      check(icon && label && Math.abs(icon.y + icon.height/2 - label.y - label.height/2) <= 2 &&
        icon.x + icon.width <= label.x + 1, 'edit icon and text stay on one line at ' + context);
      check(search && toolbar && search.width >= toolbar.width - 40 &&
        search.x >= toolbar.x && search.x + search.width <= toolbar.x + toolbar.width + 2,
        'search fills toolbar without overflow at ' + context);
      check(await page.locator('thead th').evaluateAll(cells => cells.every(cell => getComputedStyle(cell).backgroundColor === 'rgba(0, 0, 0, 0)')),
        'header has one continuous background at ' + context);
      check(readOnlyName && readOnlyStatus && Math.abs(readOnlyName.x - readOnlyStatus.x) <= 2 && readOnlyStatus.y >= readOnlyName.y,
        'no-action record keeps status aligned at ' + context);
      check(await page.getByRole('checkbox', {name:'Select all'}).isVisible() &&
        await page.getByRole('checkbox', {name:'Select server'}).isVisible() &&
        await page.getByRole('button', {name:'Name'}).isVisible(), 'mobile selection and sorting retained at ' + context);
    }
    await page.close();
  }

  // Only a matching response confirms a mail preference. Errors must leave a retry.
  {
    const page = await browser.newPage({ viewport: { width: 320, height: 320 } });
    let calls = 0;
    await page.route('**/paywarr/mail-list', r => {
      calls++;
      if (calls === 1) return r.fulfill({ status: 419, body: 'Expired' });
      if (calls === 2) return r.fulfill({ json: { on: true } });
      return r.fulfill({ json: { on: false } });
    });
    await page.goto(base + '/mail.html');
    const decline = page.locator('[data-on="0"]');
    for (let i = 0; i < 2; i++) {
      await decline.click({ timeout: 2000 });
      await page.locator('#paywarr-ask [role=alert]').waitFor({ state: 'visible', timeout: 2000 });
      check(await decline.isEnabled() && !(await page.getByText('Thank you!').isVisible()), 'failed preference can be retried');
    }
    await decline.click();
    await page.getByText('Thank you!').waitFor({ timeout: 2000 });
    check(calls === 3, 'only a confirmed preference is acknowledged');
    await page.close();
  }

  // 1. Just paid: "being prepared" turns into "ready" by itself, then stops asking.
  {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const answers = [
      { state: 'preparing', key: 'service-7', inviteUrl: '' },
      { state: 'preparing', key: 'service-7', inviteUrl: '' },
      { state: 'ready', key: 'service-7', inviteUrl: 'https://join.example.com/j/NEW123' },
    ];
    let calls = 0;
    await page.route('**/paywarr/status', r => r.fulfill({ json: answers[Math.min(calls++, answers.length - 1)] }));
    await page.goto(base + '/dark-preparing.html');
    check(await page.isVisible('text=Your access is being prepared'), 'starts as "being prepared"');
    await page.waitForSelector('#wizarr-banner[data-state="ready"]', { timeout: 12000 });
    check(await page.isVisible('text=Your access is ready'), 'switches to "ready" without reloading');
    check(await page.getAttribute('[data-invite]', 'href') === 'https://join.example.com/j/NEW123', 'button points at the new invitation');
    check(!(await page.isVisible('text=Your access is being prepared')), 'old text hidden');
    const before = calls; await page.waitForTimeout(4000);
    check(calls === before, 'stops asking once ready (' + calls + ' calls)');
    await page.close();
  }

  // 2. Customer already created the user: banner disappears.
  {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state: 'done' } }));
    await page.goto(base + '/dark-ready.html');
    await page.waitForTimeout(500);
    check(!(await page.$('#wizarr-banner')), 'removed when the link has been used');
    await page.close();
  }

  // 3. Closing it keeps it closed for this state, but a new state shows again.
  {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    let state = 'ready';
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state, key: 'service-7', inviteUrl: state === 'ready' ? 'https://invite.example.com/j/AB12CD' : '' } }));
    await page.goto(base + '/dark-ready.html');
    await page.click('#wizarr-banner [data-close]');
    check(!(await page.isVisible('#wizarr-banner')), 'close button hides it');
    await page.goto(base + '/dark-ready.html');
    await page.waitForTimeout(300);
    check(!(await page.isVisible('#wizarr-banner')), 'stays hidden on the next page');
    state = 'expired';
    await page.goto(base + '/dark-ready.html');
    await page.waitForSelector('#wizarr-banner[data-state="expired"]', { timeout: 3000 }).catch(() => {});
    check(await page.isVisible('text=Your invitation link has expired'), 'shows again when the link has expired');
    await ctx.close();
  }

  // 4. The check fails while preparing: keeps trying.
  {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    let calls = 0;
    await page.route('**/paywarr/status', r => { calls++; return calls < 3 ? r.fulfill({ status: 500, body: 'oops' }) : r.fulfill({ json: { state: 'ready', key: 'service-7', inviteUrl: 'https://join.example.com/j/LATE' } }); });
    await page.goto(base + '/dark-preparing.html');
    await page.waitForSelector('#wizarr-banner[data-state="ready"]', { timeout: 12000 }).catch(() => {});
    check(await page.isVisible('text=Your access is ready'), 'recovers after failed checks (' + calls + ' calls)');
    await page.close();
  }

  // 4b. In a page it stands first in <main>, covers nothing, and there is one invitation: the dashboard's list gives
  // way to it and comes back when it is closed; a page with the link in its own steps keeps those instead.
  {
    const link = 'https://invite.example.com/j/AB12CD';
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    let inside = '';
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state: 'ready', key: 'service-7', inviteUrl: link } }));
    await page.route('**/dark-ready.html', async r => {
      const response = await r.fetch();
      await r.fulfill({ response, body: (await response.text()).replace(/<main>.*?<\/main>/s, `<main><div id="content" style="padding:0 60px"><h1>Page</h1>${inside}</div></main>`) });
    });
    inside = `<div data-pw-invites><a href="${link}">Create it</a></div>`;
    for (const width of [1440, 768, 390]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto(base + '/dark-ready.html');
      await page.waitForTimeout(300);
      const seen = await page.evaluate(() => { const el = document.querySelector('#wizarr-banner'), b = el.getBoundingClientRect(), h = document.querySelector('h1').getBoundingClientRect(); return { first: el.parentElement.tagName === 'MAIN' && !el.previousElementSibling, position: getComputedStyle(el).position, apart: b.bottom <= h.top, line: Math.abs(b.left - h.left) }; });
      check(seen.first && seen.position === 'static' && seen.apart && seen.line <= 1, `first in the page, in line with it at ${width}px ${JSON.stringify(seen)}`);
      check(!(await page.isVisible('[data-pw-invites]')), `the dashboard's list gives way at ${width}px`);
    }
    await page.click('#wizarr-banner [data-close]');
    check(await page.isVisible('[data-pw-invites]') && !(await page.isVisible('#wizarr-banner')), 'closed, the list is back');
    await page.evaluate(() => sessionStorage.clear());
    inside = `<a href="${link}">Create your user</a>`;
    await page.goto(base + '/dark-ready.html');
    await page.waitForTimeout(300);
    check(!(await page.isVisible('#wizarr-banner')), 'a page with its own button shows only that');
    await page.evaluate(() => document.querySelector('#content a').remove());
    await page.waitForTimeout(200);
    check(await page.isVisible('#wizarr-banner'), 'and the notice when the button goes');
    await ctx.close();
  }

  // 5. Trial over: stays (the status check confirms it) and offers the shop.
  {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state: 'trial_over', key: 'trial-7', inviteUrl: '' } }));
    await page.goto(base + '/dark-trial_over.html');
    await page.waitForTimeout(500);
    check(await page.isVisible('text=Your trial has ended'), '"trial over" shown');
    check(await page.getAttribute('#wizarr-banner [data-when~="trial_over"] a', 'href') === '/#subscriptions', 'button goes to the subscriptions');
    check(!(await page.isVisible('text=Create your user')), 'no sign-up button');
    await page.close();
  }

  // 6. During a trial: time left, kept up to date by the status check, shop button.
  {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state: 'trial', key: 'service-7', inviteUrl: '', remaining: '4 days left' } }));
    await page.goto(base + '/dark-trial.html');
    await page.waitForTimeout(500);
    check(await page.isVisible('text=Trial: 4 days left'), 'time left shown and refreshed');
    check(await page.getAttribute('#wizarr-banner [data-when~="trial"] a', 'href') === '/#subscriptions', 'button to the subscriptions');
    check(!(await page.isVisible('text=Create your user')), 'no sign-up button');
    await page.screenshot({ path: process.argv[2] + '/../trial-box.png' }).catch(() => {});
    await page.close();
  }

  // Large text and a short viewport must leave the dismiss control reachable.
  for (const mode of ['light', 'dark']) {
    for (const width of [320, 375, 768, 1440]) {
      const page = await browser.newPage({ viewport: { width, height: width < 400 ? 320 : 800 } });
      await page.route('**/paywarr/status', r => r.fulfill({ json: { state: 'ready', key: 'service-7', inviteUrl: 'https://invite.example.com/j/AB12CD' } }));
      await page.goto(`${base}/${mode}-ready.html`);
      await page.addStyleTag({ content: 'html { font-size: 150% }' });
      await page.keyboard.press('Tab');
      const close = page.locator('[data-close]');
      const box = await close.boundingBox();
      check(box && box.y >= 0 && box.x >= 0 && box.x + box.width <= width &&
        await close.evaluate(el => el === document.activeElement), `${mode} ${width}px dismiss in view and focused`);
      await page.screenshot({ path: `${out}/banner-${mode}-${width}.png` });
      await page.keyboard.press('Enter');
      check(!(await close.isVisible()), `${mode} ${width}px dismiss with Enter`);
      await page.close();
    }
  }

  // Screenshots for the person: ready + preparing, dark + light, and on a phone.
  for (const [mode, st] of [['dark', 'ready'], ['default', 'ready'], ['dark', 'preparing']]) {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
    await page.route('**/paywarr/status', r => r.fulfill({ json: { state: st, key: 'service-7', inviteUrl: 'https://invite.example.com/j/AB12CD' } }));
    await page.goto(`${base}/${mode}-${st}.html`, { waitUntil: 'networkidle' });
    await page.screenshot({ path: `${out}/banner-${mode}-${st}.png` });
    await page.close();
  }
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const phone = await ctx.newPage();
  await phone.route('**/paywarr/status', r => r.fulfill({ json: { state: 'ready', key: 'service-7', inviteUrl: 'https://invite.example.com/j/AB12CD' } }));
  await phone.goto(base + '/dark-ready.html', { waitUntil: 'networkidle' });
  const overflow = await phone.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  check(overflow === 0, 'no sideways scrolling on a phone');
  await phone.screenshot({ path: `${out}/banner-phone.png` });
  await browser.close();
  console.log(failures ? `${failures} failed` : 'all passed');
  process.exit(failures ? 1 : 0);
})();
