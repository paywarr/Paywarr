// Browser regression for the BTCPay status presentation; provider responses are fixtures.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const asset = name => path.resolve(__dirname, '../../public/paywarr', name);
const html = `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
<section class="pw-monero pw-crypto-checkout" data-btcpay data-phase="confirming" data-remaining="600" data-status-url="/status"
 data-offline="Connection lost" data-copied="Copied" data-copy-failed="Select and copy">
 <article class="pw-monero__card"><div class="pw-monero__summary"><div><p>Invoice 26</p><p class="pw-monero__total">13.00 USD</p></div>
 <div class="pw-crypto__status"><div class="pw-crypto__signal"><span class="pw-crypto__signal-ring"></span><span class="pw-crypto__signal-icon">₿</span><span class="pw-crypto__signal-check">✓</span></div>
 <div><p data-label>Payment received</p><p data-poll-status hidden class="pw-crypto__activity"><span data-poll-wait>Automatic status checks</span><span data-poll-checking hidden>Checking payment status</span><span data-poll-offline hidden>Connection interrupted</span></p></div></div>
 <div data-deadline hidden><span data-countdown></span></div></div><div class="pw-monero__body pw-crypto__body"><p data-notice></p>
 <section class="pw-crypto__confirmation" data-confirmation><div class="pw-crypto__confirmation-main"><p data-confirmation-pending>Waiting for network confirmation</p><p data-confirmation-complete hidden>Block confirmations at completion</p>
 <p data-count-row class="pw-btc__amount"><span data-block-count>0</span>/<span data-block-required>1</span></p><p data-count-unavailable hidden>Confirmation count unavailable</p>
 <div class="pw-crypto__progress-track"><progress class="pw-monero__progress" data-block-progress max="1" value="0"></progress></div><p data-count-hint>Verified blocks</p><p data-confirmation-timing>Network timing varies</p></div>
 <p data-check-row><time data-checked-at></time></p><p data-check-unavailable hidden>Provider unavailable</p></section>
 <section data-receipt class="pw-btc__receipt"><div data-received-row><span data-received></span> BTC</div><div data-first-row><time data-first-at></time></div><div data-completed-row hidden><time data-completed-at></time></div><div data-elapsed-row><p data-elapsed data-seconds="0">00:00:00</p></div>
 <details data-transactions-row class="pw-btc__transactions"><summary>On-chain transaction IDs</summary><ul data-transactions></ul></details></section>
 <a data-paid hidden href="/services">See your services</a><fieldset data-methods hidden><input type="radio" name="btc-method" value="chain" checked><input type="radio" name="btc-method" value="lightning"></fieldset>
 <div data-payment hidden></div><div data-lightning hidden></div><p data-copy-status></p></div></article></section>`;
(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROMIUM || undefined});
  try {
    const page = await browser.newPage({viewport:{width:320,height:900}});
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    const at = '2026-12-21T06:51:09Z';
    const receipt = {received:'0.00161495',first_received_at:at,completed_at:null,elapsed_seconds:3,transactions:['a'.repeat(64)]};
    let answer = {phase:'confirming',label:'Payment received',notice:'Do not send more',remaining:500,payment:null,receipt,confirmation:{checked_at:at,progress:{count:0,required:1}},final:false};
    let code = 200, calls = 0;
    await page.route('http://127.0.0.1:8899/**', route => {
      if (new URL(route.request().url()).pathname !== '/status') return route.fulfill({contentType:'text/html',body:html});
      calls++;
      return route.fulfill({status:code,contentType:'application/json',body:JSON.stringify(answer)});
    });
    await page.goto('http://127.0.0.1:8899/');
    await page.addStyleTag({path:asset('monero-checkout.css')});
    await page.clock.install();
    await page.addScriptTag({path:asset('btcpay-checkout.js')});
    await page.clock.runFor(5000);
    await page.waitForFunction(() => document.querySelector('[data-received]').textContent === '0.00161495');
    assert.equal(await page.locator('[data-block-progress]').getAttribute('value'),'0');
    assert.equal(await page.locator('[data-poll-wait]').isVisible(),true);
    await page.locator('[data-transactions-row] summary').click();
    for (const width of [320,768,1024,1440]) {
      await page.setViewportSize({width,height:900});
      assert.ok(await page.locator('[data-btcpay]').evaluate(e => e.scrollWidth <= e.clientWidth+1), 'overflow at '+width);
    }
    await page.emulateMedia({reducedMotion:'reduce'});
    assert.equal(await page.locator('.pw-crypto__signal-ring').evaluate(e=>getComputedStyle(e).animationName),'none');
    code=503;
    await page.clock.runFor(11000);
    await page.locator('[data-poll-offline]').waitFor();
    assert.equal(await page.locator('[data-payment]').isVisible(),false);
    assert.equal(await page.locator('.pw-crypto__signal-check').isVisible(),false);
    code=200;
    answer={...answer,confirmation:{checked_at:at,progress:null,unavailable:true}};
    await page.clock.runFor(11000);
    await page.locator('[data-count-unavailable]').waitFor();
    assert.equal(await page.locator('[data-block-count]').textContent(),'');
    answer={...answer,phase:'credited',label:'Invoice paid',final:true,receipt:{...receipt,completed_at:at,elapsed_seconds:181},confirmation:{complete:true,checked_at:at,progress:{count:1,required:1}}};
    await page.clock.runFor(11000);
    await page.locator('[data-paid]').waitFor();
    assert.equal(await page.locator('[data-block-count]').textContent(),'1');
    assert.equal(await page.locator('[data-block-progress]').getAttribute('value'),'1');
    assert.equal(await page.locator('[data-poll-status]').isVisible(),false);
    assert.equal(await page.locator('.pw-crypto__signal-check').isVisible(),true);
    const finalCalls=calls;
    await page.clock.runFor(30000);
    assert.equal(calls,finalCalls);
    assert.equal(await page.locator('[data-elapsed]').textContent(),'00:03:01');
    assert.deepEqual(errors,[]);
    console.log('BTCPay checkout: responsive layout, live status, failure, reduced motion, confirmed receipt and polling stop');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
