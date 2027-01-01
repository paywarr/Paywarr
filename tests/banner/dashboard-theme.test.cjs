// Browser contract test for the dashboard's styles without a Laravel/database fixture.
// Integration and Docker smoke tests exercise the actual rendered authenticated pages.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const dashboard = read('extensions/Servers/Paywarr/Concerns/Dashboard.php');
const hub = read('extensions/Servers/Paywarr/Concerns/Hub.php');
const css = dashboard.match(/DASHBOARD_CSS = <<<'HTML'\n<style>([\s\S]*?)<\/style>\nHTML;/)?.[1];
assert.ok(css, 'dashboard CSS was found');
const card = hub.match(/style="(border-radius:var\(--pw-dash-card-radius,[^']+)'/)?.[1];
assert.ok(card, 'shared card styles were found');
const v2 = read('themes/paywarr/views/layouts/colors.blade.php')
    .match(/<style>([\s\S]*?)<\/style>/)?.[1]
    .replace(/@php[\s\S]*?@endphp|@foreach\(.*\)|@endforeach/g, '')
    .replace('--color-chart-{{ $i }}: {{ $chart }};', '')
    .replace('{!! $selector !!}', ':root, .dark')
    .replace(/@if\(\$light\)[\s\S]*?@else([\s\S]*?)@endif/g, '$1')
    .replace(/\{\{\s*\$light \? 'light' : 'dark'\s*\}\}/g, 'dark')
    .replace(/\{\{\s*\$hsl\('[^']+',\s*'([^']+)'\)\s*\}\}/g, '$1');
assert.ok(v2 && !v2.includes('{{'), 'V2 default tokens were found');

const neutral = ':root{--color-primary:213 85% 65%;--color-secondary:200 65% 60%;--color-neutral:215 15% 23%;--color-background-secondary:215 15% 12%;--color-error:0 80% 55%;--color-warning:38 92% 60%}';
const fixture = '<div class="pw-dash"><div class="pw-dash-grid">' +
    '<section class="pw-dash-card pw-dash-watch-card" style="' + card + 'border:var(--pw-dash-card-border,0);grid-column:1/-1">Watch</section>' +
    '<nav class="pw-dash-shortcuts"><a href="#services">AReallyLongServiceNameThatMustFitOnMobile</a><a href="#requests">Requests</a></nav>' +
    '<section class="pw-dash-card" style="' + card + 'border:var(--pw-dash-card-border,0)">Service</section>' +
    '<section class="pw-dash-card" style="' + card + 'border:var(--pw-dash-card-border,0)">Community</section></div>' +
    '<div class="pw-dash-grid pw-dash-grid--more"><section>Requests</section><section>Stats</section></div>' +
    '<div class="pw-dash-action pw-dash-warning">Invoice pending</div></div>';

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM || undefined });
    try {
        const page = await browser.newPage({ viewport: { width: 1000, height: 800 } });
        const style = (selector, property) => page.locator(selector).first().evaluate((el, prop) => getComputedStyle(el)[prop], property);
        const load = styles => page.setContent('<style>body{margin:0}' + neutral + styles + css + '</style>' + fixture);

        await load('');
        assert.equal(await style('.pw-dash-card', 'borderTopWidth'), '0px');
        assert.equal(await style('.pw-dash-card', 'borderRadius'), '17.6px');
        assert.equal((await style('.pw-dash-grid', 'gridTemplateColumns')).split(' ').length, 3);

        await load(v2);
        assert.equal(await style('.pw-dash-card', 'borderRadius'), '22px');
        assert.equal(await style('.pw-dash-card', 'paddingLeft'), '24px');
        assert.equal(await style('.pw-dash-card', 'borderTopWidth'), '1px');
        assert.match(await style('.pw-dash-watch-card', 'backgroundImage'), /radial-gradient/);

        // A separate native theme can override layout and decoration without V2 classes.
        await load(':root{--pw-dash-card-radius:8px;--pw-dash-card-padding:12px;--pw-dash-grid-template:minmax(0,1fr) minmax(0,1fr);--pw-dash-grid-gap:24px;--pw-dash-shortcut-radius:6px;--color-warning:120 50% 40%}');
        assert.equal(await style('.pw-dash-card', 'borderRadius'), '8px');
        assert.equal(await style('.pw-dash-card', 'paddingLeft'), '12px');
        assert.equal(await style('.pw-dash-grid', 'gap'), '24px');
        assert.equal((await style('.pw-dash-grid', 'gridTemplateColumns')).split(' ').length, 2);
        assert.equal((await style('.pw-dash-grid--more', 'gridTemplateColumns')).split(' ').length, 2);
        assert.equal(await style('.pw-dash-shortcuts a', 'borderRadius'), '6px');
        assert.equal(await style('.pw-dash-warning', 'borderTopColor'), 'rgba(51, 153, 51, 0.5)');

        await load(v2);
        await page.setViewportSize({ width: 320, height: 800 });
        assert.equal((await style('.pw-dash-grid', 'gridTemplateColumns')).split(' ').length, 1);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'V2 dashboard does not overflow at 320px');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.locator('.pw-dash-shortcuts a').first().hover();
        assert.equal(await style('.pw-dash-shortcuts a', 'transform'), 'none');
        assert.equal(await style('.pw-dash-shortcuts a', 'transitionDuration'), '0s');
        console.log('Dashboard theme contract: default, V2, custom theme, mobile, reduced motion OK');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
