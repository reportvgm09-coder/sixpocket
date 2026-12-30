// Starting and closing a match, on the club PC and on the website, in a real
// browser. Set the two servers up as for hub-flow.mjs, with the website's SMS
// settings from the README's "Browser check"; this script plays the SMS
// service on port 8767 and runs the PC's sync loop itself.
//
//   SITE_DB=/abs/site.sqlite PC_DB=/abs/hub.sqlite [SHOTS=folder] \
//     node tests/Browser/match-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
//
// A member signs in and books Pool 1 for later today; staff at the PC start it
// with the code as two teams with a guest, stop it and split the bill: three
// shares go on accounts and the guest pays cash. The member sees their share
// in My account. Then staff on a 360 px phone start, stop and take payment
// for Pool 2 on the website. The club must have a slot left today.

import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const { chromium } = createRequire(import.meta.url)('playwright');
const site = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const pc = (process.argv[3] || 'http://127.0.0.1:8001').replace(/\/$/, '');
const { SITE_DB, PC_DB, SHOTS } = process.env;
if (!SITE_DB || !PC_DB) {
    console.error("Set SITE_DB and PC_DB to the absolute paths of the two servers' SQLite files.");
    process.exit(2);
}
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

const failures = [];
const check = (good, msg) => {
    if (!good) failures.push(msg);
    console.log((good ? '  ok   ' : '  FAIL ') + msg);
};
const siteEnv = { ...process.env, SIXPOCKET_MODE: 'cloud', DB_CONNECTION: 'sqlite', DB_DATABASE: SITE_DB };
const artisan = (...args) => execFileSync('php', ['artisan', ...args], { env: siteEnv }).toString();

const texts = [];
const sms = createServer((req, res) => {
    let body = '';
    req.on('data', (d) => (body += d));
    req.on('end', () => {
        texts.push(body);
        res.setHeader('Content-Type', 'application/json');
        res.end(JSON.stringify({ return: true, request_id: 'r1', message: ['SMS sent successfully.'] }));
    });
}).listen(8767, '127.0.0.1');

let sync = null;
const browser = await chromium.launch();

async function open(width, height) {
    const page = await (await browser.newContext({ viewport: { width, height }, timezoneId: 'Asia/Kolkata' })).newPage();
    await page.addInitScript(() => localStorage.setItem('sixpocket.counter.view', 'cards')); // the map has its own check: floor-flow
    page.errors = [];
    page.on('dialog', (d) => d.accept());
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('console', (m) => m.type() === 'error' && page.errors.push(m.text()));
    page.look = async (name) => {
        await page.waitForTimeout(350);
        const wide = await page.evaluate(() => document.documentElement.scrollWidth);
        check(wide <= width, `${name} fits ${width}px (${wide}px)`);
        if (SHOTS) await page.screenshot({ path: `${SHOTS}/match-${name.replace(/\W+/g, '-')}.png` });
    };
    page.card = (name) => page.locator('article.card', { has: page.getByRole('heading', { name, exact: true }) });
    page.sheet = page.locator('aside.sheet');
    return page;
}

async function signIn(page, base) {
    await page.goto(base + '/login');
    await page.fill('#login', '91234 56789');
    await page.fill('#password', 'sixpocket-demo');
    await page.click('button[type="submit"]');
    await page.waitForURL((u) => u.pathname === '/counter');
}

try {
    artisan('tinker', '--execute', `
        $club = App\\Models\\Club::current(); $staff = App\\Models\\User::where('phone', '+919123456789')->sole();
        foreach (['9812345671' => 'Arjun', '9812345672' => 'Priya'] as $phone => $name) {
            app(App\\Members\\MakeMember::class)->handle($club, app(App\\Credit\\Customers::class)->forPhone((string) $phone, $name), $staff);
        }`);

    console.log('a member books');
    const member = await open(360, 780);
    await member.goto(site + '/member/login', { waitUntil: 'networkidle' });
    await member.locator('input[type="tel"]').fill('98000 00001');
    await member.locator('main form button[type="submit"]').first().click();
    await member.locator('input[autocomplete="one-time-code"]').waitFor({ timeout: 10000 });
    const login = (texts.at(-1).match(/\b\d{6}\b/) || [])[0];
    await member.locator('input[autocomplete="one-time-code"]').fill(login ?? '');
    await member.locator('main form button[type="submit"]').first().click();
    await member.waitForURL((u) => u.pathname === '/account', { timeout: 10000 });
    await member.goto(site + '/', { waitUntil: 'networkidle' });
    await member.locator('.olab', { hasText: 'Pool 1' }).click();
    await member.waitForSelector('body.sheet-open');
    await member.locator('#times button').first().waitFor({ timeout: 10000 });
    await member.locator('#times button').first().click();
    await member.click('#next');
    await member.waitForSelector('#p2:not([hidden])');
    await member.click('#next');
    await member.waitForSelector('#p3:not([hidden])', { timeout: 10000 });
    const code = (await member.textContent('#doneCode')).trim();
    check(/^SP-/.test(code), `Ravi booked Pool 1 today, ${code}`);

    console.log('the club PC starts it');
    const pairing = (artisan('sixpocket:hub-pair', 'six-pocket', '--force').match(/Pairing code: (\S+)/) || [])[1];
    const desk = await open(1366, 820);
    await desk.goto(pc + '/', { waitUntil: 'networkidle' });
    await desk.fill('#website', site);
    await desk.fill('#code', pairing ?? '');
    await desk.click('button[type="submit"]');
    await desk.waitForURL((u) => u.pathname === '/login', { timeout: 60000 });
    sync = spawn('php', ['artisan', 'sixpocket:sync', '--loop'], {
        env: { ...process.env, SIXPOCKET_MODE: 'hub', DB_CONNECTION: 'sqlite', DB_DATABASE: PC_DB, SIXPOCKET_WEBSITE: site },
        stdio: ['ignore', 'ignore', 'inherit'],
    });
    await signIn(desk, pc);

    const codeBox = desk.sheet.getByLabel(/^Booking code/);
    const askForCode = async (table) => {
        await desk.card(table).getByRole('button', { name: 'Start', exact: true }).click();
        await desk.sheet.waitFor();
        if (!(await codeBox.count())) await desk.sheet.getByRole('button', { name: 'I have a booking code' }).click();
        await codeBox.fill(code);
        await desk.sheet.getByRole('button', { name: 'Continue' }).click();
    };
    await askForCode('Pool 2');
    await desk.getByText(/That code is for Pool 1/).first().waitFor({ timeout: 10000 });
    check(true, 'the code is refused on another table, which says where it is for');
    await desk.sheet.getByRole('button', { name: 'Close' }).click();
    await desk.sheet.waitFor({ state: 'detached' });
    await askForCode('Pool 1');
    await desk.sheet.getByRole('button', { name: /^Members match/ }).click();
    await desk.sheet.locator('.player', { hasText: 'Ravi (demo)' }).waitFor({ timeout: 10000 });
    check(true, 'player 1 is filled in from the booking');
    await desk.sheet.getByRole('button', { name: 'Add 2 more players' }).click();
    for (const name of ['Arjun', 'Priya', 'Guest']) {
        await desk.sheet.locator('.pick', { hasText: name }).first().click();
        await desk.sheet.locator('.player', { hasText: name }).waitFor({ timeout: 10000 });
    }
    await desk.look('players');
    await desk.sheet.getByRole('button', { name: 'Start Pool 1' }).click();
    await desk.card('Pool 1').locator('.card-timer').waitFor({ timeout: 10000 });
    const names = (await desk.card('Pool 1').locator('.card-meta').textContent()).replace(/\s+/g, ' ');
    check(['Ravi', 'Arjun', 'Priya', 'Guest'].every((n) => names.includes(n)), `the card names both teams: ${names.trim()}`);

    console.log('and closes it');
    await desk.card('Pool 1').getByRole('button', { name: /Stop/ }).click();
    await desk.sheet.locator('button.item', { hasText: 'Masala chai' }).click();
    await desk.sheet.locator('.line', { hasText: 'Masala chai' }).waitFor({ timeout: 10000 });
    await desk.sheet.getByRole('button', { name: 'Stop the clock' }).click();
    await desk.sheet.getByRole('heading', { name: 'Who pays?' }).waitFor({ timeout: 10000 });
    await desk.look('who pays');
    await desk.sheet.getByRole('button', { name: 'Split between 4' }).click();
    await desk.sheet.getByRole('heading', { name: 'One still to pay' }).waitFor({ timeout: 10000 });
    check((await desk.sheet.locator('.payer small', { hasText: /^On account/ }).count()) === 3, "three members' shares go on their accounts");
    await desk.look('split');
    await desk.sheet.getByRole('button', { name: /^Guest pays .* by Cash$/ }).click();
    await desk.sheet.getByRole('heading', { name: 'All paid' }).waitFor({ timeout: 10000 });
    check(true, 'the guest pays cash');
    await desk.sheet.getByRole('button', { name: 'Done' }).click();

    console.log('My account');
    let owes = '';
    for (let i = 0; i < 20 && !/₹[1-9]/.test(owes); i++) {
        await member.waitForTimeout(500);
        await member.goto(site + '/account', { waitUntil: 'networkidle' });
        owes = await member.locator('.owed strong').textContent();
    }
    check(/₹[1-9]/.test(owes), `Ravi sees their share: owes ${owes}`);
    check(!(await member.textContent('main')).includes('Arjun'), 'and nobody else');
    await member.look('account');

    console.log('Tables on the website, on a phone');
    const phone = await open(360, 740);
    await signIn(phone, site);
    await phone.getByRole('heading', { name: 'Tables', exact: true }).waitFor();
    await phone.waitForTimeout(6000); // the PC notices the page is open
    await phone.look('tables');
    const seconds = async (press, done) => {
        const from = Date.now();
        await press();
        await done.waitFor({ timeout: 20000 });
        return Number(((Date.now() - from) / 1000).toFixed(1));
    };
    await phone.card('Pool 2').getByRole('button', { name: 'Start', exact: true }).click();
    let took = await seconds(() => phone.sheet.getByRole('button', { name: /^Non-members/ }).click(), phone.card('Pool 2').locator('.card-timer'));
    check(took < 6, `Pool 2 started from the website in ${took} s`);
    await desk.card('Pool 2').locator('.card-timer').waitFor({ timeout: 10000 });
    check(true, 'and is playing on the club PC');
    await phone.card('Pool 2').getByRole('button', { name: /Stop/ }).click();
    await phone.sheet.getByRole('button', { name: 'Stop the clock' }).click();
    await phone.sheet.getByText('Asking the club PC').waitFor({ timeout: 5000 });
    await phone.look('asking');
    await phone.sheet.locator('.btn-pay', { hasText: 'UPI' }).waitFor({ timeout: 20000 });
    await phone.look('bill');
    took = await seconds(() => phone.sheet.locator('.btn-pay', { hasText: 'UPI' }).click(), phone.sheet.locator('.paid-no'));
    check(took < 6, `paid by UPI from the website in ${took} s, ${await phone.sheet.locator('.paid-no').textContent()}`);
    await phone.look('paid');

    for (const [name, page] of Object.entries({ member, desk, phone })) {
        check(page.errors.length === 0, `no console errors: ${name} ${page.errors.join(' | ')}`);
    }
} catch (e) {
    check(false, String(e.stack || e));
} finally {
    sync?.kill();
    await browser.close();
    sms.close();
}
console.log(failures.length ? `\n${failures.length} failed` : '\nall ok');
process.exit(failures.length ? 1 : 0);
