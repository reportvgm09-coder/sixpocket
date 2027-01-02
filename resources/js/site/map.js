// The live 3D floor map, ported from the approved prototype. No 3D library:
// every surface is a CSS-transformed element, textured with images baked
// from the club's 3D models.

import { MAN, PPC, TIP, mount, place, unmount } from './actors.js';

export const KIND = { snooker: 'snk', pool: 'pool', ps5: 'ps' };
// 'unknown': the website can't see the floor right now; unlit but still tappable
export const DOT = { in_use: 'busy', soon: 'soon', free: 'free', off: 'off', unknown: 'off' };
const ROOM = 540; // the room's length on the map, in px
const STANCE = 50; // room a player needs beside his table, in px; with less, he stands with his feet together
const HEIGHT = { snk: 49, pool: 43, ps: 4 }; // table height on the map, in px

/* ---- balls: a sprite sheet baked from the models' ball textures ---- */
const BI = { red: 0, yellow: 1, green: 2, brown: 3, blue: 4, pink: 5, black: 6, white: 7, cue: 23 };
for (let i = 1; i <= 15; i++) {
    BI[i] = 7 + i;
}
const KB = { snk: 0.028, pool: 0.042 }; // ball diameter vs table length (exaggerated so balls read on a phone)
const MARG = { snk: [34 / 640, 34 / 349], pool: [38 / 604, 38 / 340] }; // cushion edge: [along length, across]

function rackSnooker(sL, sW) {
    const b = [];
    const ax = 0.745 + sL * 1.05;
    for (let r = 0; r < 5; r++) {
        for (let i = 0; i <= r; i++) {
            b.push(['red', ax + r * sL * 0.9, 0.5 + (i - r / 2) * sW * 1.02]);
        }
    }
    return b.concat([['yellow', 0.2, 0.652], ['green', 0.2, 0.348], ['brown', 0.2, 0.5], ['blue', 0.5, 0.5], ['pink', 0.745, 0.5], ['black', ax + 4 * sL * 0.9 + sL * 1.35, 0.5], ['white', 0.16, 0.44]]);
}

function rackPool(sL, sW) {
    const b = [];
    const ay = 0.27;
    [[1], [9, 2], [10, 8, 3], [11, 7, 14, 4], [5, 13, 15, 6, 12]].forEach((row, r) =>
        row.forEach((n, i) => b.push([String(n), ay - r * sL * 0.9, 0.5 + (i - r / 2) * sW * 1.02])),
    );
    return b.concat([['cue', 0.75, 0.5]]);
}

// a frame in progress (the cue ball is added at the player's cue tip)
const SNK_PLAY = [['red', 0.56, 0.28], ['red', 0.63, 0.72], ['red', 0.83, 0.44], ['red', 0.45, 0.66], ['red', 0.9, 0.2], ['yellow', 0.2, 0.652], ['green', 0.2, 0.348], ['brown', 0.31, 0.8], ['blue', 0.5, 0.5], ['pink', 0.745, 0.5], ['black', 0.87, 0.64]];
const POOL_PLAY = [['3', 0.3, 0.3], ['11', 0.66, 0.2], ['6', 0.82, 0.62], ['8', 0.38, 0.58], ['14', 0.16, 0.72], ['2', 0.7, 0.38], ['9', 0.9, 0.16], ['13', 0.22, 0.45]];

const px = (v) => (+v).toFixed(1) + 'px';

/** A box: top (.t) plus the two faces the camera sees, front (.f) and right (.r). */
export function box(x, y, w, d, z0, z1, cls, top = true) {
    return `<div class="bx ${cls}" style="left:${px(x)};top:${px(y)};width:${px(w)};height:${px(d)};--z0:${px(z0)};--z1:${px(z1)}">${top ? '<i class="t"></i>' : ''}<i class="f"></i><i class="r"></i></div>`;
}

/** An anchor point in the scene, for labels and players in the flat layer. */
export function anc(key, x, y, z = 0) {
    return `<i class="anc" data-a="${key}" style="left:${px(x)};top:${px(y)}${z ? `;transform:translateZ(${px(z)})` : ''}"></i>`;
}

/** A snooker or pool table: textured top, wooden apron, legs, a lamp and its balls. */
export function tableHTML(el, kind, o) {
    const { w, h, hgt, ppc, horiz, play, lab, hero, turned, photo } = o;
    const len = horiz ? w : h;
    const wid = horiz ? h : w;
    const [mA, mC] = MARG[kind];
    const sz = KB[kind] * len;
    const sL = sz / (len * (1 - 2 * mA));
    const sW = sz / (wid * (1 - 2 * mC));
    // the player stands at the left edge and cues east
    const tipX = (TIP.ahead + 3) * ppc + sz / 2;
    // a snooker table seen end-on: the shot is played across it, clear of the colours
    const row = turned && !horiz ? 0.38 : 0.5;
    const cueY = (mA + row * (1 - 2 * mA)) * h;
    let list = kind === 'snk' ? rackSnooker(sL, sW) : rackPool(sL, sW);
    if (play) {
        const cb = kind === 'snk' ? 'white' : 'cue';
        list = (kind === 'snk' ? SNK_PLAY : POOL_PLAY).concat([horiz ? [cb, (tipX / w - mA) / (1 - 2 * mA), 0.5] : [cb, row, (tipX / w - mC) / (1 - 2 * mC)]]);
    }
    const roll = horiz ? w * 0.34 : Math.max(6, w * (1 - mC) - tipX - sz * 0.6);
    el.style.setProperty('--s', sz.toFixed(2) + 'px');
    const balls = list
        .map(([n, L, Wd]) => {
            const a = mA + (horiz || turned ? L : 1 - L) * (1 - 2 * mA); // upright tables: rack at the near end
            const c = mC + Wd * (1 - 2 * mC);
            const cb = play && (n === 'white' || n === 'cue');
            return `<b class="ball${cb ? ' cb' : ''}"${cb ? ` data-roll="${roll.toFixed(1)}"` : ''} style="left:${px((horiz ? a : c) * w)};top:${px((horiz ? c : a) * h)};--i:${BI[n]}"></b>`;
        })
        .join('');
    const ap = Math.max(4, Math.round(hgt * 0.24));
    const lg = Math.max(5, Math.round(Math.min(w, h) * 0.08));
    const xs = horiz ? (kind === 'snk' ? [5, (w - lg) / 2, w - 5 - lg] : [5, w - 5 - lg]) : [4, w - 4 - lg];
    const ys = horiz ? [4, h - 4 - lg] : [6, h - 6 - lg];
    let legs = '';
    xs.forEach((x) => ys.forEach((y) => (legs += box(x, y, lg, lg, 0, hgt - ap, 'leg', false))));
    // map: a slim canopy over the table; close-up: the lamp is out of frame, only its light comes down
    const lw = hero ? w * 0.5 : horiz ? w * 0.5 : w * 0.24;
    const ld = horiz ? h * 0.15 : h * 0.46;
    const lz = hero ? 170 : Math.round(hgt * 0.76);
    Object.entries({ '--h': hgt + 'px', '--lw': px(lw), '--ld': px(ld), '--lz': lz + 'px', '--cw': px(w * 0.9) }).forEach(([k, v]) => el.style.setProperty(k, v));
    const cords = horiz ? [[-lw / 3, 0], [lw / 3, 0]] : [[0, -ld / 3], [0, ld / 3]];
    const lamp = (hero ? '' : `<div class="lamp"><i></i><b></b>${cords.map(([x, y]) => `<s style="left:${px(x)};top:${px(y)}"></s>`).join('')}</div>`) + '<div class="cone"></div>';
    const man = play ? anc('m0', 0, cueY + TIP.side * ppc) + anc('m1', 40, cueY + TIP.side * ppc)
        // from the counter his feet show beside the table; from anywhere else its edge hides them
        + (turned ? '' : anc('e0', 0, 0, hgt) + anc('e1', 0, h, hgt)) : '';
    const label = lab === 'left' ? anc('lab', 0, h / 2, hgt + 58) : lab === 'bottom' ? anc('lab', w / 2, h, 0) : lab === 'front' ? anc('lab', w / 2, h, hgt * 0.3) : lab ? anc('lab', w / 2, h / 2, hgt + lz + 12) : '';
    if (photo) { // pictures of the real model stand in for the drawn table and lamp
        return `<div class="shadow"></div><div class="glow"></div>${photo.table}<div class="near"><div class="top"></div>${box(0, 0, w, h, 0, hgt, 'tap', false)}${balls}${man}${label}<div class="hit"></div></div>${photo.lamp}`;
    }
    return `<div class="shadow"></div><div class="glow"></div>${box(0, 0, w, h, hgt - ap, hgt, 'apron', false)}${legs}<div class="top"></div>${balls}${lamp}${man}${label}`;
}

// a seated player drawn inside the 3D scene (a billboard), so the sofa in front can hide part of him
function seated(kind, x, y, ppc) {
    const M = MAN[kind];
    const k = ppc / M.ppc;
    return `<div class="bb" style="left:${px(x)};top:${px(y)}"><i class="man ${kind.toLowerCase()}" data-a="bb" style="left:${px(-M.ax * k)};top:${px(-M.ay * k)};width:${M.fw}px;height:${M.fh}px;transform:scale(${k.toFixed(4)})"></i></div>`;
}

/** A PS5 bay. Map: TV on the left wall, armchair facing it. Close-up: TV on a stand, sofa in front. */
export function bayHTML(el, o) {
    const { w, h, ppc, play, hero, turned, lab } = o;
    const c = (v) => v * ppc;
    el.style.setProperty('--h', '2px');
    let s = '<div class="shadow"></div><div class="glow"></div><div class="top"></div>';
    if (hero) {
        const cx = w / 2;
        s += box(cx - c(80), c(6), c(160), c(38), 0, c(45), 'stand') + box(cx + c(84), c(12), c(11), c(26), c(45), c(84), 'ps5');
        s += `<div class="tv2" style="left:${px(cx - c(74))};width:${px(c(148))};top:${px(c(22) - c(84))};height:${px(c(84))};--tz:${px(c(47))}"></div>`;
        const sy = c(150);
        if (play) {
            s += seated('sitBack', cx - c(28), sy + c(32), ppc);
        }
        s += box(cx - c(95), sy, c(190), c(56), 0, c(43), 'couch') + box(cx - c(95), sy + c(56), c(190), c(17), 0, c(86), 'couch bk')
            + box(cx - c(113), sy, c(18), c(73), 0, c(62), 'couch bk') + box(cx + c(95), sy, c(18), c(73), 0, c(62), 'couch bk');
    } else if (turned) {
        // TV on the far wall, the player's back to you (cut off where the sofa hides him: see counter.css)
        const cx = w / 2;
        s += `<div class="tv2" style="left:${px(cx - 32)};width:64px;top:-46px;height:42px;--tz:8px"></div>`;
        if (play) {
            s += anc('m0', cx, h * 0.72) + anc('m1', cx + 40, h * 0.72);
        }
        s += box(cx - 20, h * 0.56, 40, 20, 0, 18, 'couch') + box(cx - 20, h * 0.56 + 20, 40, 5, 0, 34, 'couch bk');
        s += anc('lab', cx, -4, 50);
    } else {
        s += '<div class="tvw" style="left:30px;top:3px"><div class="tv"></div></div>'; // angled off the wall so you can see the screen
        s += box(34, 9, 26, 40, 0, 25, 'couch') + box(60, 9, 5, 40, 0, 46, 'couch bk');
        if (play) {
            s += anc('m0', 50, h / 2) + anc('m1', 90, h / 2);
        }
        s += lab === 'bottom' ? anc('lab', w * 0.3, h) : anc('lab', 0, h * 0.74, 8);
    }
    return s;
}

/**
 * Builds the room in #floor from the stations in sp-data, and keeps it in
 * step with the live states. onPick(id) is called when a station is tapped.
 *
 * turned lays the room out a quarter turn round, so the same camera sees it
 * from the wall behind Pool 2 (the counter's view). label(s, state) gives the
 * HTML beside the dot; keyboard makes the labels reachable with Tab;
 * photoOf(kind, station) gives pictures of a real table to use, if there are any.
 */
export function createMap({ floor, ovl, stations, stateOf, onPick, turned = false, label = (s) => escape(s.name), keyboard = false, photoOf = () => null }) {
    const actors = [];
    const built = new Map(); // id -> { el, actor, state, index }
    let filter = 'all';
    let selected = null;

    const labelHTML = (s, state) => `<i class="dot ${DOT[state] ?? 'off'}"></i>${label(s, state)}`;

    function build(s, index) {
        const kind = KIND[s.game];
        const state = stateOf(s.id).state;
        const play = state === 'in_use';
        const photo = kind === 'ps' ? null : photoOf(kind, s);
        const el = document.createElement('div');
        el.className = ['st', photo && 'photo', kind, kind !== 'ps' && 'tbl', kind === 'pool' && s.w > s.h && 'h', play && 'lit', state === 'off' && 'off'].filter(Boolean).join(' ');
        el.dataset.id = s.id;
        Object.assign(el.style, { left: s.x + 'px', top: s.y + 'px', width: s.w + 'px', height: s.h + 'px' });
        Object.entries(photo?.vars ?? {}).forEach(([k, v]) => el.style.setProperty(k, v));
        el.innerHTML = (kind === 'ps'
            ? bayHTML(el, { w: s.w, h: s.h, ppc: PPC.ps, play, turned, lab: s.label })
            : tableHTML(el, kind, { w: s.w, h: s.h, hgt: HEIGHT[kind], ppc: PPC[kind], horiz: s.w > s.h, play, turned, photo, lab: s.label || 'top' })) + (photo ? '' : '<div class="hit"></div>');
        floor.appendChild(el);
        // all of it: the legs and the sofa too, not only the cloth
        el.addEventListener('click', () => onPick(s.id));
        const actor = mount(el, ovl, actors, {
            id: s.id,
            onPick,
            lab: labelHTML(s, state),
            labCls: turned ? (s.label === 'front' ? 'front' : '') + (s.high ? ' high' : '') : s.label === 'bottom' ? 'below' : kind === 'ps' || s.label === 'left' || s.label === 'side' ? 'side' : '',
            keyboard,
            lean: kind !== 'ps', // the player bends along his shot, whichever way the room is turned
            kind: kind !== 'ps' ? 'shot' : turned ? 'sitBack' : 'sitSide',
            ppc: turned && kind === 'ps' ? 0.44 : PPC[kind], // smaller, so the game shows past him
            tl: kind === 'ps' ? 'sit' : 'shot',
            tight: kind !== 'ps' && shown.some((t) => t !== s && t.y < s.y + s.h && s.y < t.y + t.h && s.x >= t.x + t.w && s.x - t.x - t.w < STANCE),
            off: index * 1370,
        });
        built.set(s.id, { el, actor, state, index });
        dim(s);
    }

    function dim(s) {
        const b = built.get(s.id);
        const on = filter !== 'all' && s.game !== filter;
        b.el.classList.toggle('dim', on);
        b.actor.lab?.classList.toggle('dim', on);
        b.actor.man?.classList.toggle('dim', on);
        b.el.classList.toggle('sel', s.id === selected);
        b.actor.lab?.classList.toggle('sel', s.id === selected);
    }

    const shown = stations.filter((s) => s.active).map((s) => (turned ? { ...s, x: ROOM - s.y - s.h, y: s.x, w: s.h, h: s.w, label: s.game === 'ps5' ? 'top' : 'front' } : s));
    if (turned) {
        // names hang on the near side of their own table; on a phone, where side by
        // side they would touch, every second snooker table's goes a step higher
        shown.filter((s) => s.game === 'snooker').sort((a, b) => a.x - b.x).forEach((s, i) => (s.high = i % 2 === 1));
        // the PS5 bays stand close together: every second name goes a row higher
        shown.filter((s) => s.game === 'ps5').sort((a, b) => b.x - a.x).forEach((s, i) => (s.high = i % 2 === 1));
    } else {
        // the nearest PS5 bay is in the room's left corner, at a phone's edge: its name goes below
        const bays = shown.filter((s) => s.game === 'ps5').sort((a, b) => a.y - b.y);
        if (bays.length > 1) {
            bays.at(-1).label = 'bottom';
        }
    }
    shown.forEach((s, i) => build(s, i));

    if (turned) {
        const walls = document.createElement('div');
        walls.className = 'walls';
        const [len, dep] = [ROOM, 330];
        walls.innerHTML = box(-10, -13, len + 20, 10, 0, 62, 'wall back') + box(-10, -3, 10, dep + 3, 0, 62, 'wall')
            + box(len, -3, 10, dep + 3, 0, 62, 'wall right') + box(-10, dep, len + 20, 8, 0, 10, 'wall');
        floor.appendChild(walls);
    }

    // the café counter and the entry, as in the club's layout
    const cafe = document.createElement('div');
    cafe.className = 'st cafe';
    const [cw, cd] = turned ? [185, 34] : [34, 185];
    Object.assign(cafe.style, turned ? { left: '292px', top: '6px' } : { left: '6px', top: '63px' }, { width: cw + 'px', height: cd + 'px' });
    cafe.innerHTML = `<div class="shadow"></div>${box(0, 0, cw, cd, 0, 40, 'cafe-bx').replace('<i class="t"></i>', '<i class="t"><span>CAFÉ · RECEPTION</span></i>')}`;
    floor.appendChild(cafe);
    const entry = document.createElement('div');
    entry.className = 'entry';
    entry.innerHTML = '<b></b><span>›</span><span>›</span><span>›</span>' + (turned ? anc('lab', 50, 0, 12) : anc('lab', 0, 50, 6));
    floor.appendChild(entry);
    mount(entry, ovl, actors, { lab: 'Entry', labCls: turned ? 'plain ent' : 'plain ent side' });

    return {
        /** Applies new live states; a station that starts or stops play is rebuilt. */
        update() {
            shown.forEach((s) => {
                const b = built.get(s.id);
                const state = stateOf(s.id).state;
                if (state === b.state) {
                    const html = labelHTML(s, state);
                    if (b.html !== html) {
                        b.actor.lab.innerHTML = b.html = html;
                    }
                    return;
                }
                if ((state === 'in_use') !== (b.state === 'in_use') || (state === 'off') !== (b.state === 'off')) {
                    unmount(actors, b.actor);
                    b.el.remove();
                    build(s, b.index);
                } else {
                    b.state = state;
                    b.actor.lab.innerHTML = b.html = labelHTML(s, state);
                }
            });
        },
        filter(game) {
            filter = game;
            shown.forEach(dim);
        },
        select(id) {
            selected = id;
            shown.forEach(dim);
        },
        tick(t) {
            place(ovl, actors, t);
        },
    };
}

export function escape(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}
