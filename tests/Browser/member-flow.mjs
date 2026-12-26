// Members, SMS and WhatsApp in a real browser, at 360 px wide.
//
// Start the site on a freshly seeded demo database with the settings in the
// README's "Browser check"; this script plays both services itself on port 8767.
//
//   node tests/Browser/member-flow.mjs http://127.0.0.1:8000 [screenshot folder]
//
// The owner switches messages on and sends a test; a guest books for tomorrow
// with only a number and gets a message; staff make them a member; the
// owner makes them exclusive with credit; they sign in with the SMS code, book without typing, cancel in My account and sign out;
// a STOP reply shows in the owner pages. Fails on any console error, and on
// anything wider than the screen.

import { createHmac } from 'node:crypto';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const shots = process.argv[3] || null;
const WIDTH = 360;
const NUMBER = '9812345670';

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

// --- stand-in for WhatsApp and the SMS service
const sent = [];
const texts = [];
const whatsapp = createServer((req, res) => {
    let body = '';
    req.on('data', (d) => (body += d));
    req.on('end', () => {
        const message = JSON.parse(body);
        if (req.url === '/dev/bulkV2') {
            texts.push({ ...message, key: req.headers.authorization });
            res.setHeader('Content-Type', 'application/json');
            res.end(JSON.stringify({ return: true, request_id: 'r1', message: ['SMS sent successfully.'] }));
            return;
        }
        message.id = `wamid.${sent.length + 1}`;
        sent.push(message);
        res.setHeader('Content-Type', 'application/json');
        res.end(JSON.stringify({ messages: [{ id: message.id }] }));
    });
}).listen(8767, '127.0.0.1');

const values = (m, type) => m.template.components.find((c) => c.type === type)?.parameters.map((p) => p.text);
async function message(name, after = 0) {
    for (let i = 0; i < 50; i++) {
        const found = sent.slice(after).find((m) => m.template?.name === name || (name === 'text' && m.type === 'text'));
        if (found) {
            return found;
        }
        await new Promise((r) => setTimeout(r, 200));
    }
    throw new Error(`WhatsApp was never asked to send ${name}`);
}
async function report(value) {
    const body = JSON.stringify({ entry: [{ changes: [{ field: 'messages', value: { metadata: { phone_number_id: '1055' }, ...value } }] }] });
    const signature = 'sha256=' + createHmac('sha256', 'stand-in').update(body).digest('hex');
    return (await fetch(base + '/api/whatsapp', { method: 'POST', body, headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': signature } })).status;
}
const now = () => String(Math.floor(Date.now() / 1000));

async function open(browser) {
    const context = await browser.newContext({ viewport: { width: WIDTH, height: 780 }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    page.errors = [];
    page.on('dialog', (d) => d.accept());
    page.on('pageerror', (e) => page.errors.push(String(e)));
    page.on('console', (m) => m.type() === 'error' && page.errors.push(m.text()));
    return page;
}

async function look(page, name) {
    const wide = await page.evaluate(() => document.documentElement.scrollWidth);
    check(wide <= WIDTH, `${name} fits the screen (${wide}px)`);
    if (shots) {
        await page.screenshot({ path: `${shots}/member-${name.replace(/\W+/g, '-')}.png`, fullPage: true });
    }
}

async function signIn(page, login) {
    await page.goto(base + '/login');
    await page.fill('input[name="login"]', login);
    await page.fill('input[name="password"]', 'sixpocket-demo');
    await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
}

// Tomorrow, so that the check works at any hour.
async function pickTomorrow(page, table) {
    await page.goto(base + '/', { waitUntil: 'networkidle' });
    await page.locator('.olab', { hasText: table }).click();
    await page.waitForSelector('body.sheet-open');
    await page.locator('#dates button').nth(1).click();
    await page.locator('#times button').first().waitFor({ timeout: 10000 });
    await page.locator('#times button').first().click();
    await page.click('#next');
    await page.waitForSelector('#p2:not([hidden])');
}

const browser = await chromium.launch();
try {
    console.log('owner');
    const owner = await open(browser);
    await signIn(owner, 'owner@sixpocket.test');
    await owner.goto(base + '/admin/messages', { waitUntil: 'networkidle' });
    const switches = owner.getByRole('switch');
    check((await switches.count()) === 4, 'four messages to switch on');
    for (let i = 0; i < 4; i++) {
        await switches.nth(i).click();
    }
    await owner.getByRole('button', { name: 'Save', exact: true }).click();
    await owner.getByText('Saved', { exact: true }).waitFor({ timeout: 10000 });
    await owner.getByRole('button', { name: 'Send a test message' }).click();
    await owner.getByRole('dialog').locator('input[type="tel"]').fill('98765 43210');
    await owner.getByRole('dialog').getByRole('button', { name: 'Send', exact: true }).click();
    await message('booking_confirmed');
    await owner.getByText('Test message sent').waitFor({ timeout: 10000 });
    ok('the test message goes out');
    check(/Test\s*1/.test(await owner.textContent('main')), 'and is counted at once');
    await look(owner, 'messages page');

    console.log('guest');
    const guest = await open(browser);
    let before = sent.length;
    await pickTomorrow(guest, 'Snooker 1');
    check(await guest.getByText('We’ll send your booking details on WhatsApp.').isVisible(), 'the form says a message will come');
    await guest.fill('#ph', NUMBER);
    await look(guest, 'guest form');
    await guest.click('#next');
    await guest.waitForSelector('#p3:not([hidden])', { timeout: 10000 });
    const code = (await guest.textContent('#doneCode')).trim();
    ok(`booked ${code} with only a number`);
    const booked = await message('booking_confirmed', before);
    check(booked.to === '91' + NUMBER && values(booked, 'header')[0] === code, 'the message names their booking');
    check(values(booked, 'body')[0] === 'there', 'and greets someone unnamed as "Hi there"');
    await guest.goto(base + '/b/' + values(booked, 'button')[0], { waitUntil: 'networkidle' });
    check((await guest.textContent('.ticket-code')).trim() === code, 'its button opens the booking');
    check((await report({ statuses: [{ id: booked.id, status: 'read', timestamp: now(), recipient_id: booked.to, recipient_user_id: 'IN.1' }] })) === 200, 'a delivery report is taken');

    console.log('staff');
    const staff = await open(browser);
    await signIn(staff, '91234 56789');
    await staff.goto(base + '/counter', { waitUntil: 'networkidle' });
    const sheet = staff.locator('aside.sheet');
    await staff.locator('button.tb', { hasText: 'Customers' }).click();
    await sheet.locator('input[type="search"]').fill(NUMBER);
    await sheet.locator('.bk-row', { hasText: '98123 45670' }).click();
    await sheet.getByLabel('Their name').fill('Meera');
    await sheet.getByRole('button', { name: 'Make member' }).click();
    await sheet.getByRole('button', { name: 'Make member' }).waitFor({ state: 'detached', timeout: 10000 });
    ok('staff make them a member');
    await look(staff, 'counter customer');

    console.log('owner, type and credit');
    await owner.goto(base + '/admin/customers', { waitUntil: 'networkidle' });
    await owner.getByRole('link', { name: /Meera/ }).first().click();
    await owner.getByRole('button', { name: 'Type and credit' }).click();
    const dialog = owner.getByRole('dialog');
    await dialog.getByLabel('Type').selectOption('exclusive');
    await dialog.getByRole('switch').click();
    await look(owner, 'type and credit');
    await dialog.getByRole('button', { name: 'Submit' }).click();
    await owner.getByText('Can play on credit, up to ₹2,000').waitFor({ timeout: 10000 });
    check((await owner.textContent('main')).includes('Exclusive since'), 'the owner makes them exclusive, with credit');
    await look(owner, 'customer page');
    await staff.reload({ waitUntil: 'networkidle' });
    await staff.locator('button.tb', { hasText: 'Customers' }).click();
    await sheet.locator('input[type="search"]').fill(NUMBER);
    await sheet.locator('.tag-exclusive').waitFor({ timeout: 10000 });
    await look(staff, 'counter customers');

    console.log('member');
    const member = await open(browser);
    await member.goto(base + '/member/login', { waitUntil: 'networkidle' });
    await look(member, 'login');
    before = sent.length;
    await member.fill('input[name="phone"]', NUMBER);
    await Promise.all([member.waitForNavigation(), member.getByRole('button', { name: 'Send code' }).click()]);
    await look(member, 'code');
    for (let i = 0; i < 50 && !texts.length; i++) {
        await new Promise((r) => setTimeout(r, 200));
    }
    check(texts.length === 1 && texts[0].numbers === NUMBER && texts[0].key === 'k', 'the code goes by SMS, once');
    check(sent.length === before, 'and not by WhatsApp');
    await member.fill('input[name="code"]', texts[0].variables_values);
    await Promise.all([member.waitForNavigation(), member.getByRole('button', { name: 'Sign in' }).click()]);
    check(member.url().endsWith('/account'), 'the code signs them in');
    const account = await member.textContent('main');
    check(account.includes('Exclusive member') && /You owe\s*₹0\s*Nothing to pay/.test(account), 'My account shows their type and a ₹0 balance');
    check(account.includes(code), 'My account shows the booking made as a guest');

    before = sent.length;
    await pickTomorrow(member, 'Pool 1');
    check((await member.locator('#asMember').isVisible()) && !(await member.locator('#ph').isVisible()), 'nothing to type when booking');
    await look(member, 'member form');
    check((await member.textContent('#memberName')) === 'Meera', 'booking as Meera');
    await member.click('#next');
    await member.waitForSelector('#p3:not([hidden])', { timeout: 10000 });
    const second = (await member.textContent('#doneCode')).trim();
    await message('booking_confirmed', before);
    ok(`booked ${second} as a member`);

    await member.goto(base + '/account', { waitUntil: 'networkidle' });
    await look(member, 'account');
    const row = member.locator('article', { hasText: second });
    await Promise.all([member.waitForNavigation(), row.getByRole('button', { name: 'Cancel booking' }).click()]);
    check((await member.locator('article', { hasText: second }).count()) === 0, 'they cancel it in My account');
    await Promise.all([member.waitForNavigation(), member.locator('main').getByRole('button', { name: 'Sign out' }).click()]);
    await member.goto(base + '/account', { waitUntil: 'networkidle' });
    check(member.url().endsWith('/member/login'), 'signed out');

    console.log('STOP');
    before = sent.length;
    await report({ messages: [{ from: '91' + NUMBER, id: 'wamid.stop', timestamp: now(), type: 'text', text: { body: 'Stop' } }] });
    check((await message('text', before)).text.body.startsWith("You won't get booking messages"), 'STOP is answered');
    await owner.goto(base + '/admin/bookings', { waitUntil: 'networkidle' });
    await owner.getByText(code).first().click();
    await owner.getByText('WhatsApp messages').waitFor({ timeout: 10000 });
    const page = await owner.textContent('main');
    check(/Booked\s*·[^·]+· Read/.test(page), 'the booking’s page says its message was read');
    await look(owner, 'booking page');

    for (const [who, p] of Object.entries({ owner, guest, staff, member })) {
        check(p.errors.length === 0, `no console errors as ${who}` + (p.errors.length ? ': ' + p.errors.join(' | ') : ''));
    }
} catch (e) {
    fail(String(e).split('\n').slice(0, 4).join(' '));
} finally {
    await browser.close();
    whatsapp.close();
}

console.log(failures.length ? `${failures.length} failed` : 'all ok');
process.exit(failures.length ? 1 : 0);
