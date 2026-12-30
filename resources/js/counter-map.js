import { createMap, escape } from './site/map.js';

// The counter's 3D floor map: the booking site's map seen from the wall behind
// Pool 2. The camera stands still, so a tap never misses. Livewire refreshes
// the data-floor attribute; the map follows it.
const VIEW = 'sixpocket.counter.view'; // 'cards' when this device hides the map
const FRAME_MS = 40; // the players move in steps, so 25 frames a second is plenty
const PLAIN = 'sixpocket.counter.plain'; // set for this session when the tone curve is too slow here
const WIDE = '(min-width: 900px)';

/**
 * Zooms and moves the room so its tables and their names fill the map; the side
 * walls may run off the edges on a narrow screen. It tilts the room to suit the
 * map's shape: flatter when width is spare, steeper when height is.
 * Perspective makes the size uneven, so it measures and corrects a few times.
 */
function fit(mapEl, floor) {
    const box = mapEl.getBoundingClientRect();
    if (!box.width) return; // hidden
    const wide = matchMedia(WIDE).matches;
    const tag = wide ? 40 : 30; // a name's height
    const edge = wide ? 24 : 8;
    const tvName = wide ? 112 : 82; // the last TV's name hangs off its left side
    const pad = { l: edge, t: tag * 1.2, r: wide ? edge : 22, b: tag + 18 };
    const w = box.width - pad.l - pad.r;
    const h = box.height - pad.t - pad.b;
    const wrap = floor.parentElement;
    const rects = (css) => [...floor.querySelectorAll(css)].map((e) => e.getBoundingClientRect());
    let tilt = 50;
    let zoom = 1;
    let left = box.width / 2;
    let top = box.height / 2;
    for (let i = 0; i < 20; i++) {
        floor.style.setProperty('--fx', tilt + 'deg');
        floor.style.setProperty('--zoom', zoom);
        wrap.style.left = left + 'px';
        wrap.style.top = top + 'px';
        const tables = rects('.top');
        const x0 = Math.min(...tables.map((a) => a.left), ...rects('.tv2').map((a) => a.left - tvName + pad.l));
        const x1 = Math.max(...tables.map((a) => a.right));
        const y0 = Math.min(...rects('.wall.back .f').map((a) => a.top));
        const y1 = Math.max(...rects('.leg .f').map((a) => a.bottom));
        const [zw, zh] = [w / (x1 - x0), h / (y1 - y0)];
        if (i > 2 && i < 16) {
            if (zw > zh * 1.03 && tilt < 54) tilt += 1;
            if (zh > zw * 1.03 && tilt > 38) tilt -= 1;
        }
        zoom *= Math.min(zw, zh);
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

        const map = createMap({
            floor: this.$refs.floor,
            ovl: this.$refs.ovl,
            stations: live.map((s) => ({ ...s, active: true })),
            stateOf: (id) => ({ state: STATE[of(id).state] ?? of(id).state }),
            onPick: (id) => this.pick(id),
            turned: true,
            keyboard: true,
            label: (s) => {
                const now = of(s.id);
                const time = now.started ? this.$store.clock.since(now.started).replace(/:\d\d$/, '') + ' · ' : '';
                const lock = now.state === 'blocked' || now.state === 'off' ? '<svg aria-hidden="true"><use href="#i-lock"/></svg>' : '';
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
