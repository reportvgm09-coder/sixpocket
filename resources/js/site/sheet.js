// The booking sheet: pick a time, your details, booked. It slides up over
// the homepage (a side panel on desktop) and never reloads the page.

import { mount, place, reduce } from './actors.js';
import { ApiError, getTimes, postBooking } from './api.js';
import { DOT, KIND, bayHTML, escape, tableHTML } from './map.js';
import { createPot } from './pot.js';

const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

const GAME = { snooker: 'Snooker', pool: 'Pool', ps5: 'PS5' };
const POT_MS = 550; // long enough to see the ball drop
const NOTHING_FREE = "No free times left on this day. Try another day, or pick 'Any'.";
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** Paise as rupees, grouped the Indian way. */
export function money(paise) {
    const whole = paise % 100 === 0;
    return '₹' + new Intl.NumberFormat('en-IN', { minimumFractionDigits: whole ? 0 : 2, maximumFractionDigits: 2 }).format(paise / 100);
}

function clock(minutes) {
    const m = ((minutes % 1440) + 1440) % 1440;
    const h = Math.floor(m / 60);
    return { t: `${h % 12 || 12}:${String(m % 60).padStart(2, '0')}`, ap: h < 12 ? 'AM' : 'PM' };
}

/** "9:00–11:00 PM", or "11:30 PM–12:30 AM", as on the booking page. */
export function timeRange(at, minutes) {
    const [h, m] = at.slice(11).split(':').map(Number);
    const a = clock(h * 60 + m);
    const b = clock(h * 60 + m + minutes);
    return a.ap === b.ap ? `${a.t}–${b.t} ${b.ap}` : `${a.t} ${a.ap}–${b.t} ${b.ap}`;
}

export function duration(minutes) {
    const h = Math.floor(minutes / 60);
    return `${h || ''}${minutes % 60 === 30 ? '½' : ''} hr`;
}

/** "Fri 11 Dec" for the calendar day of a start time. */
function dayOf(at) {
    const d = new Date(at.slice(0, 10) + 'T12:00');
    return `${DAYS[d.getDay()]} ${d.getDate()} ${MONTHS[d.getMonth()]}`;
}

const stamp = (at) => Date.parse(at.replace(' ', 'T') + ':00');

function newToken() {
    if (crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
}

/** 98765 43210, from whatever was typed or pasted (+91, a leading 0, spaces). */
export function formatPhone(value) {
    let d = value.replace(/\D/g, '');
    if (d.length > 10 && d.startsWith('91')) {
        d = d.slice(2);
    } else if (d.length > 10 && d.startsWith('0')) {
        d = d.slice(1);
    }
    d = d.slice(0, 10);
    return d.length > 5 ? d.slice(0, 5) + ' ' + d.slice(5) : d;
}

export function createSheet({ data, stateOf, onSelect, onChange }) {
    const sheet = $('#sheet');
    const scroller = $('#shScroll');
    const heroSt = $('#heroSt');
    const heroT = $('#heroT');
    const heroOvl = $('#heroOvl');
    const next = $('#next');
    const pot = createPot($('#pot'), submit);
    const page = [$('.shell'), $('#book')];
    const stations = data.stations.filter((s) => s.active);
    const contact = data.contact || {};
    const heroActors = [];

    const st = {
        open: false,
        step: 1,
        game: stations[0]?.game,
        station: 'any',
        mode: 'single',
        date: data.dates[0]?.date,
        at: null,
        minutes: data.durations[0],
        times: [],
        loaded: false,
        message: null,
        notice: null,
        error: null,
        fields: {},
        token: null,
        sending: false,
        booking: null,
    };
    let seq = 0;
    let heroKey = '';
    let shownStep = 0;
    let opener = null;

    const forGame = (game) => stations.filter((s) => s.game === game);
    const station = () => stations.find((s) => s.id === st.station);
    const unit = (game) => (game === 'ps5' ? 'Console' : 'Table');
    const slot = () => st.times.find((t) => t.at === st.at);
    const dateOf = (date) => data.dates.find((d) => d.date === date);
    const rate = () => {
        const r = data.rates[st.game];
        return typeof r === 'object' ? r[st.mode] : r;
    };
    const price = () => Math.round((rate() * st.minutes) / 60);
    const pickStation = (game) => forGame(game).find((s) => stateOf(s.id).state === 'free')?.id ?? 'any';

    function clampMinutes() {
        const max = slot()?.max_minutes ?? Infinity;
        if (st.minutes > max) {
            st.minutes = [...data.durations].reverse().find((d) => d <= max) ?? data.durations[0];
        }
    }

    async function loadTimes() {
        const mine = ++seq;
        st.loaded = false;
        render();
        try {
            const res = await getTimes(data.endpoints.availability, { game: st.game, station: String(st.station), date: st.date });
            if (mine !== seq) {
                return;
            }
            st.times = res.times;
            st.message = res.message;
            st.paused = !!res.paused;
        } catch (e) {
            if (mine !== seq) {
                return;
            }
            st.times = [];
            st.message = e.message;
            st.paused = false;
        }
        st.loaded = true;
        if (!slot()) {
            st.at = st.times[0]?.at ?? null;
        }
        clampMinutes();
        render();
    }

    /* ---- rendering ---- */

    function recapRows(rows, total) {
        return rows.map(([a, b]) => `<div><span>${escape(a)}</span><b>${escape(b)}</b></div>`).join('')
            + `<div class="tot"><span>Pay at the club</span><b>${escape(total)}</b></div>`;
    }

    function whenLabel() {
        if (st.at) {
            const day = dayOf(st.at);
            const d = dateOf(st.date);
            return d && d.label === day && (d.top === 'Today' || d.top === 'Tomorrow') ? `${d.top}, ${day}` : day;
        }
        return dateOf(st.date)?.label ?? '';
    }

    function renderPick() {
        $$('#game button').forEach((b) => {
            b.classList.toggle('on', b.dataset.g === st.game);
            b.setAttribute('aria-pressed', b.dataset.g === st.game);
        });
        $('#playersWrap').hidden = st.game !== 'ps5';
        $$('#players button').forEach((b) => {
            b.classList.toggle('on', b.dataset.m === st.mode);
            b.setAttribute('aria-pressed', b.dataset.m === st.mode);
        });
        $('#tables').innerHTML = forGame(st.game)
            .map((s) => {
                const state = stateOf(s.id).state;
                const on = st.station === s.id;
                return `<button type="button" data-t="${s.id}" class="${on ? 'on' : ''}" aria-pressed="${on}"${state === 'off' ? ' disabled' : ''}><i class="dot ${DOT[state]}"></i>${unit(s.game)} ${s.number}</button>`;
            })
            .join('') + `<button type="button" data-t="any" class="${st.station === 'any' ? 'on' : ''}" aria-pressed="${st.station === 'any'}">Any</button>`;
        $('#dates').innerHTML = data.dates
            .map((d) => `<button type="button" data-d="${d.date}" class="${[d.date === st.date && 'on', d.paused && 'paused'].filter(Boolean).join(' ')}" aria-pressed="${d.date === st.date}">${escape(d.top)}<b>${d.paused ? 'Call to book' : `${escape(d.day)} ${escape(d.month)}`}</b></button>`)
            .join('');

        const notice = $('#notice');
        notice.hidden = !st.notice;
        notice.textContent = st.notice ?? '';

        let html;
        if (!st.loaded) {
            html = '<p class="wait">Finding free times…</p>';
        } else if (st.paused) {
            // the website can't see the floor today: send them to the club
            const links = [contact.phone && `<a class="btn btn-ghost" href="tel:${escape(contact.phone)}">Call</a>`, contact.whatsapp && `<a class="btn btn-wa" href="https://wa.me/${escape(contact.whatsapp)}" target="_blank" rel="noopener">WhatsApp</a>`].filter(Boolean).join('');
            html = `<div class="none paused"><p>${escape(st.message)}</p>${links ? `<div class="calls">${links}</div>` : ''}</div>`;
        } else if (!st.times.length) {
            html = `<p class="none">${escape(st.message || NOTHING_FREE)}</p>`;
        } else {
            const from = st.at ? stamp(st.at) : 0;
            const to = from + st.minutes * 60000;
            let midnight = false;
            html = st.times
                .map((t) => {
                    const [hm, ap] = t.label.split(' ');
                    const head = t.after_midnight && !midnight ? ((midnight = true), '<p class="sub">After midnight</p>') : '';
                    const x = stamp(t.at);
                    const cls = t.at === st.at ? 'on' : st.at && x > from && x < to ? 'in' : '';
                    return `${head}<button type="button" data-at="${t.at}" class="${cls}" aria-pressed="${t.at === st.at}">${hm}<small>${ap}</small></button>`;
                })
                .join('');
        }
        // while the times load, their box keeps its height: the form must not jump under the finger
        const times = $('#times');
        times.style.minHeight = st.loaded ? '' : `${times.offsetHeight}px`;
        times.innerHTML = html;
        $('#takenNote').textContent = st.loaded && st.times.length ? `${st.times.length} free` : '';

        const max = slot()?.max_minutes ?? 0;
        $$('#durs button').forEach((b) => {
            const m = +b.dataset.m;
            b.classList.toggle('on', m === st.minutes);
            b.setAttribute('aria-pressed', m === st.minutes);
            b.disabled = !st.at || m > max;
        });
    }

    function renderDetails() {
        const s = station();
        $('#recap').innerHTML = recapRows(
            [
                ['Game', GAME[st.game] + (st.game === 'ps5' ? ` · ${st.mode}` : '')],
                [unit(st.game), s ? `${unit(s.game)} ${s.number}` : `Any free ${unit(st.game).toLowerCase()}`],
                ['When', whenLabel()],
                ['Time', st.at ? `${timeRange(st.at, st.minutes)} (${duration(st.minutes)})` : ''],
            ],
            money(price()),
        );
        $('#asMember').hidden = !data.member;
        $('#memberName').textContent = data.member ?? '';
        for (const [field, id] of [['name', '#fName'], ['phone', '#fPhone']]) {
            const el = $(id);
            el.hidden = !!data.member;
            el.classList.toggle('bad', !!st.fields[field]);
            el.querySelector('.err').hidden = !st.fields[field];
            el.querySelector('.err').textContent = st.fields[field] ?? '';
            el.querySelector('input').setAttribute('aria-invalid', !!st.fields[field]);
        }
        const err = $('#bookErr');
        err.hidden = !st.error;
        if (st.error) {
            const links = st.error.contact
                ? [contact.phone && `<a href="tel:${escape(contact.phone)}">Call us</a>`, contact.whatsapp && `<a href="https://wa.me/${escape(contact.whatsapp)}" target="_blank" rel="noopener">WhatsApp us</a>`].filter(Boolean).join(' · ')
                : '';
            err.innerHTML = `<span>${escape(st.error.message)}${links ? ` ${links}` : ''}</span>`;
        }
    }

    function renderDone() {
        const b = st.booking;
        if (!b) {
            return;
        }
        $('#doneCode').textContent = b.code;
        $('#recap2').innerHTML = recapRows(
            [
                [b.game === 'ps5' ? 'Console' : 'Table', b.station + (b.players ? ` · ${b.players}` : '')],
                ['When', b.date],
                ['Time', `${b.time} (${b.duration})`],
            ],
            b.price,
        );
        $('#held').innerHTML = `Your table is held for ${data.grace} minutes after the start time.`
            + (contact.whatsapp ? ` Running late? <a href="https://wa.me/${escape(contact.whatsapp)}" target="_blank" rel="noopener">Message us on WhatsApp</a>.` : '');
        $('#share').href = 'https://wa.me/?text=' + encodeURIComponent(b.whatsapp_text);
        $('#dirs').hidden = !b.maps_url;
        $('#dirs').href = b.maps_url || '#';
        $('#dirs').parentElement.classList.toggle('one', !b.maps_url);
        $('#cal').href = b.ics_url;
        $('#mine').href = b.url;
    }

    function renderHero() {
        const s = station() ?? forGame(st.game)[0];
        if (!s) {
            return;
        }
        const state = stateOf(s.id);
        const live = st.station !== 'any' && state.state === 'in_use';
        const mine = st.step === 3;
        const key = [s.id, st.station, live, mine].join('|');
        if (key !== heroKey) {
            heroKey = key;
            const kind = KIND[s.game];
            let w;
            let h;
            let inner;
            let cls;
            let ppc;
            let dx = 0;
            if (kind === 'ps') {
                ppc = 0.56;
                w = Math.round(330 * ppc);
                h = Math.round(232 * ppc);
                cls = 'st ps';
                inner = bayHTML(heroSt, { w, h, ppc, play: live, hero: true });
            } else {
                ppc = kind === 'snk' ? 0.6 : 0.7;
                w = Math.round((kind === 'snk' ? 380 : 260) * ppc);
                h = Math.round((kind === 'snk' ? 200 : 150) * ppc);
                cls = 'st tbl ' + (kind === 'snk' ? 'snk' : 'pool h');
                inner = tableHTML(heroSt, kind, { w, h, hgt: Math.round((kind === 'snk' ? 85 : 80) * ppc), ppc, horiz: true, play: live, hero: true });
                if (live) {
                    dx = Math.round(w * 0.1);
                }
            }
            heroSt.className = cls + (live || mine ? ' lit' : '') + (mine && !live ? ' flick' : '');
            Object.assign(heroSt.style, { width: w + 'px', height: h + 'px', left: -w / 2 + dx + 'px', top: -h / 2 + (kind === 'ps' ? 8 : 0) + 'px' });
            heroSt.innerHTML = inner;
            heroOvl.innerHTML = '';
            heroActors.length = 0;
            if (live) {
                mount(heroSt, heroOvl, heroActors, { kind: kind === 'ps' ? 'sitBack' : 'shot', ppc, tl: kind === 'ps' ? 'sit' : 'shot' });
            }
        }
        const on = s.game === 'ps5' ? 'Screen on' : 'Lights on';
        const off = s.game === 'ps5' ? 'Screen off' : 'Lights off';
        const lower = (text) => text.charAt(0).toLowerCase() + text.slice(1);
        let cap;
        if (mine) {
            cap = `<i class="dot free"></i>${on} for you · ${escape(st.booking?.date ?? '')} ${escape(st.booking?.time ?? '')}`;
        } else if (live) {
            cap = `<i class="dot busy"></i>${on} · ${state.note.startsWith('Free at ') ? 'in use till ' + escape(state.note.slice(8)) : 'in use'}`;
        } else if (st.station === 'any' ? forGame(st.game).some((x) => stateOf(x.id).state === 'unknown') : state.state === 'unknown') {
            // the website can't see the floor: don't guess whether it's lit
            cap = '<i class="dot off"></i>Live view paused · call to check';
        } else if (st.station === 'any') {
            cap = `<i class="dot free"></i>${off} · we'll give you a free one`;
        } else if (state.state === 'off') {
            cap = '<i class="dot off"></i>Not available right now';
        } else {
            cap = `<i class="dot ${DOT[state.state]}"></i>${off} · ${state.note === 'Free now' ? 'free right now' : escape(lower(state.note))}`;
        }
        $('#heroCap').innerHTML = cap;
    }

    function render() {
        const s = station();
        $('#shTitle').textContent = `${GAME[st.game]} · ${s ? `${unit(s.game)} ${s.number}` : 'any'}`;
        $('#shK').textContent = ['Step 1 of 2 · Pick a time', 'Step 2 of 2 · Your details', 'Confirmed'][st.step - 1];
        ['#p1', '#p2', '#p3'].forEach((id, i) => ($(id).hidden = st.step !== i + 1));
        $$('.steps i').forEach((el, i) => el.classList.toggle('on', st.step >= i + 1));
        if (st.step !== shownStep) {
            shownStep = st.step;
            scroller.scrollTop = 0;
        }

        if (st.step === 1) {
            renderPick();
        } else if (st.step === 2) {
            renderDetails();
        } else {
            renderDone();
        }
        renderHero();

        $('#sumP').textContent = money(price());
        $('#sumT').textContent = !st.loaded ? 'Finding free times…' : !st.at ? 'No free times' : `${dateOf(st.date)?.top ?? ''} · ${timeRange(st.at, st.minutes)}`;
        $('#shFoot .sum').hidden = st.step !== 1; // the details step sums it up itself
        next.textContent = st.step === 1 ? 'Continue' : 'Done';
        next.disabled = st.step === 1 && (!st.loaded || !st.at);
        next.classList.toggle('wide', st.step === 3);
        next.hidden = st.step === 2;
        $('#pot').hidden = st.step !== 2;
        if (!st.sending) {
            pot.reset();
        }
        pot.ready(filled());
    }

    /** Enough is filled in to book. */
    function filled() {
        return !!data.member || /[6-9]\d{9}$/.test($('#ph').value.replace(/\D/g, ''));
    }

    /* ---- steps ---- */

    function go(step) {
        if (step === 2 && st.step !== 2) {
            st.token = newToken(); // a retry of the same request reuses it; a new visit to this step gets a new one
            st.error = null;
        }
        st.step = step;
        render();
        // the button that was pressed is gone in the next step
        (step === 2 ? $('#back') : step === 3 ? next : $('#shX')).focus({ preventScroll: true });
    }

    async function submit() {
        if (st.sending) {
            return;
        }
        st.sending = true;
        st.error = null;
        st.fields = {};
        render();
        try {
            const sent = postBooking(data.endpoints.bookings, {
                game: st.game,
                station: String(st.station),
                mode: st.game === 'ps5' ? st.mode : null,
                date: st.date,
                at: st.at,
                minutes: st.minutes,
                ...(data.member ? { member: true } : { name: $('#nm').value, phone: $('#ph').value.replace(/\D/g, '') }),
                website: $('#website').value,
                request_token: st.token,
            });
            const [booking] = await Promise.all([sent, new Promise((done) => setTimeout(done, reduce ? 0 : POT_MS))]);
            st.sending = false;
            st.booking = booking;
            go(3);
            onChange();
        } catch (e) {
            st.sending = false;
            fail(e instanceof ApiError ? e : new ApiError('server', 'Something went wrong on our side. Please try again, or call us.'));
        }
    }

    function fail(e) {
        if (e.code === 'signed_out') {
            // their sign-in ended while the page was open: carry on as a guest
            data.member = null;
            st.fields = { phone: e.message };
            render();
            showField('phone');
            return;
        }
        if (e.field === 'name' || e.field === 'phone') {
            st.fields = { [e.field]: e.message };
            render();
            showField(e.field);
            return;
        }
        if (e.code === 'taken' || e.code === 'closed' || ['minutes', 'station', 'date', 'time'].includes(e.field)) {
            // back to the times, keeping the name and number for the next try
            st.notice = e.message;
            if (e.code === 'taken') {
                st.at = null;
            }
            st.step = 1;
            loadTimes();
            $('#notice').scrollIntoView({ block: 'center' });
            onChange();
            return;
        }
        st.error = { message: e.message, contact: ['limit', 'blocked', 'throttled'].includes(e.code) };
        render();
        $('#bookErr').scrollIntoView({ block: 'center' });
        pot.focus();
    }

    /** Brings a wrong field and its message out from behind the price bar, ready to type in. */
    function showField(field) {
        const el = $(field === 'name' ? '#fName' : '#fPhone');
        el.querySelector('input').focus({ preventScroll: true });
        el.scrollIntoView({ block: 'center' });
    }

    /* ---- opening and closing ---- */

    function open(target = null, from = null) {
        opener = from ?? document.activeElement;
        const s = stations.find((x) => x.id === target);
        if (s) {
            if (stateOf(s.id).state === 'off') {
                return;
            }
            st.game = s.game;
            st.station = s.id;
        } else if (KIND[target]) {
            st.game = target;
            st.station = pickStation(target);
        } else if (st.station === 'any' || stateOf(st.station).state === 'off') {
            st.station = pickStation(st.game);
        }
        if (st.step === 3) {
            st.booking = null;
        }
        st.step = 1;
        st.notice = null;
        st.error = null;
        st.open = true;
        sheet.inert = false;
        page.forEach((el) => el && (el.inert = true));
        document.body.classList.add('sheet-open');
        onSelect(st.station);
        loadTimes();
        scroller.scrollTop = 0; // not where the last table was left
        requestAnimationFrame(() => $('#shX').focus({ preventScroll: true }));
    }

    function close() {
        if (!st.open) {
            return;
        }
        st.open = false;
        document.body.classList.remove('sheet-open');
        sheet.inert = true;
        page.forEach((el) => el && (el.inert = false));
        onSelect(null);
        if (st.step === 3) {
            st.step = 1;
            st.booking = null;
        }
        opener?.focus?.({ preventScroll: true });
    }

    /* ---- events ---- */

    const on = (sel, attr, fn) => $(sel).addEventListener('click', (e) => {
        const b = e.target.closest(`button[${attr}]`);
        if (b && !b.disabled) {
            fn(b.getAttribute(attr));
        }
    });
    on('#game', 'data-g', (game) => {
        st.game = game;
        st.station = pickStation(game);
        st.notice = null;
        onSelect(st.station);
        loadTimes();
    });
    on('#players', 'data-m', (mode) => {
        st.mode = mode;
        render();
    });
    on('#tables', 'data-t', (t) => {
        st.station = t === 'any' ? 'any' : +t;
        st.notice = null;
        onSelect(st.station);
        loadTimes();
    });
    on('#dates', 'data-d', (date) => {
        st.date = date;
        st.notice = null;
        loadTimes();
    });
    on('#times', 'data-at', (at) => {
        st.at = at;
        st.notice = null;
        clampMinutes();
        render();
    });
    on('#durs', 'data-m', (m) => {
        st.minutes = +m;
        render();
    });
    next.addEventListener('click', () => {
        if (st.step === 1 && st.at) {
            st.notice = null;
            go(2);
        } else if (st.step === 3) {
            close();
        }
    });
    $('#back').addEventListener('click', () => go(1));
    $('#shX').addEventListener('click', close);
    $('#scrim').addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && st.open) {
            close();
        }
    });
    $('#nm').addEventListener('input', () => {
        if (st.fields.name) {
            st.fields = {};
            render();
        }
    });
    $('#ph').addEventListener('input', (e) => {
        e.target.value = formatPhone(e.target.value);
        pot.ready(filled());
        if (st.fields.phone) {
            st.fields = {};
            render();
        }
    });
    // swipe the top of the sheet down to close it
    let y0 = null;
    scroller.addEventListener('touchstart', (e) => {
        y0 = scroller.scrollTop <= 0 && e.target.closest('.sh-top, .sh-hero') ? e.touches[0].clientY : null;
    }, { passive: true });
    sheet.addEventListener('touchend', (e) => {
        if (y0 !== null && e.changedTouches[0].clientY - y0 > 80) {
            close();
        }
        y0 = null;
    });
    // the title gets a background once the close-up scrolls under it
    const top = $('.sh-top', sheet);
    scroller.addEventListener('scroll', () => top.classList.toggle('stuck', scroller.scrollTop > 24), { passive: true });

    // the duration buttons never change; the rest is drawn by render()
    $('#durs').innerHTML = data.durations.map((m) => `<button type="button" data-m="${m}">${duration(m)}</button>`).join('');

    return {
        open,
        close,
        isOpen: () => st.open,
        /** Live states changed: redraw the table dots and the close-up. */
        refresh() {
            if (st.open) {
                render();
            }
        },
        tick(t, t0) {
            if (!st.open) {
                return;
            }
            const sway = reduce ? 0 : Math.sin((t - t0) / 1900) * (heroActors.length ? 3 : 6);
            heroT.style.setProperty('--fz', -6 + sway + 'deg');
            place(heroOvl, heroActors, t);
        },
    };
}
