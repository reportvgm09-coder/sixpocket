// The homepage's live map and booking sheet. Everything the page needs comes
// from <script id="sp-data">; live states are polled from /api/live while the
// tab is visible and the map is on screen.

import { reduce } from './site/actors.js';
import { getLive } from './site/api.js';
import { DOT, KIND, createMap, escape } from './site/map.js';
import { createSheet } from './site/sheet.js';

const dataEl = document.getElementById('sp-data');
if (dataEl) {
    start(JSON.parse(dataEl.textContent));
}

function start(data) {
    const $ = (s) => document.querySelector(s);
    const $$ = (s) => [...document.querySelectorAll(s)];
    const POLL_MS = 20000;

    let live = data.live;
    const stateOf = (id) => live.stations.find((s) => s.id === id) ?? { id, state: 'off', note: 'Not available', mode: null };
    const active = data.stations.filter((s) => s.active);

    /* ---- map, cards and sheet ---- */
    let mapTime = 0; // how long the map has been moving, in ms
    let moved = false; // a drag that ends on a table is not a tap
    const sheet = createSheet({ data, stateOf, onSelect: select, onChange: refresh });
    const map = createMap({
        floor: $('#floor'),
        ovl: $('#ovl'),
        stations: data.stations,
        stateOf,
        onPick: (id) => {
            if (!moved) {
                sheet.open(id);
            }
        },
    });

    function select(id) {
        const sel = id === 'any' ? null : id;
        map.select(sel);
        map.tick(mapTime); // the map stands still while the sheet is open
        $$('.rc').forEach((c) => c.classList.toggle('sel', +c.dataset.id === sel));
    }

    $$('.rc').forEach((card) => card.addEventListener('click', () => sheet.open(+card.dataset.id, card)));
    $('#dockBtn').addEventListener('click', (e) => {
        e.preventDefault();
        sheet.open(null, e.currentTarget);
    });
    $$('a[href$="#book"]').forEach((a) =>
        a.addEventListener('click', (e) => {
            e.preventDefault();
            a.closest('details')?.removeAttribute('open');
            sheet.open(null, $('#dockBtn'));
        }),
    );

    /* ---- filters ---- */
    const rail = $('#rail');
    $$('#filters button').forEach((b) =>
        b.addEventListener('click', () => {
            const f = b.dataset.f;
            $$('#filters button').forEach((x) => {
                x.classList.toggle('on', x === b);
                x.setAttribute('aria-pressed', x === b);
            });
            map.filter(f);
            $$('.rc').forEach((c) => c.classList.toggle('dim', f !== 'all' && c.dataset.g !== f));
            const first = f === 'all' ? $('.rc') : $(`.rc[data-g="${f}"]`);
            if (first) {
                rail.scrollTo({ left: first.offsetLeft - 18, behavior: reduce ? 'auto' : 'smooth' });
            }
        }),
    );

    /* ---- live states ---- */
    function applyLive() {
        map.update();
        map.tick(mapTime);
        $$('.rc').forEach((card) => {
            const s = stateOf(+card.dataset.id);
            card.querySelector('.dot').className = 'dot ' + DOT[s.state];
            const note = card.querySelector('small');
            note.className = DOT[s.state] + '-c';
            note.textContent = s.note;
            card.disabled = s.state === 'off';
        });
        const free = (game) => active.filter((s) => (!game || s.game === game) && stateOf(s.id).state === 'free').length;
        $$('#filters button').forEach((b) => {
            let count = b.querySelector('span');
            if (!live.open.open || live.paused) {
                count?.remove();
                return;
            }
            if (!count) {
                count = document.createElement('span');
                b.append(count);
            }
            count.textContent = `${free(b.dataset.f === 'all' ? null : b.dataset.f)} free`;
        });
        const pill = $('.hero .live');
        pill.classList.toggle('shut', !live.open.open || live.paused);
        pill.innerHTML = live.paused
            ? '<i></i>Live view paused · call to check'
            : live.open.open ? `<i></i>Live · <b>${free(null)} of ${active.length}</b> free` : '<i></i>Closed now · book ahead';
        const status = $('.topbar .open');
        if (status) {
            status.classList.toggle('shut', !live.open.open || live.paused);
            status.innerHTML = `<i></i>${escape(live.paused ? 'Live view paused' : live.open.label)}`;
        }
        sheet.refresh();
    }

    let lastPoll = Date.now();
    let polling = false;
    async function refresh() {
        if (polling) {
            return;
        }
        polling = true;
        try {
            live = await getLive(data.endpoints.live);
            lastPoll = Date.now();
            applyLive();
        } catch {
            // keep showing the last known states; the next poll tries again
        } finally {
            polling = false;
        }
    }

    const mapEl = $('#map');
    let mapVisible = true;
    new IntersectionObserver((entries) => (mapVisible = entries[0].isIntersecting)).observe(mapEl);
    setInterval(() => {
        if (document.visibilityState === 'visible' && mapVisible) {
            refresh();
        }
    }, POLL_MS);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && Date.now() - lastPoll > POLL_MS) {
            refresh();
        }
    });

    /* ---- map motion: a slow idle sway, and drag to look around ---- */
    const floor = $('#floor');
    const VIEW = 22; // degrees: the room seen from its right side, so no table or PS5 hides
    const t0 = performance.now();
    let last = t0;
    let dragX = 0;
    let dragY = 0;
    let dragging = false;
    let sx = 0;
    let sy = 0;
    let px = 0;
    let py = 0;
    const clamp = (v, lo, hi) => Math.max(lo, Math.min(hi, v));
    mapEl.addEventListener('pointerdown', (e) => {
        dragging = true;
        moved = false;
        px = e.clientX;
        py = e.clientY;
        sx = e.clientX - dragX * 4;
        sy = e.clientY + dragY * 4;
    });
    addEventListener('pointermove', (e) => {
        if (!dragging) {
            return;
        }
        if (Math.abs(e.clientX - px) + Math.abs(e.clientY - py) > 8) {
            moved = true;
        }
        dragX = clamp((e.clientX - sx) / 4, -25, 25);
        dragY = clamp(-(e.clientY - sy) / 4, -14, 10);
    });
    const release = () => {
        if (!dragging) {
            return;
        }
        dragging = false;
        const ease = () => {
            dragX *= 0.88;
            dragY *= 0.88;
            if (Math.abs(dragX) + Math.abs(dragY) > 0.1 && !dragging) {
                requestAnimationFrame(ease);
            }
        };
        ease();
    };
    addEventListener('pointerup', release);
    addEventListener('pointercancel', release);

    function tick(t) {
        // the map stops behind the sheet, so the sheet slides smoothly, and goes on from there
        if (mapVisible && !sheet.isOpen()) {
            mapTime += t - last;
            const sway = reduce || dragging ? 0 : Math.sin(mapTime / 2600) * 4;
            floor.style.setProperty('--fz', VIEW + sway + dragX + 'deg');
            floor.style.setProperty('--fx', 50 + dragY + 'deg');
            map.tick(mapTime);
        }
        last = t;
        sheet.tick(t, t0);
        requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);

    /* ---- /book?book=snooker-1 opens the sheet with that table chosen ---- */
    const want = new URLSearchParams(location.search).get('book');
    if (want) {
        const s = data.stations.find((x) => x.slug === want);
        sheet.open(s ? s.id : KIND[want] ? want : null);
    }
}
