// Temporary diagnosis of the browser hang; removed again before merge.
const { chromium } = require('playwright');
const { execSync } = require('node:child_process');
const base = process.env.BASE;
const within = (promise, ms) => Promise.race([promise, new Promise((_, no) => setTimeout(() => no(new Error('no answer in ' + ms + ' ms')), ms))]);
(async () => {
  const total = {};
  for (const serviceWorkers of ['allow', 'block', 'allow', 'block']) {
    const browser = await chromium.launch();
    const count = total[serviceWorkers] ??= { ok: 0, hang: 0 };
    let shown = 0;
    const visit = async () => {
      const context = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers });
      const page = await context.newPage();
      page.setDefaultTimeout(8000);
      let step = '';
      try {
        for (const path of ['/login', '/password/reset', '/login', '/password/reset', '/login']) {
          step = 'goto ' + path;
          await page.goto(base + path, { waitUntil: 'networkidle' });
          step = 'read ' + path;
          await page.locator('body').innerText();
        }
        step = 'screenshot';
        await page.screenshot({ fullPage: true });
        count.ok++;
      } catch (error) {
        count.hang++;
        console.log('HUNT', serviceWorkers, step, error.message.split('\n')[0], page.url());
        if (shown++ < 2) {
          console.log(execSync('ps -eo pid,pcpu,time,stat,wchan:24,args --sort=-pcpu | cut -c1-170 | head -12').toString());
          try {
            const cdp = await within(context.newCDPSession(page), 3000);
            cdp.on('ServiceWorker.workerVersionUpdated', e => console.log('SW', JSON.stringify(e.versions.map(v => [v.status, v.runningStatus]))));
            cdp.on('Debugger.paused', e => console.log('JS', JSON.stringify(e.callFrames.slice(0, 6).map(f => [f.functionName, f.url, f.location.lineNumber, f.location.columnNumber]))));
            for (const method of ['ServiceWorker.enable', 'Debugger.enable', 'Debugger.pause', 'Performance.getMetrics']) {
              await within(cdp.send(method), 3000).then(() => console.log('CDP', method, 'answers'), e => console.log('CDP', method, e.message));
            }
            await new Promise(done => setTimeout(done, 1000));
          } catch (e) { console.log('CDP', e.message); }
        }
      }
      await within(context.close(), 5000).catch(() => {});
    };
    for (let i = 0; i < 10; i++) await Promise.all([visit(), visit(), visit()]);
    console.log('HUNT', browser.version(), serviceWorkers, JSON.stringify(count));
    await within(browser.close(), 5000).catch(() => {});
  }
  process.exit(1);
})();
