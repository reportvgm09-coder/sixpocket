// The booking flow in a real browser, at phone and desktop size.
//
//   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
//   php artisan cache:clear        # resets the booking rate limits (10 an hour per IP)
//   php artisan serve
//   node tests/Browser/booking-flow.mjs http://127.0.0.1:8000 [screenshot folder]
//
// For each size it: loads the homepage and fails if more than 250 KB would be
// transferred (text counted gzipped, as the live server sends it); books the
// first free time on Snooker 2 from the map; books the same time from a second
// page that had it on screen first, and expects "Someone just booked that
// time."; opens the booking page; and fails on any console error.

import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const shots = process.argv[3] || null;
const BUDGET = 250 * 1024;
const TAKEN = 'Someone just booked that time.';
const SIZES = [
    { name: 'phone', viewport: { width: 390, height: 844 } },
    { name: 'desktop', viewport: { width: 1280, height: 800 } },
];

if (shots) {
    mkdirSync(shots, { recursive: true });
}

const failures = [];
const fail = (msg) => {
    failures.push(msg);
    console.log('  FAIL ' + msg);
};
const ok = (msg) => console.log('  ok   ' + msg);
const phone = () => '9' + String(Math.floor(Math.random() * 1e9)).padStart(9, '0');

async function open(browser, size) {
    const context = await browser.newContext({ viewport: size.viewport, deviceScaleFactor: 1 });
    const page = await context.newPage();
    page.errors = [];
    page.expected422 = false;
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('console', (m) => {
        if (m.type() !== 'error') {
            return;
        }
        // the browser logs the refused booking as a failed request; that one is expected
        if (page.expected422 && /status of 422/.test(m.text())) {
            return;
        }
        page.errors.push(m.text());
    });
    return page;
}

async function weigh(page) {
    const sizes = [];
    page.on('response', async (res) => {
        try {
            const body = await res.body();
            const type = res.headers()['content-type'] || '';
            const text = /text|javascript|json|svg/.test(type);
            sizes.push(text ? gzipSync(body).length : body.length);
        } catch {
            // redirects and aborted requests have no body
        }
    });
    await page.goto(base + '/book', { waitUntil: 'networkidle' });
    await page.waitForTimeout(600);
    return sizes.reduce((a, b) => a + b, 0);
}

async function pickFirstTime(page) {
    await page.locator('.olab', { hasText: 'Snooker 2' }).click();
    await page.waitForSelector('body.sheet-open');
    await page.waitForSelector('#times button, #times .none', { timeout: 10000 });
    const first = page.locator('#times button').first();
    if (!(await first.count())) {
        throw new Error('no free times on Snooker 2 today: ' + (await page.textContent('#times')));
    }
    await first.click();
    return first.getAttribute('data-at');
}

async function details(page, name) {
    await page.click('#next');
    await page.waitForSelector('#p2:not([hidden])');
    await page.fill('#nm', name);
    await page.fill('#ph', phone());
}

/** Slides the 8-ball into the pocket. */
async function slide(page) {
    const mid = async (sel) => {
        const b = await page.locator(sel).boundingBox();
        return [b.x + b.width / 2, b.y + b.height / 2];
    };
    const [from, to] = [await mid('.ball8'), await mid('#pocket')];
    await page.mouse.move(...from);
    await page.mouse.down();
    await page.mouse.move(...to, { steps: 12 });
    await page.mouse.up();
}

async function snap(page, size, what) {
    if (shots) {
        await page.screenshot({ path: `${shots}/${size.name}-${what}.png` });
    }
}

async function run(browser, size) {
    console.log(`\n${size.name} (${size.viewport.width} x ${size.viewport.height})`);
    const first = await open(browser, size);
    const bytes = await weigh(first);
    const kb = (bytes / 1024).toFixed(1);
    bytes <= BUDGET ? ok(`homepage ${kb} KB`) : fail(`homepage ${kb} KB, over 250 KB`);

    const built = await first.locator('#floor .st').count();
    built >= 6 ? ok(`map drawn with ${built} pieces`) : fail(`map has ${built} pieces`);
    await snap(first, size, '1-home');

    // the second page opens first and has the same time on screen
    const second = await open(browser, size);
    await second.goto(base + '/book', { waitUntil: 'networkidle' });

    const at1 = await pickFirstTime(first);
    await snap(first, size, '2-pick');
    const at2 = await pickFirstTime(second);
    at1 === at2 ? ok(`both pages picked ${at1}`) : fail(`pages picked different times: ${at1} and ${at2}`);

    await details(first, 'Flow Test');
    await snap(first, size, '3-details');
    await details(second, 'Second Try');

    await slide(first);
    await first.waitForSelector('#p3:not([hidden])', { timeout: 10000 });
    const code = (await first.textContent('#doneCode')).trim();
    /^SP-[2-9A-HJKMNP-Z]{4}$/.test(code) ? ok(`booked ${code}`) : fail(`no booking code, got "${code}"`);
    await first.waitForTimeout(1300); // the lights flicker on
    await snap(first, size, '4-booked');

    second.expected422 = true;
    await second.click('#pocket'); // a tap on the pocket pots it too
    await second.waitForSelector('#notice:not([hidden])', { timeout: 10000 });
    const notice = (await second.textContent('#notice')).trim();
    notice === TAKEN ? ok('second page told the time was taken') : fail(`second page said "${notice}"`);
    (await second.inputValue('#nm')) === 'Second Try' ? ok('name kept for the retry') : fail('name was lost');
    await snap(second, size, '5-taken');

    const url = await first.getAttribute('#mine', 'href');
    await first.goto(url, { waitUntil: 'networkidle' });
    (await first.textContent('.ticket-code')).trim() === code ? ok('booking page opens') : fail('booking page shows another code');
    await snap(first, size, '6-booking-page');

    for (const [label, page] of [['first', first], ['second', second]]) {
        page.errors.length ? fail(`console errors on the ${label} page: ${page.errors.join(' | ')}`) : ok(`no console errors on the ${label} page`);
    }
    await first.context().close();
    await second.context().close();
}

const browser = await chromium.launch();
try {
    for (const size of SIZES) {
        try {
            await run(browser, size);
        } catch (e) {
            fail(`${size.name}: ${e.message.split('\n')[0]}`);
        }
    }
} finally {
    await browser.close();
}

console.log(failures.length ? `\n${failures.length} failed` : '\nall passed');
process.exit(failures.length ? 1 : 0);
