import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';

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

Livewire.start();
