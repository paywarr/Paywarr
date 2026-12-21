// Real browser regression for the native Monero checkout's status polling.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const address = '7' + 'B'.repeat(94);
const payment = { amount: '0.004', address, qr: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciLz4=' };
const active = { phase: 'awaiting', label: 'Awaiting payment', remaining: 600, payment_available: true, confirmations:null, detected_before_deadline:false, payment, last_checked_at: '2026-12-16 07:50:01' };
const html = '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><article class="pw-monero pw-crypto-checkout" data-monero-stage data-checkout="true" data-phase="awaiting" data-status-url="/status" data-refresh-url="/refresh" data-csrf="fixture-token" data-check-started="Checked" data-check-skipped="Recently checked" data-remaining="600" data-unavailable="Status unavailable" data-expired="Expired" data-retry="Refresh status" data-refreshing="Checking" data-copied="Copied" data-copy-failed="Select and copy" data-instructions="Scan or copy" data-paused="Do not send additional funds" data-detected="Do not send again" data-recorded="Payment recorded">' +
  '<article class="pw-monero__card"><div class="pw-monero__summary"><div><p>Invoice 26</p><p class="pw-monero__total">13.00 USD</p></div><div class="pw-crypto__status"><div class="pw-crypto__signal"><span class="pw-crypto__signal-ring"></span><span class="pw-crypto__signal-icon">XMR</span><span class="pw-crypto__signal-check">✓</span></div><div class="pw-crypto__status-copy"><p data-stage-label role="status">Awaiting payment</p><p data-poll-status hidden class="pw-crypto__activity"><span data-poll-wait>Automatic status checks</span><span data-poll-checking hidden>Checking payment status</span><span data-poll-offline hidden>Connection interrupted</span></p></div></div><div class="pw-monero__deadline" data-checkout-deadline><span data-stage-countdown></span></div></div><div class="pw-monero__body pw-crypto__body"><div class="pw-crypto__confirmation" data-checkout-progress hidden><p data-confirmation-pending>Blockchain confirmations</p><p data-confirmation-complete hidden>Block confirmations at completion</p><span data-checkout-count></span><progress class="pw-monero__progress" data-checkout-bar max="10" value="0"></progress></div><p data-checkout-timely hidden>Payment received before deadline</p><span data-stage-checked></span>' +
  '<div data-stage-payment class="pw-monero__payment"><div class="pw-monero__scan"><div class="pw-monero__qr"><img data-checkout-qr width="256" height="256" src="' + payment.qr + '"></div></div><div class="pw-monero__fields"><div><div class="pw-monero__input-row"><input id="stage-quote" value="0.004"><button class="pw-monero__button" data-stage-copy="stage-quote"><span data-copy-label>Copy amount</span></button></div></div><div><textarea id="stage-address">' + address + '</textarea></div></div></div>' +
  '<p data-checkout-notice></p><p data-checkout-refresh-status></p><section data-checkout-success hidden>Payment successful</section><p data-checkout-copy-status role="status"></p></div><footer class="pw-monero__footer"><button class="pw-monero__button pw-monero__refresh" data-checkout-refresh><span data-refresh-label>Refresh status</span></button></footer></article>' +
  '<ol class="pw-monero__steps"><li data-checkout-step="amount"></li><li data-checkout-step="payment"></li><li data-checkout-step="recorded"></li></ol></article>';
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM || undefined });
  try {
    const page = await browser.newPage({ permissions: ['clipboard-read', 'clipboard-write'] });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    let response = active, code = 200, requests = 0, posts = 0;
    await page.route('http://127.0.0.1:8898/**', async route => {
      if (['/status','/refresh'].includes(new URL(route.request().url()).pathname)) {
        if (new URL(route.request().url()).pathname === '/refresh') {
          assert.equal(route.request().method(), 'POST');
          assert.equal(route.request().headers()['x-csrf-token'], 'fixture-token');
          posts++;
        } else assert.equal(route.request().method(),'GET');
        requests++;
        return route.fulfill({ status: code, contentType: 'application/json', body: JSON.stringify({...response,check_requested:true}) });
      }
      return route.fulfill({ contentType: 'text/html', body: html });
    });
    await page.goto('http://127.0.0.1:8898/');
    await page.addStyleTag({path:path.resolve(__dirname,'../../public/paywarr/monero-checkout.css')});
    await page.clock.install();
    await page.addScriptTag({path: path.resolve(__dirname, '../../public/paywarr/monero-stage.js')});
    const details = page.locator('[data-stage-payment]');
    await page.waitForFunction(() => document.querySelector('[data-stage-checked]').textContent !== '');
    assert.equal(await details.isVisible(), true);
    await page.locator('[data-poll-wait]').waitFor();
    for (const width of [320,768,1024,1440]) {
      await page.setViewportSize({width,height:900});
      assert.ok(await page.locator('[data-monero-stage]').evaluate(e => e.scrollWidth <= e.clientWidth+1 && document.documentElement.scrollWidth <= innerWidth+1), 'overflow at '+width);
    }
    await page.emulateMedia({reducedMotion:'reduce'});
    assert.equal(await page.locator('.pw-crypto__signal-ring').evaluate(e=>getComputedStyle(e).animationName),'none');
    // Temporary HTTP failure must pause payment, not silently lose instructions forever.
    code = 503;
    await page.clock.runFor(15000);
    await details.waitFor({state:'hidden'});
    await page.locator('[data-poll-offline]').waitFor();
    assert.equal(await page.locator('.pw-crypto__signal-check').isVisible(),false);
    code = 200;
    response = {...active, remaining: 550};
    await page.clock.runFor(15000);
    await details.waitFor({state:'visible', timeout:5000});
    assert.equal(await page.locator('#stage-address').inputValue(), address);
    await page.locator('[data-poll-wait]').waitFor();
    assert.equal(await page.locator('#stage-quote').inputValue(), '0.004');
    // Clipboard feedback and an immediate, in-place manual refresh.
    await page.locator('[data-stage-copy]').click();
    await page.waitForFunction(() => document.querySelector('[data-copy-label]').textContent === 'Copied');
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), '0.004');
    response = {...active, phase:'confirming', label:'Confirming payment', confirmations:8, detected_before_deadline:true, payment_available:false, payment:null};
    const before = requests, beforePosts = posts;
    await page.locator('[data-checkout-refresh]').click();
    await details.waitFor({state:'hidden'});
    await page.waitForFunction(() => document.querySelector('[data-checkout-refresh-status]').textContent === 'Checked');
    assert.ok(requests > before);
    assert.equal(posts, beforePosts + 1);
    assert.equal(await page.locator('[data-checkout-refresh-status]').textContent(),'Checked');
    assert.equal(await page.locator('[data-stage-label]').textContent(), 'Confirming payment');
    assert.match(await page.locator('[data-checkout-notice]').textContent(), /Do not send/);
    assert.equal(await page.locator('[data-checkout-deadline]').isVisible(),false);
    assert.equal(await page.locator('[data-checkout-count]').textContent(),'8/10');
    assert.equal(await page.locator('[data-checkout-bar]').getAttribute('value'),'8');
    assert.equal(await page.locator('[data-checkout-timely]').isVisible(),true);
    assert.equal(await page.locator('[data-checkout-success]').isVisible(),false);
    response = {...response,remaining:0};
    await page.locator('[data-checkout-refresh]').click();
    await page.waitForFunction(() => document.querySelector('[data-stage-countdown]').textContent === '0:00');
    assert.equal(await page.locator('[data-stage-label]').textContent(),'Confirming payment');
    assert.equal(await page.locator('[data-checkout-deadline]').isVisible(),false);
    response = {...response, phase:'credited', label:'Payment recorded', confirmations:10};
    await page.locator('[data-checkout-refresh]').click();
    await page.waitForFunction(() => document.querySelector('[data-stage-label]').textContent === 'Payment recorded');
    assert.equal(await details.isVisible(), false);
    assert.equal(await page.locator('[data-checkout-step="recorded"]').getAttribute('aria-current'),'step');
    assert.equal(await page.locator('[data-checkout-success]').isVisible(),true);
    assert.equal(await page.locator('[data-checkout-count]').textContent(),'10/10');
    assert.equal(await page.locator('[data-checkout-bar]').getAttribute('value'),'10');
    assert.equal(await page.locator('[data-confirmation-complete]').isVisible(),true);
    assert.equal(await page.locator('[data-poll-status]').isVisible(),false);
    assert.equal(await page.locator('.pw-crypto__signal-check').isVisible(),true);
    assert.deepEqual(errors, []);
    // Reload while unavailable, then recover without a navigation.
    await page.unrouteAll();
    response = {...active, phase:'unavailable', label:'Payment temporarily unavailable', payment_available:false, payment:null};
    const unavailableHtml = html.replace('data-phase="awaiting"', 'data-phase="unavailable"').replace('<div data-stage-payment class=', '<div data-stage-payment hidden class=').replace('src="' + payment.qr + '"','hidden').replace('value="0.004"','value=""').replace(address + '</textarea>','</textarea>');
    await page.route('http://127.0.0.1:8898/**', async route => ['/status','/refresh'].includes(new URL(route.request().url()).pathname)
      ? route.fulfill({contentType:'application/json', body:JSON.stringify({...response,check_requested:true})})
      : route.fulfill({contentType:'text/html', body:unavailableHtml}));
    await page.reload();
    await page.addScriptTag({path:path.resolve(__dirname,'../../public/paywarr/monero-stage.js')});
    await page.waitForFunction(() => document.querySelector('[data-stage-checked]').textContent !== '');
    assert.equal(await details.isVisible(),false);
    response = {...active, remaining:30};
    await page.locator('[data-checkout-refresh]').click();
    await details.waitFor({state:'visible'});
    assert.equal(await page.locator('#stage-address').inputValue(),address);
    await page.clock.runFor(31000);
    await details.waitFor({state:'hidden'});
    console.log('Monero checkout: transient failure, recovery, copy, verification, credit and deadline passed');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
