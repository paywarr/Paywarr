// Real Paymenter/Livewire dialog, in the disposable image; no provider network requests.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { BASE: base, PAYWARR_PACK: pack, PAYWARR_THEME_IDS: ids, PAYWARR_THEME_SHOTS: shots } = process.env;
const invoice = ids.split(' ')[1];
const staffInvoice = ids.split(' ')[4];
if (shots) fs.mkdirSync(shots,{recursive:true});
// Measure readable labels against the actual opaque surface, not the theme token name.
async function textContrast(locator) {
    return locator.evaluate(element => {
        const ctx=document.createElement('canvas').getContext('2d',{willReadFrequently:true});
        const rgba=value=>{ctx.clearRect(0,0,1,1);ctx.fillStyle=value;ctx.fillRect(0,0,1,1);return Array.from(ctx.getImageData(0,0,1,1).data);};
        const over=(top,bottom)=>{
            const a=top[3]/255,b=bottom[3]/255,alpha=a+b*(1-a);
            return alpha===0?[0,0,0,0]:[0,1,2].map(i=>(top[i]*a+bottom[i]*b*(1-a))/alpha).concat(alpha*255);
        };
        let bg=[0,0,0,0];
        for(let node=element;node&&bg[3]<254.9;node=node.parentElement){
            const style=getComputedStyle(node);
            if(style.backgroundImage!=='none') return null;
            bg=over(bg,rgba(style.backgroundColor));
        }
        if(bg[3]<254.9) return null;
        const fg=over(rgba(getComputedStyle(element).color),bg);
        const lum=rgb=>rgb.slice(0,3).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
        const a=lum(fg),b=lum(bg);
        return (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
    });
}
async function checkTextContrast(locator,label) {
    const ratio=await textContrast(locator);
    assert.ok(ratio!==null&&ratio>=4.5,label+' text contrast: '+ratio);
    console.log(pack+': '+label+' contrast '+ratio.toFixed(2)+':1');
}
async function checkZoom(page, choice, radio, width, scheme, subject) {
    // At 768px verify 200% root text size in addition to the 320px reflow case.
    if(width!==768) return;
    await page.evaluate(()=>{const root=document.documentElement;root.style.fontSize=(parseFloat(getComputedStyle(root).fontSize)*2)+'px';});
    try {
        await radio.scrollIntoViewIfNeeded();
        assert.ok(await choice.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'payment choice overflows at 200% text size');
        assert.ok(await radio.isVisible(),'radio lost at 200% text size');
        if(shots) await page.screenshot({path:path.join(shots,`${pack}-${subject}-text-200-${scheme}.png`)});
    } finally { await page.evaluate(()=>document.documentElement.style.removeProperty('font-size')); }
}

(async () => {
    const browser = await chromium.launch();
    try {
        const check=async(width,scheme)=>{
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
            assert.equal(await page.locator('[data-paywarr-gateway-coin="BTC"]').count(),0,'staff-only Bitcoin sandbox offered to a customer');
            const fixture=page.getByText('Payment feedback fixture',{exact:true});
            const pay=page.locator('button[wire\\:click="processPayment"]');
            const alert=page.locator('[data-paywarr-payment-error]');
            const fixtureRadio=page.locator('[data-paywarr-payment-choice]').filter({has:fixture}).getByRole('radio');
            const otherRadio=page.locator('[data-paywarr-payment-choice]').filter({hasText:'Test gateway'}).getByRole('radio');
            await fixtureRadio.focus();
            await page.keyboard.press('Space');
            await page.waitForFunction(()=>document.querySelector('[data-paywarr-payment-choice] input:checked')?.closest('label')?.textContent.includes('Payment feedback fixture'));
            assert.ok(await fixtureRadio.isChecked(),'keyboard selection failed');
            assert.ok(await fixtureRadio.evaluate(e=>{ const s=getComputedStyle(e); return e.matches(':focus-visible')&&((s.outlineStyle!=='none'&&parseFloat(s.outlineWidth)>0)||s.boxShadow!=='none'); }),'keyboard focus indicator missing');
            await checkTextContrast(fixture,'payment method title');
            await checkZoom(page,page.locator('[data-paywarr-payment-choice]').filter({has:fixture}),fixtureRadio,width,scheme,'payment');
            const xmr=page.locator('[data-paywarr-gateway-coin="XMR"]');
            await xmr.waitFor();
            assert.equal(await xmr.getAttribute('data-paywarr-gateway-mode'),'sandbox');
            assert.match(await xmr.innerText(),/Monero \(XMR\) — Stagenet sandbox/);
            const xmrMethod=page.locator('[data-paywarr-payment-choice]').filter({has:xmr});
            const xmrRadio=xmrMethod.getByRole('radio');
            await xmrRadio.focus();
            await page.keyboard.press('Space');
            assert.ok(await xmrRadio.isChecked(),'Monero not keyboard selectable');
            assert.match(await xmrMethod.innerText(),/Test coins only\. Pays the invoice and activates test services\./);
            assert.match(await xmrMethod.innerText(),/Gateway name: Monero live label fixture/);
            assert.ok(await xmr.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'Monero mode overflows mobile dialog');
            await checkTextContrast(xmr,'Monero network title');
            await checkZoom(page,xmrMethod,xmrRadio,width,scheme,'xmr');
            if(shots) await page.screenshot({path:path.join(shots,`${pack}-xmr-selector-${width}-${scheme}.png`)});
            // Return to the failure fixture before clicking Pay. Never submit the XMR method.
            await fixtureRadio.focus();
            await page.keyboard.press('Space');
            assert.ok(await fixtureRadio.isChecked());
            if (shots) await page.screenshot({path:path.join(shots,`${pack}-payment-choice-${width}-${scheme}.png`)});
            await pay.click();
            await alert.waitFor();
            await page.waitForFunction(()=>document.activeElement?.matches('[data-paywarr-payment-error]'));
            assert.match(await alert.innerText(),/Payment could not be started/);
            assert.match(await alert.innerText(),/do not send another/i);
            assert.match(await alert.innerText(),/Support reference: Invoice/);
            assert.ok(await pay.isEnabled(),'Pay button did not recover after failure');
            assert.ok(await alert.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'error overflows mobile dialog');
            if (shots) await page.screenshot({path:path.join(shots,`${pack}-payment-error-${width}-${scheme}.png`)});
            await pay.click();
            await page.waitForFunction(()=>document.activeElement?.matches('[data-paywarr-payment-error]'));
            await otherRadio.focus();
            await page.keyboard.press('Space');
            await alert.waitFor({state:'detached'});
            assert.ok(await otherRadio.isChecked(),'keyboard did not select another method');
            const radios=page.locator('[data-paywarr-payment-choice] input[type=radio]:visible');
            const order=await radios.evaluateAll(elements=>elements.map(e=>e.value));
            const position=order.indexOf(await otherRadio.getAttribute('value'));
            const next=order[(position+1)%order.length];
            await otherRadio.focus();
            await page.keyboard.press('ArrowRight');
            await page.waitForFunction(value=>document.activeElement?.matches('input[type=radio]')&&document.activeElement.value===value&&document.activeElement.checked,next);
            assert.ok(await page.locator('[data-paywarr-payment-choice] input:checked').count()===1,'radio selection not exclusive');
            await page.waitForFunction(()=>Array.from(document.querySelectorAll('button')).find(b=>b.getAttribute('wire:click')==='processPayment')?.disabled===false);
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
            await staff.goto(base+'/dashboard',{waitUntil:'networkidle'});
            const staffAsk=staff.locator('#paywarr-ask button[data-on="0"]');
            if(await staffAsk.count()) {
                await staffAsk.click();
                await staff.locator('#paywarr-ask').waitFor({state:'detached'});
            }
            await staff.goto(base+'/invoices/'+staffInvoice+'?pay=true',{waitUntil:'networkidle'});
            const btc=staff.locator('[data-paywarr-gateway-coin="BTC"]');
            await btc.waitFor();
            assert.equal(await btc.getAttribute('data-paywarr-gateway-mode'),'sandbox');
            assert.match(await btc.innerText(),/Bitcoin \(BTC\) — Testnet sandbox/);
            const method=staff.locator('[data-paywarr-payment-choice]').filter({has:btc});
            const btcRadio=method.getByRole('radio');
            await btcRadio.focus();
            await staff.keyboard.press('Space');
            assert.ok(await btcRadio.isChecked(),'Bitcoin not keyboard selectable');
            assert.match(await method.innerText(),/Test coins only\. Pays the invoice and activates test services\./);
            assert.match(await method.innerText(),/Gateway name: Bitcoin live label fixture/);
            assert.ok(await btc.evaluate(e=>e.scrollWidth<=e.clientWidth+1&&e.getBoundingClientRect().right<=innerWidth+1),'cryptocurrency mode overflows mobile dialog');
            await checkTextContrast(btc,'Bitcoin network title');
            await checkZoom(staff,method,btcRadio,width,scheme,'btc');
            if(shots) await staff.screenshot({path:path.join(shots,`${pack}-btc-selector-${width}-${scheme}.png`)});
            if(width===768&&scheme==='dark'){
                const id=(await btcRadio.getAttribute('value')).replace(/^gateway-/,'');
                assert.match(id,/^\d+$/,'expected native gateway record');
                await staff.goto(base+'/admin/gateways/'+id+'/edit',{waitUntil:'networkidle'});
                await staff.getByText('Mainnet — real BTC',{exact:true}).waitFor();
                await staff.getByText('Testnet — test BTC',{exact:true}).waitFor();
                for(const key of ['checkout_mode','live_url','test_url','live_api_key','test_api_key']){
                    assert.ok(await staff.locator('[id$=".settings.'+key+'"]').isVisible(),'native BTC field missing or folded: '+key);
                }
                if(shots) await staff.screenshot({path:path.join(shots,`${pack}-btc-native-settings.png`),fullPage:true});
            }
            if ((width===320||width===768)) {
                const staffXmr=staff.locator('[data-paywarr-payment-choice]').filter({has:staff.locator('[data-paywarr-gateway-coin="XMR"]')}).getByRole('radio');
                // Staff may currently be on the native BTC settings page.
                await staff.goto(base+'/invoices/'+staffInvoice+'?pay=true',{waitUntil:'networkidle'});
                const xmrId=(await staffXmr.getAttribute('value')).replace(/^gateway-/,'');
                assert.match(xmrId,/^\d+$/,'expected native XMR gateway record');
                await staff.goto(base+'/admin/gateways/'+xmrId+'/edit',{waitUntil:'networkidle'});
                for(const key of ['checkout_mode','live_url','stage_url','stage_wallet_rpc_url','stage_daemon_rpc_url']) {
                    const field=staff.locator('[id$=".settings.'+key+'"]');
                    assert.ok(await field.isVisible(),'native XMR field missing or folded: '+key);
                    assert.ok(await field.evaluate(e=>e.getBoundingClientRect().right<=innerWidth+1),'native XMR field overflows: '+key);
                }
                if(shots) await staff.screenshot({path:path.join(shots,`${pack}-xmr-native-settings-${width}-${scheme}.png`),fullPage:true});
            }
            await staffContext.close();
        };
        // The widths at the same time, as in theme-test.cjs: most of a visit is waiting.
        await Promise.all([320,390,768,1440].map(async width=>{
            for(const scheme of ['dark','light']) await check(width,scheme);
        }));
        console.log(pack+': native payment radio keyboard, feedback and layout at 320/390/768/1440px in light/dark; focus, title contrast and 200% text size');
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
