const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const html = '<section data-monero-wallet data-network="stagenet" data-status-url="/status" data-loading="Checking" data-ready="Wallet synchronized" data-unavailable="Unavailable" data-locked="Locked" data-pool="Awaiting block" data-unlocked="Unlocked" data-review="Review">' +
  '<p data-wallet-status></p><span data-wallet-checked></span><button data-wallet-refresh>Refresh</button><div data-wallet-content hidden>' +
  '<span data-wallet-balance></span><span data-wallet-unlocked></span><span data-wallet-locked></span><span data-wallet-height></span><span data-wallet-blocks></span>' +
  '<p data-wallet-empty hidden></p><table data-wallet-table hidden><tbody data-wallet-rows></tbody></table><p data-wallet-more hidden></p></div></section>';
const fixture = {available:true,network:'stagenet',balance:'0.021',unlocked:'0.008',locked:'0.013',height:2273180,blocks_to_unlock:8,
  checked_at:'2026-12-16T10:06:00Z',history_truncated:false,transfers:[{txid:'a'.repeat(64),amount:'0.013',confirmations:2,timestamp:1800000000,account:0,address_index:7,state:'locked'}]};
(async () => {
    const browser = await chromium.launch({executablePath:process.env.CHROMIUM || undefined});
    try {
        const page = await browser.newPage();
        let data = fixture, code = 200, requests = 0;
        const errors = [];
        page.on('pageerror',e=>errors.push(e.message));
        await page.route('http://127.0.0.1:8899/**',route=>{
            if (new URL(route.request().url()).pathname === '/status') {
                assert.equal(route.request().method(),'GET');
                requests++;
                return route.fulfill({status:code,contentType:'application/json',body:JSON.stringify(data)});
            }
            return route.fulfill({contentType:'text/html',body:html});
        });
        await page.goto('http://127.0.0.1:8899/');
        await page.clock.install();
        await page.addScriptTag({path:path.resolve(__dirname,'../../public/paywarr/monero-wallet.js')});
        await page.locator('[data-wallet-content]').waitFor({state:'visible'});
        assert.equal(await page.locator('[data-wallet-balance]').textContent(),'0.021');
        assert.equal(await page.locator('[data-wallet-locked]').textContent(),'0.013');
        assert.match(await page.locator('[data-wallet-rows]').textContent(),/0\.013 sXMR/);
        const before=requests;
        data={...fixture,unlocked:'0.021',locked:'0',blocks_to_unlock:0,transfers:[{...fixture.transfers[0],state:'unlocked',confirmations:10}]};
        await page.clock.runFor(60000);
        await page.waitForFunction(()=>document.querySelector('[data-wallet-unlocked]').textContent==='0.021');
        assert.ok(requests>before);
        data={...fixture,network:'mainnet'};
        await page.locator('[data-wallet-refresh]').click();
        await page.waitForFunction(()=>document.querySelector('[data-wallet-status]').textContent==='Unavailable');
        assert.equal(await page.locator('[data-wallet-content]').isVisible(),false);
        assert.equal(await page.locator('[data-wallet-balance]').textContent(),'—');
        data=fixture;
        await page.locator('[data-wallet-refresh]').click();
        await page.locator('[data-wallet-content]').waitFor({state:'visible'});
        code=503;
        await page.locator('[data-wallet-refresh]').click();
        await page.waitForFunction(()=>document.querySelector('[data-wallet-status]').textContent==='Unavailable');
        assert.equal(await page.locator('[data-wallet-content]').isVisible(),false);
        assert.equal(await page.locator('[data-wallet-rows] tr').count(),0);
        assert.deepEqual(errors,[]);
        console.log('Monero wallet: exact balance, polling, network isolation and unavailable snapshot passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
