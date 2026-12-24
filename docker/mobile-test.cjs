// One customer design (PAYWARR_PACK) in WebKit, the engine of Safari on iPhone, at phone widths: what other parts of
// Paywarr add to a page covers nothing, and the page ends right above the design's own navigation.
// The access notice's live answer is made here; everything else is the shop's own page. Not a real iPhone: Safari's
// collapsing toolbars and the safe area are not in it.
const path = require('node:path');
const { webkit } = require('playwright');

const { BASE: base, PAYWARR_PACK: pack, PAYWARR_THEME_SHOTS: shots } = process.env;
const pages = ['/dashboard', '/products/streaming', '/tickets'];

const inspect = () => {
  const found = [];
  const box = (el) => el.getBoundingClientRect();
  const meet = (a, b) => a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1;
  if (document.documentElement.scrollWidth > innerWidth + 1) found.push(`the page is ${document.documentElement.scrollWidth}px wide`);
  for (const added of ['#wizarr-banner', '#paywarr-ask', '.paywarr-seasons-toggle']) {
    const el = document.querySelector(added);
    if (el && el.checkVisibility() && getComputedStyle(el).position === 'fixed') found.push(`${added} lies over the page`);
  }
  const close = document.querySelector('#wizarr-banner [data-close]');
  if (close && !meet(box(close), box(close.parentElement))) found.push('the notice\'s close button left its box');
  const footer = [...document.querySelectorAll('footer')].pop();
  // What stands at the bottom of the window: the design's own navigation.
  const bars = [...document.querySelectorAll('body *')].filter((el) => getComputedStyle(el).position === 'fixed' && getComputedStyle(el).pointerEvents !== 'none'
    && el.checkVisibility() && box(el).bottom > innerHeight - 30 && box(el).top > innerHeight / 2 && box(el).width > innerWidth / 2);
  const edge = Math.min(innerHeight, ...bars.map((el) => box(el).top));
  if (box(footer).bottom < edge - 90) found.push(`${Math.round(edge - box(footer).bottom)}px of nothing under the footer`);
  for (const el of footer.querySelectorAll('a, button')) {
    if (el.checkVisibility() && box(el).bottom > edge + 1) found.push(`"${el.textContent.trim().slice(0, 30)}" in the footer is under the navigation`);
  }
  // Nova: the handle of the time line and what is written beside it.
  const mark = document.querySelector('.nv-mark i + i');
  if (mark) {
    const line = box(mark), top = parseFloat(getComputedStyle(mark, '::before').top), high = parseFloat(getComputedStyle(mark, '::before').height);
    const handle = { left: line.left - 10, right: line.right + 10, top: line.top + top, bottom: line.top + top + high };
    for (const el of document.querySelectorAll('.nv-who, .nv-weeks span, .nv-stop')) if (el.checkVisibility() && meet(handle, box(el))) found.push(`the time line's handle lies on "${el.textContent.trim()}"`);
  }
  return found;
};

(async () => {
  const browser = await webkit.launch();
  const problems = [];
  const context = await browser.newContext({ viewport: { width: 390, height: 664 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2, serviceWorkers: 'block' });
  context.on('weberror', (error) => problems.push('script: ' + error.error().message));
  // Not page.route(): its answers do not reach fetch() in every WebKit build.
  await context.addInitScript(() => {
    const real = window.fetch;
    window.fetch = (url, ...rest) => (String(url?.url ?? url).endsWith('/paywarr/status')
      ? Promise.resolve(new Response(JSON.stringify({ state: 'failed', key: 'mobile-test', inviteUrl: '' }))) : real(url, ...rest));
  });
  let page = await context.newPage();
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'customer@example.com');
  await page.fill('input[type=password]', 'Smoke-pass-12345');
  await page.click('form button[type=submit]');
  await page.waitForURL((url) => url.pathname !== '/login');
  for (const width of [320, 375, 390, 430]) {
    // A page of its own: WebKit keeps a zoom when an open page's window gets another width.
    await page.close();
    page = await context.newPage();
    await page.setViewportSize({ width, height: 664 });
    for (const at of pages) {
      await page.goto(base + at, { waitUntil: 'networkidle' });
      await page.locator('#wizarr-banner[data-state=failed]').waitFor();
      await page.locator('.paywarr-seasons-toggle').waitFor();
      await page.waitForTimeout(900); // what arrives has arrived
      if (shots) await page.screenshot({ path: path.join(shots, `${pack}-webkit-${width}${at.replaceAll('/', '-')}.png`), fullPage: true });
      await page.evaluate(() => scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
      await page.waitForFunction(() => scrollY + innerHeight >= document.documentElement.scrollHeight - 2);
      problems.push(...(await page.evaluate(inspect)).map((problem) => `${width}px ${at}: ${problem}`));
    }
  }
  // Closed is closed, and leaves no room behind.
  await page.locator('#wizarr-banner [data-close]').click();
  if (await page.locator('#wizarr-banner').isVisible()) problems.push('the notice does not close');
  // Turned to landscape and back.
  await page.reload({ waitUntil: 'networkidle' });
  await page.evaluate(() => sessionStorage.clear());
  await page.reload({ waitUntil: 'networkidle' });
  const place = () => page.evaluate(() => getComputedStyle(document.querySelector('#wizarr-banner')).position);
  await page.setViewportSize({ width: 932, height: 430 });
  if (await place() !== 'fixed') problems.push('the notice does not float in a wide window');
  await page.setViewportSize({ width: 430, height: 664 });
  if (await place() !== 'static') problems.push('the notice does not return to the page');
  await browser.close();
  if (problems.length) {
    console.error(`${pack} on a phone (WebKit):\n  ` + [...new Set(problems)].join('\n  '));
    process.exit(1);
  }
  console.log(`${pack}: nothing is covered in WebKit at 320, 375, 390, 430px`);
})().catch((error) => { console.error(error); process.exit(1); });
