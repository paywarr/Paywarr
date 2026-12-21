// Run against a disposable smoke container with an existing MoneroPay gateway.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM });
  try {
    const page = await browser.newPage({ baseURL: 'http://127.0.0.1:' + (process.env.PORT || 8899) });
    await page.goto('/login', { waitUntil: 'networkidle' });
    await page.fill('input[type=email]', 'smoke@example.com');
    await page.fill('input[type=password]', 'Smoke-pass-12345');
    await page.click('form button[type=submit]');
    await page.waitForURL(url => url.pathname !== '/login');
    await page.goto('/admin/gateways/' + process.env.GATEWAY_ID + '/edit', { waitUntil: 'networkidle' });
    const field = key => page.locator('[id$=".settings.' + key + '"]');
    const urls = { stage_url: 'https://api.invalid', stage_wallet_rpc_url: 'https://wallet.invalid',
      stage_daemon_rpc_url: 'https://daemon.invalid' };
    for (const [key, value] of Object.entries(urls)) await field(key).fill(value);
    await field('stage_wallet_auth').selectOption('digest');
    await field('stage_rpc_user').fill('tester');
    const secrets = ['stage_password', 'stage_rpc_password', 'stage_daemon_password'];
    for (const key of secrets) await field(key).fill('fixture-' + key);
    assert.ok(await field('live_url').isVisible(), 'Mainnet configuration must remain expanded');
    await field('live_url').fill('http://invalid-mainnet');
    await page.getByRole('button', { name: 'Save & test connection' }).click();
    await page.getByText('Stagenet connection test', { exact: true }).waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    for (const [key, value] of Object.entries(urls)) assert.equal(await field(key).inputValue(), value);
    assert.equal(await field('stage_wallet_auth').inputValue(), 'digest');
    assert.equal(await field('stage_rpc_user').inputValue(), 'tester');
    assert.equal(await field('checkout_mode').inputValue(), 'disabled');
    assert.equal(await field('live_url').inputValue(), '');
    for (const key of secrets) {
      assert.equal(await field(key).inputValue(), '');
      assert.match(await field(key).getAttribute('placeholder'), /Saved/);
    }
    console.log('MoneroPay Stagenet save and reload passed');
  } finally {
    await browser.close();
  }
})();
