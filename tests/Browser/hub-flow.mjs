// The club PC and the website together, in a real browser, with the PC's
// internet cut and restored. See "Club PC" in the README for the setup:
//
//   SITE_DB=/abs/site.sqlite PC_DB=/abs/hub.sqlite \
//     node tests/Browser/hub-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
//
// SITE_DB and PC_DB are the two servers' SQLite files. The script runs the
// pairing command against the website's, and runs the PC's sync loop itself
// (php artisan sixpocket:sync --loop in hub mode), so it can stop the loop to
// cut the PC off and start it again. Don't run another sync loop meanwhile.
//
// It pairs the PC, starts a walk-in on Pool 1 and waits for the website's map
// to show it; books Pool 2 tomorrow on the website and waits for the PC to stop
// offering that time; cuts the PC off and checks the offline banner, then the
// website's pause of today (and only today); reconnects and checks "Back
// online." and that today reopens. It prints each step and exits non-zero on
// any failure. The club must be open while it runs (the pause needs it).

import { createRequire } from 'node:module';
import { execFileSync, spawn } from 'node:child_process';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const site = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const pc = (process.argv[3] || 'http://127.0.0.1:8001').replace(/\/$/, '');
const { SITE_DB, PC_DB } = process.env;
if (!SITE_DB || !PC_DB) {
    console.error('Set SITE_DB and PC_DB to the absolute paths of the two servers\' SQLite files.');
    process.exit(2);
}

const STAFF = { login: '91234 56789', password: 'sixpocket-demo' };
const siteEnv = { ...process.env, SIXPOCKET_MODE: 'cloud', DB_CONNECTION: 'sqlite', DB_DATABASE: SITE_DB };
const pcEnv = { ...process.env, SIXPOCKET_MODE: 'hub', DB_CONNECTION: 'sqlite', DB_DATABASE: PC_DB, SIXPOCKET_WEBSITE: site };

const failures = [];
const ok = (msg) => console.log('  ok   ' + msg);
const fail = (msg) => {
    failures.push(msg);
    console.log('  FAIL ' + msg);
};
const step = (msg) => console.log('\n' + msg);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const secs = (since) => ((Date.now() - since) / 1000).toFixed(1) + ' s';

/** Polls check() until it returns a truthy value or the time runs out. */
async function within(ms, check, every = 1000) {
    const until = Date.now() + ms;
    for (;;) {
        const value = await check();
        if (value) {
            return value;
        }
        if (Date.now() >= until) {
            return null;
        }
        await sleep(every);
    }
}

async function json(path) {
    const res = await fetch(site + path, { headers: { Accept: 'application/json' } });
    return res.json();
}

// The PC's sync loop, owned by this script.
let sync = null;
function startSync() {
    sync = spawn('php', ['artisan', 'sixpocket:sync', '--loop'], { env: pcEnv, stdio: ['ignore', 'ignore', 'pipe'] });
    sync.stderr.on('data', (d) => process.stderr.write('  [sync] ' + d));
}
function stopSync() {
    if (sync && sync.exitCode === null) {
        sync.kill('SIGTERM');
    }
    sync = null;
}
process.on('exit', stopSync);

async function page(browser, viewport) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: 1 });
    const p = await context.newPage();
    await p.addInitScript(() => localStorage.setItem('sixpocket.counter.view', 'cards')); // the map has its own check: floor-flow
    p.errors = [];
    p.on('pageerror', (e) => p.errors.push(String(e)));
    p.on('console', (m) => m.type() === 'error' && p.errors.push(m.text()));
    return p;
}

const card = (p, name) => p.locator('article.card', { has: p.locator('h2.card-name', { hasText: new RegExp(`^${name}$`) }) });

/** The start times the PC's phone-booking sheet offers for a table on a day. */
async function pcTimes(p, table, day) {
    await card(p, table).locator(`button[aria-label="Phone booking for ${table}"]`).click();
    const sheet = p.locator('.sheet', { hasText: 'Start time' });
    await sheet.waitFor();
    await sheet.locator('.seg-btn', { hasText: new RegExp(`^${day}$`) }).click();
    await p.waitForFunction((d) => {
        const b = [...document.querySelectorAll('.sheet .seg-btn')].find((x) => x.textContent.trim() === d);
        return b && b.getAttribute('aria-pressed') === 'true';
    }, day);
    await p.waitForTimeout(300);
    const times = await sheet.locator('.times .seg-btn').allTextContents();
    await p.locator('.sheet button.x[aria-label="Close"]').click();
    await p.waitForTimeout(300);
    return times.map((t) => t.trim());
}

async function main() {
    const browser = await chromium.launch();
    try {
        const counter = await page(browser, { width: 1280, height: 860 });
        const phone = await page(browser, { width: 390, height: 844 });

        step('0. The website');
        await phone.goto(site + '/book', { waitUntil: 'networkidle' });
        const data = await phone.evaluate(() => JSON.parse(document.getElementById('sp-data').textContent));
        const stations = (function find(o) {
            if (Array.isArray(o) && o.length && o[0] && o[0].name && o[0].id) return o;
            if (o && typeof o === 'object') for (const v of Object.values(o)) { const f = find(v); if (f) return f; }
            return null;
        })(data);
        const id = (name) => stations.find((s) => s.name === name).id;
        ok(`tables ${stations.map((s) => s.name).join(', ')}`);

        step('1. Pair the PC');
        const out = execFileSync('php', ['artisan', 'sixpocket:hub-pair', 'six-pocket', '--force'], { env: siteEnv }).toString();
        const code = (out.match(/Pairing code: (\S+)/) || [])[1];
        code ? ok(`pairing code ${code}`) : fail(`no pairing code in: ${out}`);
        await counter.goto(pc + '/', { waitUntil: 'networkidle' });
        new URL(counter.url()).pathname === '/setup' ? ok('the PC opens on the setup page') : fail(`the PC opened ${counter.url()}`);
        await counter.fill('#website', site);
        await counter.fill('#code', code ?? '');
        await counter.click('button[type="submit"]');
        await counter.waitForURL((u) => u.pathname === '/login', { timeout: 60000 });
        ok('paired; the PC asks for a sign-in');
        startSync();

        step('2. Walk-in on Pool 1');
        await counter.fill('#login', STAFF.login);
        await counter.fill('#password', STAFF.password);
        await counter.click('button[type="submit"]');
        await counter.waitForURL((u) => u.pathname === '/counter');
        await card(counter, 'Pool 1').locator('button.btn-go', { hasText: 'Start' }).click();
        await counter.locator('.sheet button.kind', { hasText: 'Non-members' }).click();
        await card(counter, 'Pool 1').locator('.card-timer').waitFor({ timeout: 10000 });
        const started = Date.now();
        ok('Pool 1 is playing on the PC');

        step('3. The website sees it');
        const pool1 = id('Pool 1');
        const seen = await within(10000, async () => (await json('/api/live')).stations.find((s) => s.id === pool1)?.state === 'in_use');
        seen ? ok(`Pool 1 in use on the website's map after ${secs(started)}`) : fail('Pool 1 not in use on the website after 10 s');

        step('4. Online booking for Pool 2 tomorrow');
        const before = await pcTimes(counter, 'Pool 2', 'Tomorrow');
        await phone.goto(site + '/book', { waitUntil: 'networkidle' });
        await phone.locator('.olab', { hasText: 'Pool 2' }).click();
        await phone.waitForSelector('body.sheet-open');
        const [today, tomorrow] = await phone.$$eval('#dates button', (bs) => bs.map((b) => b.dataset.d));
        await phone.locator('#dates button').nth(1).click();
        await phone.waitForFunction(() => document.querySelector('#dates button:nth-child(2)')?.getAttribute('aria-pressed') === 'true');
        await phone.waitForSelector('#times button, #times .none', { timeout: 10000 });
        const pick = phone.locator('#times button').first();
        const at = (await pick.getAttribute('data-at')) ?? '';
        const label = new Date(at.replace(' ', 'T')).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
        before.includes(label) ? ok(`the PC offered ${label} tomorrow before the booking`) : fail(`the PC didn't offer ${label} before the booking (${before.join(', ')})`);
        await pick.click();
        await phone.click('#next');
        await phone.waitForSelector('#p2:not([hidden])');
        await phone.fill('#nm', 'Hub Flow');
        await phone.fill('#ph', '9' + String(Math.floor(Math.random() * 1e9)).padStart(9, '0'));
        await phone.click('#pocket');
        await phone.waitForSelector('#p3:not([hidden])', { timeout: 10000 });
        const booking = (await phone.textContent('#doneCode')).trim();
        const booked = Date.now();
        ok(`booked ${booking} at ${at}`);
        const gone = await within(10000, async () => !(await pcTimes(counter, 'Pool 2', 'Tomorrow')).includes(label), 500);
        gone ? ok(`the PC stopped offering ${label} tomorrow after ${secs(booked)}`) : fail(`the PC still offers ${label} tomorrow after 10 s`);
        await counter.click('button.tb:has-text("Bookings")');
        const list = await counter.locator('.sheet').textContent();
        !list.includes(booking) ? ok("tomorrow's booking isn't in today's list") : fail(`${booking} is in today's list`);
        await counter.locator('.sheet button.x[aria-label="Close"]').click();

        step('5. Cut the PC off');
        stopSync();
        const cut = Date.now();
        const banner = await within(20000, async () => (await counter.locator('.ctr-banner').allTextContents()).some((t) => t.includes('No internet since')));
        banner ? ok(`offline banner after ${secs(cut)}`) : fail('no offline banner within 20 s');
        (await counter.locator('.ctr-link').textContent()).includes('Offline') ? ok('the dot says Offline') : fail('the dot doesn\'t say Offline');

        step('6. The website pauses today, and only today');
        await sleep(Math.max(0, 65000 - (Date.now() - cut)));
        const day = today;
        const paused = await json(`/api/availability?game=snooker&station=any&date=${day}`);
        paused.paused === true ? ok(`today is paused: "${paused.message}"`) : fail(`today isn't paused: ${JSON.stringify(paused).slice(0, 200)}`);
        const later = await json(`/api/availability?game=snooker&station=any&date=${tomorrow}`);
        later.paused === false && later.times.length ? ok(`tomorrow still has ${later.times.length} times`) : fail(`tomorrow: ${JSON.stringify(later).slice(0, 200)}`);
        (await json('/api/live')).paused === true ? ok('the live map is paused') : fail('the live map isn\'t paused');

        step('7. Reconnect');
        startSync();
        const back = Date.now();
        const clear = await within(20000, async () => (await counter.locator('.ctr-banner').allTextContents()).every((t) => !t.includes('No internet')));
        clear ? ok(`banner gone after ${secs(back)}`) : fail('the offline banner is still there after 20 s');
        const toast = await within(20000, async () => (await counter.locator('.toast').allTextContents()).some((t) => t.includes('Back online.')), 250);
        toast ? ok('"Back online." shown') : fail('no "Back online." toast');
        const reopened = await within(20000, async () => {
            const a = await json(`/api/availability?game=snooker&station=any&date=${day}`);
            return a.paused === false && a.times.length > 0;
        });
        reopened ? ok(`today reopened on the website after ${secs(back)}`) : fail('today is still paused on the website after 20 s');

        for (const [name, p] of [['PC', counter], ['website', phone]]) {
            p.errors.length ? fail(`console errors on the ${name}: ${p.errors.join(' | ')}`) : ok(`no console errors on the ${name}`);
        }
    } finally {
        stopSync();
        await browser.close();
    }
}

main()
    .catch((e) => fail(e.stack || String(e)))
    .finally(() => {
        console.log(failures.length ? `\n${failures.length} failed` : '\nall ok');
        process.exit(failures.length ? 1 : 0);
    });
