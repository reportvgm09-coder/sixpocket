// The counter's 3D floor map in a real browser, on a freshly seeded demo site
// (see "Browser checks" in the README):
//
//   node tests/Browser/floor-flow.mjs http://127.0.0.1:8000
//
// It taps every table on the map and checks the right panel opens, that the
// panel survives the page's refreshes, starts Pool 2 from the map and checks
// its light and timer come on, and checks the cards switch, Escape, the
// keyboard and the phone layout. Exits non-zero on any failure.

import { createRequire } from 'node:module';

const { chromium } = createRequire(import.meta.url)('playwright');
const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
let failed = 0;
const check = (ok, what) => {
    console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}`);
    failed += ok ? 0 : 1;
};

const browser = await chromium.launch();
async function open(width, height) {
    const p = await (await browser.newContext({ viewport: { width, height } })).newPage();
    p.setDefaultTimeout(10000);
    p.on('pageerror', (e) => check(false, `no page errors: ${e.message}`));
    await p.goto(base + '/login');
    await p.fill('#login', '91234 56789');
    await p.fill('#password', 'sixpocket-demo');
    await p.click('button[type=submit]');
    await p.waitForURL((u) => u.pathname === '/counter');
    await p.locator('.has-map .olab').first().waitFor();
    await p.waitForTimeout(500);
    p.panel = p.locator('.card.is-picked');
    p.tap = async (name) => {
        const id = await p.locator('article.card', { has: p.locator('h2', { hasText: name }) }).getAttribute('data-station');
        const box = await p.locator(`.st[data-id="${id}"] .hit`).boundingBox();
        await p.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        return box;
    };
    return p;
}
const namesInside = (p) => p.evaluate(() => {
    const m = document.querySelector('.map').getBoundingClientRect();
    return [...document.querySelectorAll('.olab')].map((e) => e.getBoundingClientRect()).filter((r) => r.width)
        .every((r) => r.left >= m.left && r.right <= m.right && r.top >= m.top && r.bottom <= m.bottom);
});
const refreshed = (p) => p.waitForResponse((r) => r.url().includes('livewire') && r.request().method() === 'POST');

try {
    const p = await open(1366, 768);
    check(await namesInside(p), 'no table name is cut off');
    const names = ['Snooker 1', 'Snooker 2', 'Pool 1', 'Pool 2', 'PS5 1', 'PS5 2'];
    for (const name of names) {
        const box = await p.tap(name);
        await p.waitForTimeout(150);
        const shown = await p.panel.locator('h2').allTextContents();
        check(shown.join() === name, `tapping ${name} opens its panel (${Math.round(box.width)} × ${Math.round(box.height)} px)`);
    }

    await p.tap('Pool 2');
    await refreshed(p);
    await refreshed(p);
    await p.waitForTimeout(200);
    check((await p.panel.locator('h2').textContent()) === 'Pool 2', 'the panel stays open while the page refreshes');
    check(await p.locator('.has-map').count() === 1, 'the map stays on while the page refreshes');

    await p.panel.getByRole('button', { name: 'Start', exact: true }).click();
    await p.locator('.sheet').getByRole('button', { name: /^Non-members/ }).click();
    await p.panel.locator('.card-timer').waitFor();
    const label = p.locator('.olab', { hasText: 'Pool 2' });
    await label.locator('em').waitFor();
    check(/^Pool 2\s*0:00 · ₹/.test((await label.textContent()).trim()), 'the label shows the time and amount once it starts');
    check(await p.locator('.st.lit').count() > 0, 'the light over the table is on');

    await p.keyboard.press('Escape');
    check(await p.panel.count() === 0, 'Escape closes the panel');
    await p.getByRole('button', { name: /^PS5 1/ }).focus();
    await p.keyboard.press('Enter');
    check((await p.panel.locator('h2').textContent()) === 'PS5 1', 'the keyboard opens a table too');

    await p.getByRole('button', { name: 'Hide map' }).click();
    check(await p.locator('article.card:visible').count() === 6, 'Hide map brings back the six cards');
    await p.reload();
    await p.getByRole('button', { name: 'Show map' }).waitFor();
    check(await p.locator('article.card:visible').count() === 6, 'the device remembers the cards');
    await p.getByRole('button', { name: 'Show map' }).click();
    await p.waitForTimeout(400);
    await p.tap('Snooker 2');
    check((await p.panel.locator('h2').textContent()) === 'Snooker 2', 'the map fits again after it was hidden');

    const phone = await open(390, 844);
    check(await phone.locator('article.card:visible').count() === 6, 'a phone shows the map and all six cards');
    check(await namesInside(phone), 'no table name is cut off on a phone');
    check(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'the phone page does not scroll sideways');
    await phone.tap('PS5 2');
    await phone.waitForTimeout(900);
    check(await phone.panel.evaluate((e) => e.getBoundingClientRect().bottom <= innerHeight), 'tapping a table on a phone scrolls to its card');
} catch (e) {
    check(false, e.message.split('\n')[0]);
} finally {
    await browser.close();
}
process.exit(failed ? 1 : 0);
