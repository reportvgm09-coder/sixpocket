// Lights and TVs on the club PC, in a real browser, with two stand-in relay
// boards that answer as Tasmota does. See "Lights and TVs" in the README:
//
//   SITE_DB=/abs/site.sqlite PC_DB=/abs/hub.sqlite \
//     node tests/Browser/lights-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
//
// Both databases must be fresh. This starts the lights process itself, sent
// through a proxy that plays 192.168.1.50 and .51, so no real network is used.
// SHOTS=dir keeps screenshots.

import { createRequire } from 'node:module';
import { execFileSync, spawn } from 'node:child_process';
import { createServer } from 'node:http';
import { mkdirSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const site = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const pc = (process.argv[3] || 'http://127.0.0.1:8001').replace(/\/$/, '');
const { SITE_DB, PC_DB, SHOTS } = process.env;
if (!SITE_DB || !PC_DB) {
    console.error("Set SITE_DB and PC_DB to the absolute paths of the website's and the PC's SQLite files.");
    process.exit(2);
}
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

const failures = [];
const check = (pass, msg) => {
    if (!pass) failures.push(msg);
    console.log(`  ${pass ? 'ok  ' : 'FAIL'} ${msg}`);
};

const TABLES = '192.168.1.50';
const TVS = '192.168.1.51';
const PASSWORD = 'open sesame&1';
const boards = { [TABLES]: { on: {}, sent: [] }, [TVS]: { on: {}, sent: [] } };
const network = createServer((req, res) => {
    const url = new URL(req.url);
    const board = boards[url.hostname];
    // A board without power: nothing answers.
    if (!board || board.dead) return void setTimeout(() => req.socket.destroy(), 1000);
    const q = url.searchParams;
    const answer = (body) => res.setHeader('Content-Type', 'application/json') && res.end(JSON.stringify(body));
    if (q.get('user') !== 'admin' || q.get('password') !== PASSWORD) return answer({ WARNING: 'Need user=<username>&password=<password>' });
    const state = (r) => (board.on[r] ? 'ON' : 'OFF');
    const power = q.get('cmnd').match(/^Power([1-4]) (ON|OFF)$/);
    if (power) {
        board.on[power[1]] = power[2] === 'ON';
        board.sent.push(`${power[1]} ${power[2]}`);
        return answer({ [`POWER${power[1]}`]: state(power[1]) });
    }
    if (q.get('cmnd') === 'State') return answer({ Uptime: '0T00:10:00', POWER1: state(1), POWER2: state(2), POWER3: state(3), POWER4: state(4) });
    answer({ Command: 'Unknown' });
});

let lights;
async function main() {
    await new Promise((r) => network.listen(4556, '127.0.0.1', r));
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width: 1366, height: 768 } });
        const p = await context.newPage();
        await p.addInitScript(() => localStorage.setItem('sixpocket.counter.view', 'cards')); // the map has its own check: floor-flow
        const errors = [];
        p.on('pageerror', (e) => errors.push(String(e)));
        p.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
        p.on('dialog', (d) => d.accept());
        const shot = async (name) => SHOTS && p.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true });
        const sheet = p.locator('.sheet');
        const card = (name) => p.locator('article.card', { has: p.getByRole('heading', { name, exact: true }) });
        const until = async (test, ms = 10000) => {
            const end = Date.now() + ms;
            while (!(await test()) && Date.now() < end) await p.waitForTimeout(50);
            return test();
        };
        const lit = (board, relay, on, ms = 2500) => until(() => Boolean(boards[board].on[relay]) === on, ms);
        const start = async (name) => {
            await card(name).getByRole('button', { name: 'Start', exact: true }).click();
            await sheet.locator('button.kind', { hasText: 'Non-members' }).click();
            await card(name).getByText('Playing').or(card(name).getByText('1 player')).first().waitFor({ timeout: 10000 });
        };

        const env = { ...process.env, SIXPOCKET_MODE: 'cloud', DB_CONNECTION: 'sqlite', DB_DATABASE: SITE_DB };
        const out = execFileSync('php', ['artisan', 'sixpocket:hub-pair', 'six-pocket', '--force'], { env }).toString();
        await p.goto(pc + '/', { waitUntil: 'networkidle' });
        await p.fill('#website', site);
        await p.fill('#code', (out.match(/Pairing code: (\S+)/) || [])[1] ?? '');
        await p.click('button[type="submit"]');
        await p.waitForURL((u) => u.pathname === '/login', { timeout: 60000 });
        await p.fill('#login', process.env.OWNER || '98765 43210');
        await p.fill('#password', 'sixpocket-demo');
        await p.click('button[type="submit"]');
        await p.waitForURL((u) => u.pathname === '/counter');
        const proxy = 'http://127.0.0.1:4556';
        lights = spawn('php', ['artisan', 'sixpocket:lights', '--loop'], {
            stdio: 'inherit',
            env: { ...process.env, SIXPOCKET_MODE: 'hub', DB_CONNECTION: 'sqlite', DB_DATABASE: PC_DB, HTTP_PROXY: proxy, http_proxy: proxy, NO_PROXY: '', no_proxy: '' },
        });
        check(true, 'paired, owner signed in, lights process running');

        console.log('\n1. Set up two boards');
        await p.locator('button.tb', { hasText: 'Lights' }).click();
        const addBoard = async (name, address, password) => {
            await sheet.getByLabel('Name').fill(name);
            await sheet.getByLabel("Address on the club's network").fill(address);
            await sheet.getByLabel("Board's password").fill(password);
            await sheet.getByRole('button', { name: 'Add board' }).click();
            await sheet.locator('.lt-board', { hasText: name }).waitFor();
        };
        await addBoard('Tables board', TABLES, 'wrong');
        check(await until(() => sheet.getByText('Wrong password.').isVisible(), 12000), 'a wrong password is said on the sheet');
        await sheet.locator('.lt-board', { hasText: 'Tables board' }).getByRole('button', { name: 'Edit' }).click();
        await until(async () => (await sheet.getByLabel('Name').inputValue()) === 'Tables board');
        await sheet.getByLabel("Board's password").fill(PASSWORD);
        await sheet.getByRole('button', { name: 'Save changes' }).click();
        await sheet.getByRole('button', { name: 'Add board' }).waitFor();
        await addBoard('TV board', TVS, PASSWORD);
        for (const [station, label] of [['Snooker 1', 'Tables board · 1'], ['Pool 2', 'Tables board · 2'], ['Snooker 2', 'Tables board · 3'], ['Pool 1', 'Tables board · 4'], ['PS5 1', 'TV board · 1'], ['PS5 2', 'TV board · 3']]) {
            await sheet.getByLabel(`Relay for ${station}`).selectOption({ label });
            await until(() => sheet.getByRole('button', { name: `Test ${station}`, exact: true }).isEnabled());
        }
        check(await until(async () => (await sheet.getByText('Answering').count()) === 2, 12000), 'both boards answer');
        check(!(await p.content()).includes('sesame'), 'the password is nowhere on the page');
        await shot('1-setup');
        await sheet.getByRole('button', { name: 'Test Pool 2', exact: true }).click();
        check(await lit(TABLES, 2, true, 3500), 'Test lights Pool 2');
        check(await lit(TABLES, 2, false, 6000), 'and it goes off again');
        await sheet.locator('button.x').click();

        console.log('\n2. Lights follow the clock');
        await start('Snooker 1');
        check(await lit(TABLES, 1, true), 'Start lights Snooker 1 within about 2 seconds');
        await start('PS5 1');
        check(await lit(TVS, 1, true), 'Start turns on the PS5 1 TV');
        check(await until(() => card('PS5 1').getByText('TV on', { exact: true }).isVisible(), 8000), 'its card says TV on');
        await card('Snooker 1').getByRole('button', { name: 'More for Snooker 1' }).click();
        await sheet.getByRole('button', { name: /Snooker 2/ }).first().click();
        check((await lit(TABLES, 3, true)) && (await lit(TABLES, 1, false)), 'a move takes the light to Snooker 2');
        if (await sheet.count()) await sheet.locator('button.x').click();

        console.log('\n3. Light on by hand');
        await card('Pool 1').getByRole('button', { name: 'Light on, Pool 1' }).click();
        check(await lit(TABLES, 4, true), 'Pool 1 is lit by hand');
        check(await until(() => card('Pool 1').getByText('Light on by hand').isVisible()), 'its card says until when');
        await shot('2-floor');
        await p.setViewportSize({ width: 390, height: 844 });
        await shot('3-phone-width');
        check(await p.evaluate(() => document.documentElement.scrollWidth <= 390), 'nothing sticks out at phone width');
        await p.setViewportSize({ width: 1366, height: 768 });
        await card('Pool 1').getByRole('button', { name: 'Light off, Pool 1' }).click();
        check(await lit(TABLES, 4, false), 'and off again');

        console.log('\n4. A board loses power');
        boards[TABLES].dead = true;
        check(await until(() => card('Snooker 2').getByText("Light isn't answering").isVisible(), 40000), 'the counter warns');
        await shot('4-warning');
        await start('PS5 2');
        check(await lit(TVS, 3, true, 4000), 'the TV board still follows');
        await card('Snooker 2').getByRole('button', { name: /Stop/ }).click();
        await sheet.getByRole('button', { name: /^Stop/ }).first().click();
        check(await until(() => card('Snooker 2').getByText('Free').isVisible()), 'the clock can still be stopped');
        await sheet.locator('button.x').click();
        boards[TABLES].dead = false;
        check(await lit(TABLES, 3, false, 15000), 'when power returns, Snooker 2 is put right');
        check(await until(async () => !(await p.getByText("isn't answering").count()), 15000), 'and the warning goes');
        check(!boards[TVS].sent.some((c) => /^[24]/.test(c)), "the TV board's empty relays were never touched");
        check(errors.length === 0, 'no console errors ' + errors.join(' | '));
    } finally {
        lights?.kill();
        await browser.close();
        network.close();
    }
}

main()
    .catch((e) => failures.push(String(e.stack || e)) && console.log(e))
    .finally(() => {
        console.log(failures.length ? `\n${failures.length} failed` : '\nall ok');
        process.exit(failures.length ? 1 : 0);
    });
