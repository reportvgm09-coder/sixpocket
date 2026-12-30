// Printing on the club PC, in a real browser, with a stand-in for the desktop
// app that records every page sent to a printer. See "Printing" in the README:
//
//   SITE_DB=/abs/site.sqlite PC_DB=/abs/hub.sqlite \
//     node tests/Browser/print-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
//
// Both databases must be fresh, and the PC's server started with
// NATIVEPHP_API_URL=http://127.0.0.1:4555/api/. SHOTS=dir keeps screenshots of
// the counter and of each printed page.

import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const site = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const pc = (process.argv[3] || 'http://127.0.0.1:8001').replace(/\/$/, '');
const { SITE_DB, SHOTS } = process.env;
if (!SITE_DB) {
    console.error("Set SITE_DB to the absolute path of the website's SQLite file.");
    process.exit(2);
}
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

const failures = [];
const check = (pass, msg) => {
    if (!pass) failures.push(msg);
    console.log(`  ${pass ? 'ok  ' : 'FAIL'} ${msg}`);
};

// The desktop app's printer address.
const printed = [];
let refuse = false;
const stub = createServer((req, res) => {
    let body = '';
    req.on('data', (d) => (body += d));
    req.on('end', () => {
        res.setHeader('Content-Type', 'application/json');
        if (req.url === '/api/system/printers') {
            res.end(JSON.stringify({ printers: ['POS-80', 'Kitchen-80'].map((name) => ({ name, displayName: name })) }));
        } else if (req.url === '/api/system/print' && !refuse) {
            const { printer, html } = JSON.parse(body);
            printed.push({ printer, html: decodeURIComponent(html) });
            res.end('{}');
        } else {
            res.statusCode = 500;
            res.end('{}');
        }
    });
});

async function main() {
    await new Promise((r) => stub.listen(4555, '127.0.0.1', r));
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width: 1366, height: 768 } });
        const p = await context.newPage();
        await p.addInitScript(() => localStorage.setItem('sixpocket.counter.view', 'cards')); // the map has its own check: floor-flow
        const errors = [];
        p.on('pageerror', (e) => errors.push(String(e)));
        p.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
        const shot = async (name) => SHOTS && p.screenshot({ path: `${SHOTS}/${name}.png` });
        const sheet = p.locator('.sheet');
        const toast = (text) => p.locator('.toast', { hasText: text }).last().waitFor({ timeout: 10000 }).then(() => true, () => false);
        const button = (name) => sheet.getByRole('button', { name, exact: true });
        const until = async (test) => {
            for (let i = 0; i < 50 && !(await test()); i++) await p.waitForTimeout(100);
            return test();
        };

        const env = { ...process.env, SIXPOCKET_MODE: 'cloud', DB_CONNECTION: 'sqlite', DB_DATABASE: SITE_DB };
        const out = execFileSync('php', ['artisan', 'sixpocket:hub-pair', 'six-pocket', '--force'], { env }).toString();
        await p.goto(pc + '/', { waitUntil: 'networkidle' });
        await p.fill('#website', site);
        await p.fill('#code', (out.match(/Pairing code: (\S+)/) || [])[1] ?? '');
        await p.click('button[type="submit"]');
        await p.waitForURL((u) => u.pathname === '/login', { timeout: 60000 });
        await p.fill('#login', '91234 56789');
        await p.fill('#password', 'sixpocket-demo');
        await p.click('button[type="submit"]');
        await p.waitForURL((u) => u.pathname === '/counter');
        check(true, 'paired and signed in');

        console.log('\n1. Choose printers');
        await p.locator('button.tb', { hasText: 'Printers' }).click();
        await sheet.locator('select[aria-label="Printer for bills"]').selectOption('POS-80');
        await p.waitForTimeout(400);
        await sheet.locator('select[aria-label="Printer for kitchen slips"]').selectOption('Kitchen-80');
        await p.waitForTimeout(400);
        await sheet.getByRole('button', { name: 'Test print' }).first().click();
        check(await toast('Test page sent to POS-80.'), 'test print sent to the bill printer');
        await shot('1-printers');
        await sheet.locator('button.x').click();

        console.log('\n2. Order and send');
        await p.locator('button.tb', { hasText: 'Café bill' }).click();
        const item = async (name) => {
            const before = await sheet.locator('.line').allTextContents();
            await sheet.locator('button.item', { hasText: name }).click();
            await until(async () => (await sheet.locator('.line').allTextContents()).join() !== before.join());
        };
        await item('Masala chai');
        await item('Masala chai');
        await item('Water');
        check(await sheet.getByText('2 items not sent to the kitchen').first().isVisible(), 'two chais wait; water does not');
        await sheet.locator('input[aria-label="Note for the kitchen"]').fill('less sugar #1 100%');
        await shot('2-unsent');
        await button('Send to kitchen').click();
        check(await toast('Kitchen slip 1 sent.'), 'slip 1 sent');
        const slip = printed.at(-1);
        check(slip.printer === 'Kitchen-80' && slip.html.includes('less sugar #1 100%') && slip.html.includes('2 × Masala chai') && !slip.html.includes('Water'), 'the slip has the chais and the whole note');

        console.log('\n3. Cancel one, then a printer problem');
        await sheet.locator('button[aria-label="Remove one Masala chai"]').click();
        check(await until(() => printed.at(-1).html.includes('CANCEL')), 'a CANCEL slip printed');
        refuse = true;
        await item('Cheese Maggi');
        await button('Send to kitchen').click();
        await p.locator('.slip-failed').waitFor({ timeout: 10000 });
        await sheet.locator('button.x').click();
        await sheet.waitFor({ state: 'hidden' });
        await shot('3-failed');
        check(await p.locator('.slip-failed', { hasText: "Kitchen slip 3 didn't print" }).isVisible(), 'the counter says slip 3 did not print');
        const before = printed.length;
        refuse = false;
        await p.locator('.slip-failed button', { hasText: 'Try again' }).click();
        check(await until(async () => (await p.locator('.slip-failed').count()) === 0), 'Try again cleared it');
        check(printed.length === before + 1 && printed.at(-1).html.includes('Cheese Maggi'), 'the same order printed once');

        console.log('\n4. Pay and print the bill');
        await p.locator('button.tb', { hasText: 'Open bills' }).click();
        await sheet.locator('button, li', { hasText: '₹' }).first().click();
        await sheet.locator('button.btn-pay', { hasText: 'Cash' }).click();
        await button('Print').waitFor({ timeout: 10000 });
        await shot('4-paid');
        await button('Print').click();
        check(await toast('Bill sent to POS-80.'), 'bill sent to the bill printer');
        const bill = printed.at(-1);
        check(bill.printer === 'POS-80' && bill.html.includes('Tax invoice') && bill.html.includes('Masala chai'), 'the bill is the tax invoice');
        await button('Print kitchen slip again').click();
        check(await toast('printed again'), 'slip printed again');
        check(printed.at(-1).html.includes('COPY'), 'and marked COPY');
        check(errors.length === 0, 'no console errors ' + errors.join(' | '));

        if (SHOTS) {
            const paper = await (await browser.newContext({ viewport: { width: 302, height: 300 }, deviceScaleFactor: 2 })).newPage();
            for (const [i, page] of printed.entries()) {
                await paper.setContent(page.html);
                await paper.screenshot({ path: `${SHOTS}/paper-${i}.png`, fullPage: true });
            }
        }
    } finally {
        await browser.close();
        stub.close();
    }
}

main()
    .catch((e) => failures.push(String(e.stack || e)) && console.log(e))
    .finally(() => {
        console.log(failures.length ? `\n${failures.length} failed` : '\nall ok');
        process.exit(failures.length ? 1 : 0);
    });
