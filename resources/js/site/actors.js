// The animated player and the rolling cue ball, ported from the approved
// prototype. The player is a sprite sheet baked from the 3D character; it is
// drawn in a flat layer over the 3D scene and placed each frame from anchor
// points inside the scene. With reduced motion the player stands still and
// the ball never rolls.

export const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

// sprite sheets: frame size, frame count, anchor (the table edge under the
// player) and pixels per cm at which they were baked
export const MAN = {
    shot: { fw: 277, fh: 239, n: 10, ax: 113.1, ay: 196.9, ppc: 1.5 },
    sitSide: { fw: 170, fh: 246, n: 4, ax: 126.6, ay: 205.3, ppc: 1.5 },
    sitBack: { fw: 104, fh: 281, n: 4, ax: 52.9, ay: 255.0, ppc: 1.5 },
};

// the cue tip at address, in cm from the anchor
export const TIP = { ahead: 93.5, side: -4.7 };

// map pixels per cm, by kind of station
export const PPC = { snk: 220 / 380, pool: 142 / 260, ps: 0.579 };

// animation timelines: [frame, ms], with named moments (the strike, the reset)
const TL = {};
function timeline(key, seq, events = {}) {
    let t = 0;
    TL[key] = {
        seq: seq.map(([f, d]) => {
            const step = { f, t0: t };
            t += d;
            return step;
        }),
        len: t,
    };
    for (const [name, [i, dt]] of Object.entries(events)) {
        TL[key][name] = TL[key].seq[i].t0 + dt;
    }
}
timeline(
    'shot',
    [[0, 900], [1, 120], [2, 120], [1, 120], [0, 140], [1, 120], [2, 120], [1, 120], [0, 320], [1, 140], [2, 160], [3, 440], [4, 50], [5, 50], [6, 50], [7, 520], [8, 160], [9, 160], [0, 1700]],
    { strike: [14, 0], reset: [18, 1000] },
);
timeline('sit', [[0, 520], [1, 520], [2, 520], [3, 520]]);

/**
 * Ties a label and/or a player in the flat layer to anchors in a station.
 * Returns the actor, also pushed onto list.
 */
export function mount(stEl, ovlEl, list, o) {
    const a = { id: o.id, kind: o.kind, ppc: o.ppc, tl: o.tl, off: o.off || 0, tilt: o.tilt || 0, f: -1, ph: 0 };
    const labAnchor = stEl.querySelector('[data-a="lab"]');
    if (o.lab && labAnchor) {
        a.labAnc = labAnchor;
        a.lab = document.createElement(o.onPick ? 'button' : 'div');
        a.lab.className = 'olab ' + (o.labCls || '');
        a.lab.innerHTML = o.lab;
        if (o.onPick) {
            a.lab.type = 'button';
            a.lab.tabIndex = o.keyboard ? 0 : -1; // on the site, the map is hidden from screen readers; the cards below are the way in
            a.lab.addEventListener('click', () => o.onPick(o.id));
        }
        ovlEl.appendChild(a.lab);
        a.side = /\bside\b/.test(o.labCls || '');
        a.below = /\bbelow\b/.test(o.labCls || '');
    }
    const bb = stEl.querySelector('[data-a="bb"]');
    if (bb) {
        a.bb = bb;
        a.kind = bb.classList.contains('sitback') ? 'sitBack' : 'sitSide';
        a.man = bb;
    }
    const m0 = stEl.querySelector('[data-a="m0"]');
    if (m0 && o.kind) {
        const M = MAN[o.kind];
        a.m0 = m0;
        a.m1 = stEl.querySelector('[data-a="m1"]');
        a.man = document.createElement('div');
        a.man.className = 'man ' + o.kind.toLowerCase();
        a.man.style.width = M.fw + 'px';
        a.man.style.height = M.fh + 'px';
        ovlEl.appendChild(a.man);
        a.ball = stEl.querySelector('.cb');
        a.roll = a.ball ? +a.ball.dataset.roll : 0;
    }
    list.push(a);
    return a;
}

/** Removes an actor's flat-layer elements. */
export function unmount(list, a) {
    a.lab?.remove();
    if (a.man && !a.bb) {
        a.man.remove();
    }
    const i = list.indexOf(a);
    if (i >= 0) {
        list.splice(i, 1);
    }
}

function rollBall(a) {
    a.ball.getAnimations().forEach((x) => x.cancel());
    a.ball.animate([{ translate: '0 0' }, { translate: a.roll + 'px 0' }], { duration: 1150, easing: 'cubic-bezier(.12,.75,.3,1)', fill: 'forwards' });
}

function resetBall(a) {
    a.ball.getAnimations().forEach((x) => x.cancel());
    a.ball.animate(
        [
            { translate: a.roll + 'px 0', opacity: 1 },
            { translate: a.roll + 'px 0', opacity: 0, offset: 0.4 },
            { translate: '0 0', opacity: 0, offset: 0.45 },
            { translate: '0 0', opacity: 1 },
        ],
        { duration: 800 },
    );
}

/** Places labels and players from their anchors, and steps the animation. */
export function place(ovlEl, list, t) {
    if (!list.length) {
        return;
    }
    const o = ovlEl.getBoundingClientRect();
    // read every rectangle first, then write, so the browser lays out once
    const rects = list.map((a) => [a.labAnc?.getBoundingClientRect(), a.m0?.getBoundingClientRect(), a.m1?.getBoundingClientRect()]);
    list.forEach((a, i) => {
        const [l, p0, p1] = rects[i];
        const sc = a.lab?.classList.contains('sel') ? ' scale(1.1)' : '';
        if (l) {
            a.lab.style.transform = a.side
                ? `translate(${(l.left - o.left - 12).toFixed(1)}px,${(l.top - o.top).toFixed(1)}px) translate(-100%,-50%)${sc}`
                : a.below
                  ? `translate(${(l.left - o.left).toFixed(1)}px,${(l.top - o.top + 9).toFixed(1)}px) translate(-50%,0)${sc}`
                  : `translate(${(l.left - o.left).toFixed(1)}px,${(l.top - o.top - 18).toFixed(1)}px) translate(-50%,-100%)${sc}`;
        }
        if (!p0 && !a.bb) {
            return;
        }
        const M = MAN[a.kind];
        if (p0) {
            const k = (Math.hypot(p1.left - p0.left, p1.top - p0.top) / 40) * (a.ppc / M.ppc);
            a.man.style.transform = `translate(${(p0.left - o.left).toFixed(1)}px,${(p0.top - o.top).toFixed(1)}px) rotate(${a.tilt}deg) scale(${k.toFixed(4)}) translate(${-M.ax}px,${-M.ay}px)`;
        }
        const tl = TL[a.tl];
        const ph = reduce ? 0 : (t + a.off) % tl.len;
        let f = tl.seq[0].f;
        for (const s of tl.seq) {
            if (s.t0 <= ph) {
                f = s.f;
            } else {
                break;
            }
        }
        if (f !== a.f) {
            a.f = f;
            a.man.style.backgroundPosition = `${-f * M.fw}px 0`;
        }
        if (a.ball && !reduce) {
            if (a.ph < tl.strike && ph >= tl.strike) {
                rollBall(a);
            }
            if (a.ph < tl.reset && ph >= tl.reset) {
                resetBall(a);
            }
        }
        a.ph = ph;
    });
}
