// Credit in a real browser, at phone size.
//
//   php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder
//   php artisan serve
//   node tests/Browser/credit-flow.mjs http://127.0.0.1:8000 [screenshot folder]
//
// The owner sees the demo customer; staff start a walk-in with their number,
// stop, put the bill on credit, open the customer, take part payment in cash
// and see it on the cash sheet. Fails on any console error. It leaves a bill
// behind, so use a throwaway database.

import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const shots = process.argv[3] || null;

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
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('console', (m) => {
        if (m.type() !== 'error') {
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
        await page.screenshot({ path: `${shots}/credit-${name}.png`, fullPage: true });
    }
}

const browser = await chromium.launch();
try {
    console.log('owner');
    const owner = await open(browser);
    await signIn(owner, 'owner@sixpocket.test');
    await owner.goto(base + '/admin/customers', { waitUntil: 'networkidle' });
    check((await owner.textContent('body')).includes('Ravi (demo)'), 'the owner sees the demo customer');
    await shot(owner, 'customers');

    console.log('staff');
    const staff = await open(browser);
    await signIn(staff, '91234 56789');
    await staff.goto(base + '/counter', { waitUntil: 'networkidle' });
    const wide = await staff.evaluate(() => document.documentElement.scrollWidth);
    check(wide <= 390, `the counter fits the phone width (${wide}px)`);
    await shot(staff, 'counter');

    const sheet = staff.locator('aside.sheet');
    await staff.getByRole('article', { name: /^Snooker 1,/ }).getByRole('button', { name: 'Start' }).click();
    await shot(staff, 'start');
    await sheet.locator('button.kind', { hasText: 'Non-members' }).click();

    await staff.getByRole('article', { name: /^Snooker 1,/ }).getByRole('button', { name: /Stop/ }).click();
    await sheet.getByRole('button', { name: 'Stop the clock' }).click();
    await sheet.getByRole('button', { name: /^One bill/ }).click();
    await sheet.getByText('Paid in full by').waitFor({ timeout: 10000 }); // stopping empties the number box
    await sheet.getByLabel("Customer's mobile number").fill('98000 00001');
    await sheet.getByRole('button', { name: 'Add', exact: true }).click();
    await sheet.getByText('Ravi (demo)').first().waitFor({ timeout: 10000 });
    ok('their number on the bill finds the member');
    const credit = sheet.getByRole('button', { name: /Put on Ravi/ });
    await credit.waitFor({ timeout: 10000 });
    await shot(staff, 'pay');
    await credit.click();
    await sheet.getByRole('button', { name: 'Done' }).waitFor({ timeout: 10000 });
    ok('the bill goes on credit');
    await shot(staff, 'paid');
    await sheet.getByRole('button', { name: 'Done' }).click();

    await staff.locator('button.tb', { hasText: 'Customers' }).click();
    await sheet.getByRole('button', { name: /Ravi \(demo\)/ }).click();
    await sheet.getByText('Owes', { exact: true }).waitFor({ timeout: 10000 });
    check((await sheet.textContent()).includes('₹180'), 'they owe the ₹180 minimum');
    await sheet.getByLabel('Amount paid in rupees').fill('100');
    await sheet.getByRole('button', { name: 'Cash', exact: true }).click();
    await staff.getByText('Taken ₹100 from Ravi (demo).').first().waitFor({ timeout: 10000 });
    check((await sheet.textContent()).includes('₹80'), '₹80 is still owed');
    await shot(staff, 'customer');
    await sheet.getByRole('button', { name: 'Close' }).click();

    await staff.locator('button.tb', { hasText: 'Cash' }).click();
    await sheet.getByText('Credit repaid in cash').waitFor({ timeout: 10000 });
    ok('the cash sheet shows the repayment');
    await shot(staff, 'cash');

    await owner.goto(base + '/admin/customers', { waitUntil: 'networkidle' });
    check(await owner.getByText('₹80', { exact: true }).first().isVisible(), 'the owner sees ₹80 owed');
    check((await owner.getByText('₹80', { exact: true }).first().boundingBox()).x < 390, '"Owes" shows without scrolling sideways');
    await shot(owner, 'customers-owing');
    await owner.getByRole('link', { name: /Ravi \(demo\)/ }).first().click();
    await owner.waitForLoadState('networkidle');
    const profile = await owner.evaluate(() => document.documentElement.scrollWidth);
    check(profile <= 390, `the customer's page fits the phone width (${profile}px)`);
    await shot(owner, 'customer-page');

    check(owner.errors.length === 0, 'no console errors as the owner' + (owner.errors.length ? ': ' + owner.errors.join(' | ') : ''));
    check(staff.errors.length === 0, 'no console errors as staff' + (staff.errors.length ? ': ' + staff.errors.join(' | ') : ''));
} catch (e) {
    fail(String(e));
} finally {
    await browser.close();
}

console.log(failures.length ? `${failures.length} failed` : 'all ok');
process.exit(failures.length ? 1 : 0);
