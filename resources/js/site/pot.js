// Slide to confirm: the 8-ball rolls along a strip of cloth into the pocket,
// and that books the table. The pocket is a real button, so a tap, the
// keyboard and a screen reader can pot the ball too.

const ENOUGH = 0.82; // let go this far along and it drops
const FLICK = 0.6; // px per ms: a quick push counts from halfway
const HINT = 'Slide to confirm';

/** onPot() is called once, when the ball drops. */
export function createPot(root, onPot) {
    const ball = root.querySelector('.ball8');
    const spin = ball.querySelector('i');
    const pocket = root.querySelector('.pocket');
    const hint = root.querySelector('.pot-hint');
    let x = 0;
    let drag = null;
    let sunk = false;

    // from the ball's rest to the middle of the pocket
    const reach = () => pocket.offsetLeft + pocket.offsetWidth / 2 - (ball.offsetLeft + ball.offsetWidth / 2);

    function roll(to) {
        x = to;
        ball.style.transform = `translateX(${x.toFixed(1)}px)`;
        spin.style.transform = `rotate(${((x / (ball.offsetWidth / 2)) * 180) / Math.PI}deg)`;
        root.style.setProperty('--p', Math.min(1, x / (reach() || 1)).toFixed(3));
    }

    function pot() {
        if (sunk) {
            return;
        }
        sunk = true;
        drag = null;
        root.classList.remove('drag');
        root.classList.add('sunk');
        pocket.setAttribute('aria-disabled', 'true');
        hint.textContent = 'Booking…';
        roll(reach());
        navigator.vibrate?.(18);
        onPot();
    }

    ball.addEventListener('pointerdown', (e) => {
        if (sunk || drag || e.button) {
            return;
        }
        ball.setPointerCapture(e.pointerId);
        drag = { id: e.pointerId, from: e.clientX - x, last: e.clientX, at: e.timeStamp, speed: 0 };
        root.classList.add('drag');
    });
    ball.addEventListener('pointermove', (e) => {
        if (drag?.id !== e.pointerId) {
            return;
        }
        const ms = e.timeStamp - drag.at;
        if (ms > 0) {
            drag.speed = (e.clientX - drag.last) / ms;
            drag.last = e.clientX;
            drag.at = e.timeStamp;
        }
        roll(Math.max(0, Math.min(reach(), e.clientX - drag.from)));
    });
    const release = (e) => {
        if (drag?.id !== e.pointerId) {
            return;
        }
        const far = x / reach();
        const flicked = drag.speed > FLICK && far > 0.5 && e.timeStamp - drag.at < 80;
        drag = null;
        root.classList.remove('drag');
        if (e.type === 'pointerup' && (far >= ENOUGH || flicked)) {
            pot();
        } else {
            roll(0);
        }
    };
    ball.addEventListener('pointerup', release);
    ball.addEventListener('pointercancel', release);
    pocket.addEventListener('click', pot);

    return {
        /** Puts the ball back on its spot, if it was potted. */
        reset() {
            if (!sunk) {
                return;
            }
            sunk = false;
            root.classList.remove('sunk');
            pocket.removeAttribute('aria-disabled');
            hint.textContent = HINT;
            roll(0);
        },
        /** The details are filled in: the ball asks to be played. */
        ready(on) {
            root.classList.toggle('ready', on);
        },
        focus() {
            pocket.focus({ preventScroll: true });
        },
    };
}
