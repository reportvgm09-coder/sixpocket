import { createMap, escape } from './site/map.js';

// The counter's 3D floor map: the booking site's map seen from the wall behind
// Pool 2. The camera stands still, so a tap never misses. Livewire refreshes
// the data-floor attribute; the map follows it.
const VIEW = 'sixpocket.counter.view'; // 'cards' when this device hides the map
const FRAME_MS = 40; // the players move in steps, so 25 frames a second is plenty
const WIDE = '(min-width: 900px)';

/**
 * Zooms and moves the room so it fills the map, with space left for the
 * labels and, on a wide screen, for most of the panel. With height to spare it
 * looks down more steeply, which makes the tables taller and easier to tap.
 * Perspective makes the size uneven, so it measures and corrects a few times.
 */
function fit(mapEl, floor) {
    const box = mapEl.getBoundingClientRect();
    if (!box.width) return; // hidden
    const wide = matchMedia(WIDE).matches;
    const pad = wide ? { l: 92, t: 54, r: box.width < 1200 ? 90 : 240, b: 50 } : { l: 82, t: 32, r: 8, b: 32 };
    const w = box.width - pad.l - pad.r;
    const h = box.height - pad.t - pad.b;
    const wrap = floor.parentElement;
    let tilt = 50;
    let zoom = 1;
    let left = box.width / 2;
    let top = box.height / 2;
    for (let i = 0; i < 12; i++) {
        floor.style.setProperty('--fx', tilt + 'deg');
        floor.style.setProperty('--zoom', zoom);
        wrap.style.left = left + 'px';
        wrap.style.top = top + 'px';
        const r = [floor, ...floor.querySelectorAll('.top, .tv2, .cafe-bx .t')].map((e) => e.getBoundingClientRect());
        const x0 = Math.min(...r.map((a) => a.left));
        const x1 = Math.max(...r.map((a) => a.right));
        const y0 = Math.min(...r.map((a) => a.top));
        const y1 = Math.max(...r.map((a) => a.bottom));
        if (i > 2 && tilt > 38 && (y1 - y0) < h * 0.97) tilt -= 2;
        zoom *= Math.min(w / (x1 - x0), h / (y1 - y0));
        left += box.left + pad.l + w / 2 - (x0 + x1) / 2;
        top += box.top + pad.t + h / 2 - (y0 + y1) / 2;
    }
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

        let last = 0;
        const frame = (t) => {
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
