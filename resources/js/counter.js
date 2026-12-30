import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { floorMap } from './counter-map.js';

// The counter's clock follows the server, so a tablet with a wrong clock
// still shows the right times. Timers tick once a second from one store.
const timeFormat = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Kolkata', hour: 'numeric', minute: '2-digit' });
const pad = (n) => String(n).padStart(2, '0');

Alpine.store('clock', {
    skew: 0,
    now: Date.now(),
    sync(serverMs) {
        this.skew = serverMs - Date.now();
        this.now = Date.now() + this.skew;
    },
    time() {
        return timeFormat.format(this.now);
    },
    since(startMs) {
        const s = Math.max(0, Math.floor((this.now - startMs) / 1000));
        return `${Math.floor(s / 3600)}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
    },
});

setInterval(() => {
    const clock = Alpine.store('clock');
    clock.now = Date.now() + clock.skew;
}, 1000);

Alpine.data('floorMap', floorMap);

Alpine.data('toasts', () => ({
    items: [],
    next: 0,
    push({ kind = 'ok', text }) {
        const id = ++this.next;
        this.items.push({ id, kind, text });
        setTimeout(() => {
            this.items = this.items.filter((t) => t.id !== id);
        }, kind === 'error' ? 6000 : 2800);
    },
}));

// New online bookings: a short two-note chime and a toast, once per
// booking, when the newest online booking id (a ULID, so it sorts by time) rises above the one this
// device has already announced. Browsers only allow sound after the first
// tap, so the audio is unlocked on the first touch of the screen.
const SEEN = 'sixpocket.counter.latestOnline';
let audio = null;

window.addEventListener('pointerdown', () => {
    audio ??= new AudioContext();
    if (audio.state === 'suspended') audio.resume();
}, { passive: true });

function chime() {
    if (!audio || audio.state !== 'running') return;
    const t = audio.currentTime;
    [[880, 0], [1320, 0.16]].forEach(([freq, at]) => {
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        osc.type = 'sine';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, t + at);
        gain.gain.exponentialRampToValueAtTime(0.25, t + at + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, t + at + 0.45);
        osc.connect(gain).connect(audio.destination);
        osc.start(t + at);
        osc.stop(t + at + 0.5);
    });
}

Alpine.data('chime', () => ({
    init() {
        this.check();
        new MutationObserver(() => this.check()).observe(this.$el, { attributes: true, attributeFilter: ['data-latest'] });
    },
    check() {
        // ULIDs: same length, and they sort by the time they were made.
        const latest = this.$el.dataset.latest || '';
        const seen = localStorage.getItem(SEEN) || '';
        if (!latest || latest <= seen) return;
        localStorage.setItem(SEEN, latest);
        if (!seen) return; // first visit on this device: nothing is new yet
        chime();
        window.dispatchEvent(new CustomEvent('toast', { detail: { kind: 'ok', text: `New online booking. ${this.$el.dataset.text}` } }));
    },
}));

// In the desktop app on the club PC the window never leaves the counter:
// WhatsApp, Maps and invoice links open in the PC's browser instead.
if (document.body.hasAttribute('data-hub')) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const ask = (path, body = {}) =>
        fetch(path, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(body),
        });

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href^="http"]');
        if (link && new URL(link.href).origin !== location.origin) {
            e.preventDefault();
            ask('/hub/open', { url: link.href });
            return;
        }
        if (e.target.closest('[data-quit]') && confirm('Close the counter app? Staff will need you to open it again.')) {
            ask('/hub/quit');
        }
    });
}

Livewire.start();
