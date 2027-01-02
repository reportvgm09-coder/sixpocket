// The owner's Charts page: a chart and a pivot table over the paid bills.
// The server sends the bills' lines once per range; everything else, from
// hiding café to swapping rows and columns, is worked out here.

const KINDS = [['Snooker', '#338ced'], ['Pool', '#e76624'], ['PS5', '#00a888'], ['Café', '#d28e05']];
const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const METHODS = ['Cash', 'UPI', 'Card', 'On credit', 'Two ways', 'Nothing to pay'];

const rupees = (paise) => '₹' + Math.round(paise / 100).toLocaleString('en-IN');
const hours = (minutes) => (Math.round(minutes / 6) / 10).toLocaleString('en-IN') + ' h';
const MEASURES = {
    takings: { label: 'Takings', format: rupees, unit: 100, tick: (v) => '₹' + short(v) },
    bills: { label: 'Bills', format: (n) => n.toLocaleString('en-IN'), unit: 1, tick: short },
    hours: { label: 'Hours played', format: hours, unit: 60, tick: (v) => short(v) + ' h' },
};
const DIMENSIONS = { day: 'Day', weekday: 'Weekday', hour: 'Hour paid', kind: 'Game or café', item: 'Table or item', category: 'Category', method: 'Paid by', staff: 'Staff' };
const VIEWS = [
    ['Busy hours', 'hour', 'weekday'],
    ['Best sellers', 'item', 'weekday', 'total'],
    ['How people pay', 'method', 'kind'],
    ['Staff', 'staff', 'method'],
];

function short(v) {
    return v >= 100000 ? +(v / 100000).toFixed(1) + 'L' : v >= 10000 ? +(v / 1000).toFixed(1) + 'K' : v.toLocaleString('en-IN');
}

// Names come from the club's own records: always set as text, never as HTML.
function h(tag, attrs = {}, ...children) {
    const svg = ['svg', 'g', 'rect', 'line', 'text', 'path'].includes(tag);
    const el = svg ? document.createElementNS('http://www.w3.org/2000/svg', tag) : document.createElement(tag);
    for (const [key, value] of Object.entries(attrs)) {
        if (key.startsWith('on')) el.addEventListener(key.slice(2), value);
        else if (value !== null && value !== undefined && value !== false) el.setAttribute(key, value === true ? '' : value);
    }
    el.append(...children.filter((c) => c !== null && c !== undefined));
    return el;
}

const date = (ymd) => new Date(ymd + 'T00:00:00Z');
const dayName = (ymd) => `${date(ymd).getUTCDate()} ${MONTHS[date(ymd).getUTCMonth()]}`;
const weekday = (ymd) => WEEKDAYS[(date(ymd).getUTCDay() + 6) % 7];
const hourName = (n) => `${n % 12 || 12} ${n < 12 ? 'AM' : 'PM'}`;

// A round top for the axis, with four steps or fewer.
function scale(max) {
    if (max <= 0) return { top: 1, step: 1 };
    const rough = max / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max(1, [1, 2, 2.5, 5, 10].find((n) => n * power >= rough) * power);
    return { top: Math.ceil(max / step) * step, step };
}

function insights(root, $wire) {
    const state = { range: 30, measure: 'takings', hidden: new Set(), rows: 'hour', cols: 'weekday', bucket: null, sort: null, data: null, asked: 0 };
    const $ = (name) => root.querySelector(`[data-${name}]`);
    const tip = $('tip');

    async function load() {
        const asked = ++state.asked;
        root.setAttribute('aria-busy', 'true');
        try {
            const data = await $wire.insights(state.range);
            if (asked !== state.asked) return;
            state.data = data;
            $('problem').hidden = true;
            draw();
        } catch {
            if (asked === state.asked) $('problem').hidden = false;
        } finally {
            if (asked === state.asked) root.removeAttribute('aria-busy');
        }
    }

    const perBucket = () => (state.data.days.length > 31 ? 7 : 1);
    const bucketOf = (row) => Math.floor(row[0] / perBucket());
    const shown = () => state.data.rows.filter((row) => !state.hidden.has(row[2]));

    // A bill with table time and food is one bill, however it is grouped.
    function total(rows) {
        if (state.measure === 'bills') return new Set(rows.map((row) => row[6])).size;
        const at = state.measure === 'hours' ? 8 : 7;
        return rows.reduce((sum, row) => sum + row[at], 0);
    }

    function bucketName(b) {
        const { days } = state.data;
        const size = perBucket();
        const first = days[b * size];
        const last = days[Math.min(days.length, (b + 1) * size) - 1];
        return first === last ? `${weekday(first)} ${dayName(first)}` : `${dayName(first)} to ${dayName(last)}`;
    }

    function draw() {
        controls();
        chart();
        pivot();
    }

    function group(el, options, current, pick) {
        el.replaceChildren(...options.map(([key, label]) => h('button', {
            type: 'button', class: 'sp-chip', 'aria-pressed': String(key === current), onclick: () => pick(key),
        }, label)));
    }

    function controls() {
        const active = root.contains(document.activeElement) && document.activeElement.dataset.key;
        group($('ranges'), [[7, '7 days'], [30, '30 days'], [90, '90 days']], state.range, (key) => {
            Object.assign(state, { range: key, bucket: null });
            controls();
            load();
        });
        group($('measures'), Object.entries(MEASURES).map(([key, m]) => [key, m.label]), state.measure, (key) => {
            state.measure = key;
            state.data ? draw() : controls();
        });
        $('legend').replaceChildren(...KINDS.map(([kind, color]) => h('button', {
            type: 'button', class: 'sp-key', 'aria-pressed': String(!state.hidden.has(kind)),
            onclick: () => {
                state.hidden.has(kind) ? state.hidden.delete(kind) : state.hidden.add(kind);
                if (state.hidden.size === KINDS.length) state.hidden.clear();
                state.data ? draw() : controls();
            },
        }, h('i', { style: `background:${color}` }), kind)));
        for (const name of ['rows', 'cols']) {
            $(name).value = state[name];
        }
        $('views').replaceChildren(...VIEWS.map(([label, rows, cols, sort = null]) => h('button', {
            type: 'button', class: 'sp-chip', 'aria-pressed': String(state.rows === rows && state.cols === cols),
            onclick: () => { Object.assign(state, { rows, cols, sort }); controls(); if (state.data) pivot(); },
        }, label)));
        // Redrawing replaces the buttons: keep the keyboard where it was.
        if (active) root.querySelector(`[data-key="${CSS.escape(active)}"]`)?.focus();
        root.querySelectorAll('.sp-chip, .sp-key').forEach((b) => { b.dataset.key = b.parentElement.className + b.textContent; });
    }

    function chart() {
        const measure = MEASURES[state.measure];
        const rows = shown();
        const count = Math.ceil(state.data.days.length / perBucket());
        const buckets = Array.from({ length: count }, () => []);
        rows.forEach((row) => buckets[bucketOf(row)].push(row));
        const totals = buckets.map(total);

        $('total').textContent = measure.format(total(rows));
        $('total-label').textContent = `${measure.label}, last ${state.range} days`;

        const box = $('chart');
        const width = Math.max(260, box.clientWidth);
        const [height, left, top, bottom] = [230, 46, 12, 24];
        const { top: max, step } = scale(Math.max(...totals) / measure.unit);
        const y = (v) => top + (height - top - bottom) * (1 - v / measure.unit / max);
        const slot = (width - left) / count;
        const bar = Math.min(24, Math.max(3, slot - 2));
        const svg = h('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'group', 'aria-label': `${measure.label} by ${perBucket() > 1 ? 'week' : 'day'}` });

        for (let v = 0; v <= max + step / 2; v += step) {
            const at = y(v * measure.unit);
            svg.append(h('line', { x1: left, x2: width, y1: at, y2: at, class: v ? 'sp-grid-line' : 'sp-axis-line' }),
                h('text', { x: left - 8, y: at + 4, 'text-anchor': 'end' }, measure.tick(v)));
        }

        const every = Math.ceil(count / Math.max(2, Math.floor((width - left) / 62)));
        buckets.forEach((inside, b) => {
            const x = left + slot * b + (slot - bar) / 2;
            // Bills can't be stacked: one bill can hold both a game and food.
            const parts = state.measure === 'bills'
                ? [['Bills', '#fa026b', totals[b]]]
                : KINDS.filter(([kind]) => !state.hidden.has(kind)).map(([kind, color]) => [kind, color, total(inside.filter((row) => row[2] === kind))]);
            const details = [[measure.label, null, totals[b]], ...(parts.length > 1 ? parts : [])];
            const column = h('g', {
                class: 'sp-column', tabindex: 0, role: 'button', 'aria-pressed': String(state.bucket === b), 'data-key': `column-${b}`,
                'aria-label': `${bucketName(b)}: ${details.map(([name, , v]) => `${name} ${measure.format(v)}`).join(', ')}`,
                onpointermove: (e) => show(e, b, details), onpointerleave: hide,
                onfocus: () => show(null, b, details, left + slot * (b + 0.5)), onblur: hide,
                onclick: () => choose(b),
                onkeydown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(b); } },
            }, h('rect', { x: left + slot * b, y: top, width: slot, height: height - top - bottom, class: 'sp-hit' }));

            let base = 0;
            const drawn = parts.filter(([, , v]) => v > 0);
            drawn.forEach(([, color, v], i) => {
                const end = i === drawn.length - 1;
                const from = y(base) - (i ? 2 : 0);
                const to = Math.min(from - 1, y(base + v));
                const r = end ? Math.min(4, bar / 2, from - to) : 0;
                column.append(h('path', { fill: color, d: `M${x} ${from}V${to + r}Q${x} ${to} ${x + r} ${to}H${x + bar - r}Q${x + bar} ${to} ${x + bar} ${to + r}V${from}Z` }));
                base += v;
            });
            if (state.bucket !== null && state.bucket !== b) column.classList.add('sp-dim');
            svg.append(column);
            if (b % every === 0 && left + slot * (b + 0.5) < width - 16) {
                svg.append(h('text', { x: left + slot * (b + 0.5), y: height - 6, 'text-anchor': 'middle' }, dayName(state.data.days[b * perBucket()])));
            }
        });

        const focused = box.contains(document.activeElement) && document.activeElement.dataset.key;
        box.replaceChildren(svg);
        if (focused) box.querySelector(`[data-key="${focused}"]`)?.focus();
        $('empty').hidden = rows.length > 0;
    }

    function choose(b) {
        state.bucket = state.bucket === b ? null : b;
        chart();
        pivot();
    }

    function show(event, b, details, x) {
        const measure = MEASURES[state.measure];
        const colors = Object.fromEntries(KINDS);
        tip.replaceChildren(h('b', {}, bucketName(b)), ...details.map(([name, , v], i) => h('span', {},
            i ? h('i', { style: `background:${colors[name]}` }) : null, h('strong', {}, measure.format(v)), ` ${name}`)));
        tip.hidden = false;
        const box = $('chart').getBoundingClientRect();
        const at = x ?? event.clientX - box.left;
        tip.style.left = `${Math.max(0, Math.min(box.width - tip.offsetWidth, at + (at > box.width / 2 ? -tip.offsetWidth - 14 : 14)))}px`;
    }

    function hide() {
        tip.hidden = true;
    }

    const keyOf = {
        day: (row) => row[0], weekday: (row) => WEEKDAYS.indexOf(weekday(state.data.days[row[0]])),
        hour: (row) => (row[1] < 6 ? row[1] + 24 : row[1]), // after midnight is still last night
        kind: (row) => KINDS.findIndex(([kind]) => kind === row[2]), item: (row) => row[3], category: (row) => row[9],
        method: (row) => METHODS.indexOf(row[4]), staff: (row) => row[5],
    };
    const nameOf = {
        day: (k) => `${weekday(state.data.days[k])} ${dayName(state.data.days[k])}`, weekday: (k) => WEEKDAYS[k], hour: (k) => hourName(k % 24),
        kind: (k) => KINDS[k][0], item: (k) => k, category: (k) => k, method: (k) => METHODS[k], staff: (k) => k,
    };

    function pivot() {
        const measure = MEASURES[state.measure];
        const rows = shown().filter((row) => state.bucket === null || bucketOf(row) === state.bucket);
        const [rowKey, colKey] = [keyOf[state.rows], keyOf[state.cols]];
        const cells = new Map();
        const add = (r, c, row) => {
            const key = JSON.stringify([r, c]);
            cells.has(key) ? cells.get(key).push(row) : cells.set(key, [row]);
        };
        rows.forEach((row) => {
            const [r, c] = [rowKey(row), colKey(row)];
            add(r, c, row);
            add(r, null, row);
            add(null, c, row);
        });
        const totals = new Map([...cells].map(([key, inside]) => [key, total(inside)]));
        const value = (r, c) => totals.get(JSON.stringify([r, c])) ?? 0;
        const natural = (a, b) => (typeof a === 'number' ? a - b : a.localeCompare(b, 'en', { numeric: true }));
        const cols = [...new Set(rows.map(colKey))].sort(natural);
        const lines = [...new Set(rows.map(rowKey))].sort(natural);
        // state.sort: null for the usual order, 'total', or a column's key.
        if (state.sort !== null) {
            const by = state.sort === 'total' ? null : state.sort.key;
            lines.sort((a, b) => value(b, by) - value(a, by));
        }

        $('chosen').replaceChildren(...(state.bucket === null ? [] : [h('button', {
            type: 'button', class: 'sp-chip', 'aria-pressed': 'true', 'aria-label': `Only ${bucketName(state.bucket)}. Show all days`, onclick: () => choose(state.bucket),
        }, `${bucketName(state.bucket)} ✕`)]));

        const table = $('table');
        if (!rows.length) {
            table.replaceChildren();
            $('pivot-empty').hidden = false;
            return;
        }
        $('pivot-empty').hidden = true;

        const most = Math.max(...lines.flatMap((r) => cols.map((c) => value(r, c))), 1);
        const text = (v) => (v ? measure.format(v) : '–');
        const sorter = (label, sort, on) => h('th', { scope: 'col', 'aria-sort': on ? (sort === null ? 'ascending' : 'descending') : null },
            h('button', { type: 'button', 'data-key': `sort-${label}`, onclick: () => { state.sort = sort; pivot(); } }, label, h('span', { 'aria-hidden': 'true' }, on ? (sort === null ? ' ↑' : ' ↓') : '')));
        const focused = table.contains(document.activeElement) && document.activeElement.dataset.key;

        table.replaceChildren(
            h('caption', {}, `${measure.label} by ${DIMENSIONS[state.rows].toLowerCase()} and ${DIMENSIONS[state.cols].toLowerCase()}`),
            h('thead', {}, h('tr', {},
                sorter(DIMENSIONS[state.rows], null, state.sort === null),
                ...cols.map((c) => sorter(nameOf[state.cols](c), { key: c }, state.sort?.key === c)),
                sorter('Total', 'total', state.sort === 'total'))),
            h('tbody', {}, ...lines.map((r) => h('tr', {},
                h('th', { scope: 'row' }, nameOf[state.rows](r)),
                ...cols.map((c) => h('td', { style: value(r, c) > 0 ? `background:rgb(51 140 237 / ${(0.06 + 0.5 * value(r, c) / most).toFixed(3)})` : null }, text(value(r, c)))),
                h('td', { class: 'sp-sum' }, text(value(r, null)))))),
            h('tfoot', {}, h('tr', {}, h('th', { scope: 'row' }, 'Total'), ...cols.map((c) => h('td', {}, text(value(null, c)))), h('td', { class: 'sp-sum' }, text(total(rows))))),
        );
        if (focused) table.querySelector(`[data-key="${CSS.escape(focused)}"]`)?.focus();
        $('both').hidden = state.measure !== 'bills';
    }

    for (const name of ['rows', 'cols']) {
        $(name).append(...Object.entries(DIMENSIONS).map(([key, label]) => h('option', { value: key }, label)));
        $(name).addEventListener('change', (e) => {
            const other = name === 'rows' ? 'cols' : 'rows';
            if (state[other] === e.target.value) state[other] = state[name]; // the same on both sides: swap them
            state[name] = e.target.value;
            state.sort = null;
            controls();
            if (state.data) pivot();
        });
    }
    $('swap').addEventListener('click', () => {
        Object.assign(state, { rows: state.cols, cols: state.rows, sort: null });
        controls();
        if (state.data) pivot();
    });
    $('retry').addEventListener('click', load);

    let width = 0;
    new ResizeObserver(([entry]) => {
        if (state.data && Math.abs(entry.contentRect.width - width) > 1) chart();
        width = entry.contentRect.width;
    }).observe($('chart'));

    controls();
    load();
    setInterval(() => { if (!document.hidden) load(); }, 5 * 60 * 1000);
}

window.sixPocketInsights = insights;

// The dashboard's game clocks tick here between refreshes, on the server's
// time: a tablet whose own clock is wrong still shows the right length.
let served = null;
let ahead = 0;
setInterval(() => {
    const now = document.querySelector('[data-now]')?.dataset.now;
    if (!now || document.hidden) return;
    if (now !== served) {
        served = now;
        ahead = Number(now) - Date.now();
    }
    for (const el of document.querySelectorAll('[data-since]')) {
        const s = Math.max(0, Math.floor((Date.now() + ahead) / 1000) - el.dataset.since);
        el.textContent = `${Math.floor(s / 3600)}:${String(Math.floor(s / 60) % 60).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
    }
}, 1000);
