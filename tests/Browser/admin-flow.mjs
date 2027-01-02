// The owner pages in a real browser, at phone size.
//
//   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
//   php artisan serve
//   node tests/Browser/admin-flow.mjs http://127.0.0.1:8000 [screenshot folder]
//
// Signs in as the demo owner; opens Home; changes the Pool price to ₹200
// and sees it on the homepage; opens Takings and the GST report; then signs
// in as the demo staff login, pays out ₹50 from the counter's cash sheet and
// expects to be refused at /admin. Fails on
// any console error. It changes the Pool price, so use a throwaway database.

import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const shots = process.argv[3] || null;
const REFUSED = 'You don’t have access to the owner pages.';

if (shots) {
    mkdirSync(shots, { recursive: true });
}

const failures = [];
const fail = (msg) => {
    failures.push(msg);
    console.log('  FAIL ' + msg);
};
const ok = (msg) => console.log('  ok   ' + msg);
const check = (cond, msg) => (cond ? ok(msg) : fail(msg));

async function open(browser) {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    page.errors = [];
    page.expect403 = false;
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('console', (m) => {
        if (m.type() !== 'error') {
            return;
        }
        // the refused page is logged as a failed request; that one is expected
        if (page.expect403 && /status of 403/.test(m.text())) {
            return;
        }
        page.errors.push(m.text());
    });
    return page;
}

async function signIn(page, login) {
    await page.goto(base + '/login');
    await page.fill('input[name="login"]', login);
    await page.fill('input[name="password"]', 'sixpocket-demo');
    await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
}

async function shot(page, name) {
    if (shots) {
        await page.screenshot({ path: `${shots}/admin-${name}.png`, fullPage: true });
    }
}

const browser = await chromium.launch();
try {
    console.log('owner');
    const owner = await open(browser);
    await signIn(owner, 'owner@sixpocket.test');

    await owner.goto(base + '/admin', { waitUntil: 'networkidle' });
    check(/Today ·/.test(await owner.textContent('body')), 'Home opens with today');
    check((await owner.locator('.sp-card-figure').count()) >= 4, 'Home shows the takings cards');
    const wide = await owner.evaluate(() => document.documentElement.scrollWidth);
    check(wide <= 390, `Home fits the phone width (${wide}px)`);
    await shot(owner, 'home');

    await owner.goto(base + '/admin/rates', { waitUntil: 'networkidle' });
    await owner.locator('tr', { hasText: 'Pool' }).first().locator('a').first().click();
    await owner.waitForLoadState('networkidle');
    const price = owner.getByLabel('Price per hour (₹, GST included)');
    await price.fill('200');
    await owner.getByRole('button', { name: 'Save changes' }).click();
    await owner.getByText('Saved').first().waitFor({ timeout: 10000 });
    ok('Pool price changed to ₹200');

    await owner.goto(base + '/book', { waitUntil: 'networkidle' });
    check((await owner.locator('.rc', { hasText: 'Pool 1' }).textContent()).includes('₹200'), 'the homepage shows Pool ₹200/hr');

    await owner.goto(base + '/admin/takings', { waitUntil: 'networkidle' });
    check((await owner.textContent('body')).includes('Takings minus expenses'), 'Takings opens');
    await shot(owner, 'takings');
    await owner.goto(base + '/admin/gst-report', { waitUntil: 'networkidle' });
    check((await owner.title()).includes('GST report'), 'the GST report opens');
    check(owner.errors.length === 0, 'no console errors as the owner' + (owner.errors.length ? ': ' + owner.errors.join(' | ') : ''));

    console.log('staff');
    const staff = await open(browser);
    await signIn(staff, '91234 56789');

    // the counter's cash sheet: a paid-out from the drawer, and still signed in after it
    await staff.goto(base + '/counter', { waitUntil: 'networkidle' });
    await staff.locator('button.tb', { hasText: 'Cash' }).click();
    await staff.getByText('Cash in the drawer').first().waitFor();
    await staff.getByRole('button', { name: 'Pay out cash' }).click();
    await staff.getByLabel('Amount in rupees').fill('50');
    await staff.getByRole('button', { name: 'Café supplies' }).click();
    await staff.getByLabel('What the cash was for').fill('Milk');
    await staff.getByRole('button', { name: 'Pay out', exact: true }).click();
    await staff.getByText('Paid out ₹50 · Milk.').first().waitFor({ timeout: 10000 });
    ok('a paid-out from the counter\'s cash sheet');
    await shot(staff, 'counter-cash');
    await staff.goto(base + '/counter', { waitUntil: 'networkidle' });
    check(new URL(staff.url()).pathname === '/counter', 'staff are still signed in at the counter');

    staff.expect403 = true;
    const response = await staff.goto(base + '/admin', { waitUntil: 'networkidle' });
    check(response.status() === 403, `staff get 403 at /admin (${response.status()})`);
    check((await staff.textContent('body')).includes(REFUSED), 'staff see the refusal text');
    check(staff.errors.length === 0, 'no console errors as staff' + (staff.errors.length ? ': ' + staff.errors.join(' | ') : ''));
} catch (e) {
    fail(String(e));
} finally {
    await browser.close();
}

console.log(failures.length ? `${failures.length} failed` : 'all ok');
process.exit(failures.length ? 1 : 0);
