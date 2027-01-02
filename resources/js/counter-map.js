import { createMap, escape } from './site/map.js';
import TABLES from './tables.json';

// The counter's 3D floor map: the booking site's map seen from the wall behind
// Pool 2. The camera stands still, so a tap never misses. Livewire refreshes
// the data-floor attribute; the map follows it.
const VIEW = 'sixpocket.counter.view'; // 'cards' when this device hides the map
const FRAME_MS = 40; // the players move in steps, so 25 frames a second is plenty
const PLAIN = 'sixpocket.counter.plain'; // set for this session when the tone curve is too slow here
const WIDE = '(min-width: 900px)';

// The camera never moves relative to the room, so pictures of the real tables,
// taken from this very spot (scripts/table-renders), always line up with it.
// In room px: straight above the room's middle it is LIFT up the screen and DIST away.
const TILT = 52;
const LIFT = 130;
const DIST = 1300;
const [SIN, COS] = [Math.sin((TILT * Math.PI) / 180), Math.cos((TILT * Math.PI) / 180)];
const MID = [270, 165];
const CAM = [MID[0], MID[1] - LIFT * COS + DIST * SIN, LIFT * SIN + DIST * COS];
const FILES = import.meta.glob('../images/tables/*.webp', { eager: true, query: '?url', import: 'default' });

/** Pictures of a table standing exactly where it was photographed; null if it was moved since. */
function photoOf(kind, s) {
    const shot = TABLES[`${kind === 'snk' ? 'snooker' : 'pool'}:${s.x},${s.y},${s.w},${s.h}`];
    if (!shot) return null;
    const pic = (part) => {
        const [x, y, w, h] = shot[part];
        const img = (on) => `<img class="${on}" src="${FILES[`../images/tables/${shot.file}-${part}-${on}.webp`]}" alt="" draggable="false">`;
        return `<div class="pic ${part}"><div style="left:${MID[0] - s.x}px;top:${MID[1] - s.y}px"><p style="left:${x}px;top:${y}px;width:${w}px;height:${h}px">${img('off')}${img('on')}</p></div></div>`;
    };
    return { table: pic('table'), lamp: pic('lamp'), vars: { '--cx': CAM[0] - s.x + 'px', '--cy': CAM[1] - s.y + 'px' } };
}

/**
 * Zooms and moves the room so its tables and their names fill the map; the side
 * walls may run off the edges on a narrow screen.
 */
function fit(mapEl, floor) {
    const box = mapEl.getBoundingClientRect();
    if (!box.width) return; // hidden
    const wide = matchMedia(WIDE).matches;
    const tag = wide ? 40 : 30; // a name's height
    const edge = wide ? 24 : 8;
    const pad = { l: edge, t: tag * (wide ? 2.4 : 3.1), r: wide ? edge : 22, b: wide ? 44 : 26 };
    const w = box.width - pad.l - pad.r;
    const h = box.height - pad.t - pad.b;
    const wrap = floor.parentElement;
    const scene = wrap.parentElement;
    const rects = (css) => [...floor.querySelectorAll(css)].map((e) => e.getBoundingClientRect());
    let zoom = 1;
    let left = box.width / 2;
    let top = box.height / 2;
    for (let i = 0; i < 8; i++) { // the names don't zoom, so it takes a few rounds
        floor.style.setProperty('--zoom', zoom);
        wrap.style.left = left + 'px';
        wrap.style.top = top + 'px';
        scene.style.perspective = DIST * zoom + 'px';
        scene.style.perspectiveOrigin = `${left}px ${top - LIFT * zoom}px`;
        const tables = rects('.top');
        const x0 = Math.min(...tables.map((a) => a.left), ...rects('.tv2').map((a) => a.left)) - 20 * zoom;
        const x1 = Math.max(...tables.map((a) => a.right));
        const y0 = Math.min(...rects('.wall.back .f').map((a) => a.top));
        const y1 = Math.max(...rects('.leg .f, .pic.table p').map((a) => a.bottom));
        zoom *= Math.min(w / (x1 - x0), h / (y1 - y0));
        left += box.left + pad.l + w / 2 - (x0 + x1) / 2;
        top += box.top + pad.t + h / 2 - (y0 + y1) / 2;
    }
}

/**
 * The ACES tone curve is redrawn with every frame, which a PC without a graphics
 * card can't always keep up with. Once the page has settled, this times two
 * seconds of frames and takes the curve off if there are under 25 a second.
 */
function toneMap(mapEl) {
    if (sessionStorage.getItem(PLAIN)) return () => {};
    mapEl.classList.add('aces');
    let [prev, seen, frames, time] = [0, 0, 0, 0];
    return (t) => {
        const gap = t - prev;
        prev = t;
        if (time >= 2000 || gap > 500) return; // decided, or back from a hidden window
        seen += gap;
        if (seen < 1500) return;
        frames++;
        time += gap;
        if (time >= 2000 && frames / time < 0.025) {
            mapEl.classList.remove('aces');
            sessionStorage.setItem(PLAIN, '1');
        }
    };
}

export const floorMap = () => ({
    ready: false,
    picked: null,
    cards: localStorage.getItem(VIEW) === 'cards',

    init() {
        const read = () => JSON.parse(this.$root.dataset.floor);
        let live = read();
        const of = (id) => live.find((s) => s.id === id) ?? { state: 'off' };
        const STATE = { booked: 'soon', blocked: 'off' };

        Object.entries({ '--fx': TILT + 'deg', '--cz': CAM[2] + 'px' }).forEach(([k, v]) => this.$refs.floor.style.setProperty(k, v));
        const map = createMap({
            floor: this.$refs.floor,
            ovl: this.$refs.ovl,
            stations: live.map((s) => ({ ...s, active: true })),
            stateOf: (id) => ({ state: STATE[of(id).state] ?? of(id).state }),
            onPick: (id) => this.pick(id),
            turned: true,
            keyboard: true,
            photoOf,
            label: (s) => {
                const now = of(s.id);
                const time = now.started ? this.$store.clock.since(now.started).replace(/:\d\d$/, '') + ' · ' : '';
                const lock = now.state === 'blocked' || now.state === 'off' ? '<svg aria-hidden="true"><use href="#i-lock"/></svg>' : '';
                if (now.state === 'free' && !now.text) return `<b>${escape(s.name)}</b><em class="free">Free</em>`;
                return `<b>${escape(s.name)}</b>${now.text ? `<em class="${now.state}">${time}${escape(now.text)}</em>` : ''}${lock}`;
            },
        });

        const update = () => {
            live = read();
            map.update();
            map.select(this.picked);
        };
        new MutationObserver(update).observe(this.$root, { attributes: true, attributeFilter: ['data-floor'] });
        setInterval(update, 1000);
        this.$watch('picked', (id) => map.select(id));
        this.$refs.map.addEventListener('click', (e) => {
            if (!e.target.closest('.st[data-id], .olab')) this.picked = null;
        });

        new ResizeObserver(() => fit(this.$refs.map, this.$refs.floor)).observe(this.$refs.map);

        const tone = toneMap(this.$refs.map);
        let last = 0;
        const frame = (t) => {
            if (!this.cards) tone(t);
            if (!this.cards && t - last >= FRAME_MS) {
                last = t;
                map.tick(t);
            }
            requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
        this.ready = true;
    },

    pick(id) {
        this.picked = this.picked === id ? null : id;
        // on a phone every card is below the map: go to the one tapped
        if (this.picked && !matchMedia(WIDE).matches) {
            this.$root.querySelector(`[data-station="${id}"]`).scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    },

    toggle() {
        this.cards = !this.cards;
        localStorage.setItem(VIEW, this.cards ? 'cards' : 'map');
    },
});
