// Real Paymenter/Livewire dialog, in the disposable image; no provider network requests.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { BASE: base, PAYWARR_PACK: pack, PAYWARR_THEME_IDS: ids } = process.env;
const invoice = ids.split(' ')[1];
const staffInvoice = ids.split(' ')[4];
(async () => {
    const browser = await chromium.launch();
    try {
        for (const [width, scheme] of [[320, 'dark'], [390, 'light']]) {
            const context = await browser.newContext({viewport:{width,height:900},colorScheme:scheme,reducedMotion:'reduce'});
            await context.route(url=>url.origin!==new URL(base).origin,route=>route.abort());
            const page=await context.newPage();
            await page.goto(base+'/login');
            await page.fill('input[type=email]','customer@example.com');
            await page.fill('input[type=password]','Smoke-pass-12345');
            await page.click('form button[type=submit]');
            await page.waitForURL(url=>url.pathname!=='/login');
            // Older fixture accounts may still need to answer the marketing preference prompt.
            // Use its real opt-out flow before opening the payment modal (as in the Seasons tests).
            await page.goto(base+'/dashboard',{waitUntil:'networkidle'});
            const ask=page.locator('#paywarr-ask button[data-on="0"]');
            if (await ask.count()) {
                await ask.click();
                await page.locator('#paywarr-ask').waitFor({state:'detached'});
            }
            // The seeded service is still preparing. Dismiss its real status banner, which
            // otherwise covers payment controls in the short mobile viewport.
            const banner=page.locator('#wizarr-banner');
            if (await banner.isVisible()) {
                await banner.locator('button[data-close]').click();
                await banner.waitFor({state:'hidden'});
            }
            await page.goto(base+'/invoices/'+invoice+'?pay=true',{waitUntil:'networkidle'});
            if (await banner.isVisible()) {
                await banner.locator('button[data-close]').click();
                await banner.waitFor({state:'hidden'});
            }
            assert.equal(await page.locator('[data-paywarr-gateway-coin="BTC"]').count(),0,'staff-only testnet offered to a customer');
            const fixture=page.getByText('Payment feedback fixture',{exact:true});
            const pay=page.locator('button[wire\\:click="processPayment"]');
            const alert=page.locator('[data-paywarr-payment-error]');
            await fixture.click();
            await pay.click();
            await alert.waitFor();
            await page.waitForFunction(()=>document.activeElement?.matches('[data-paywarr-payment-error]'));
            assert.match(await alert.innerText(),/Payment could not be started/);
            assert.match(await alert.innerText(),/do not send another/i);
            assert.match(await alert.innerText(),/Support reference: Invoice/);
            assert.ok(await pay.isEnabled(),'Pay button did not recover after failure');
            assert.ok(await alert.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'error overflows mobile dialog');
            await pay.click();
            await page.waitForFunction(()=>document.activeElement?.matches('[data-paywarr-payment-error]'));
            await page.getByText('Test gateway',{exact:true}).click();
            await alert.waitFor({state:'detached'});
            assert.ok(await pay.isEnabled(),'changing gateway did not clear stale validation');
            await context.close();

            const staffContext=await browser.newContext({viewport:{width,height:900},colorScheme:scheme,reducedMotion:'reduce'});
            await staffContext.route(url=>url.origin!==new URL(base).origin,route=>route.abort());
            const staff=await staffContext.newPage();
            await staff.goto(base+'/login');
            await staff.fill('input[type=email]','smoke@example.com');
            await staff.fill('input[type=password]','Smoke-pass-12345');
            await staff.click('form button[type=submit]');
            await staff.waitForURL(url=>url.pathname!=='/login');
            await staff.goto(base+'/invoices/'+staffInvoice+'?pay=true',{waitUntil:'networkidle'});
            const btc=staff.locator('[data-paywarr-gateway-coin="BTC"]');
            await btc.waitFor();
            assert.equal(await btc.getAttribute('data-paywarr-gateway-mode'),'testnet');
            assert.match(await btc.innerText(),/Bitcoin \(BTC\) — Testnet/);
            const method=btc.locator('..');
            assert.match(await method.innerText(),/Test coins only\. Does not pay the invoice\./);
            assert.match(await method.innerText(),/Gateway name: Bitcoin live label fixture/);
            assert.ok(await btc.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'cryptocurrency mode overflows mobile dialog');
            await staffContext.close();
        }
        console.log(pack+': native payment feedback focus, retry, reference and method change at 320/390px');
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
