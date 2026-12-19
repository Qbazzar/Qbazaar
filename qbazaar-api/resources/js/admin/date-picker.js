// Admin date picker. One shared popover is built on first use; nothing else runs until then.
// Values stay ISO strings in hidden inputs, so forms and validation are untouched.
const pad = (n) => String(n).padStart(2, '0');
const mk = (y, m, d) => new Date(y, m, d);
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parse = (s) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? mk(+m[1], m[2] - 1, +m[3]) : null;
};
const addDays = (d, n) => mk(d.getFullYear(), d.getMonth(), d.getDate() + n);
const addMonths = (d, n) => {
    const t = mk(d.getFullYear(), d.getMonth() + n, 1);
    t.setDate(Math.min(d.getDate(), mk(t.getFullYear(), t.getMonth() + 1, 0).getDate()));
    return t;
};
const esc = (s) => String(s).replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`);
// Saturday-first week: Qatar's working week.
const weekPos = (d) => (d.getDay() + 1) % 7;

const BTN = 'rounded-lg px-3 py-1.5 text-xs font-semibold text-ink-500 transition hover:bg-cream-200 hover:text-ink-900';
const NAV = 'grid size-8 place-items-center rounded-lg text-ink-700 transition hover:bg-cream-200';
const SEL = 'rounded-lg border border-ink-200 bg-cream-50 px-2 py-1.5 text-sm tabular-nums outline-hidden focus:border-coral-600 focus:ring-2 focus:ring-coral-600/25';
const CHEV = (d) => `<svg class="size-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="${d}"/></svg>`;

const cfgs = new WeakMap();
let S = null;
let pop = null;

function cfg(root) {
    if (!cfgs.has(root)) {
        const lang = root.dataset.dpLang || 'en';
        let t = {};
        try { t = JSON.parse(root.dataset.dpT || '{}'); } catch (e) { /* keep defaults */ }
        cfgs.set(root, {
            mode: root.dataset.dpMode || 'date',
            min: root.dataset.dpMin || '',
            max: root.dataset.dpMax || '',
            lang, t,
            // Gregorian calendar and Western digits, whatever the locale prefers.
            loc: `${lang}-u-ca-gregory-nu-latn`,
            fmts: {},
            inputs: [...root.querySelectorAll('[data-dp-input]')],
            trigs: [...root.querySelectorAll('[data-dp-trigger]')],
        });
    }
    return cfgs.get(root);
}

const fmt = (c, opts) => (c.fmts[JSON.stringify(opts)] ||= new Intl.DateTimeFormat(c.loc, opts));
const monthStyle = (c) => (c.lang === 'ar' ? 'long' : 'short');
const timeOf = (v) => (/[T ]\d{2}:\d{2}/.test(v || '') ? v.slice(11, 16) : '00:00');

function paint(root) {
    const c = cfg(root);
    c.inputs.forEach((inp, i) => {
        const d = parse(inp.value);
        const text = d
            ? fmt(c, { day: 'numeric', month: monthStyle(c), year: 'numeric' }).format(d) + (c.mode === 'datetime' ? `  ${timeOf(inp.value)}` : '')
            : c.t.placeholder || '';
        const el = c.trigs[i].querySelector('[data-dp-text]');
        el.textContent = text;
        el.classList.toggle('text-ink-500', !d);
    });
}

function setVal(i, date, time) {
    const { cfg: c } = S;
    const inp = c.inputs[i];
    inp.value = date ? (c.mode === 'datetime' ? `${date}T${time || '00:00'}` : date) : '';
    inp.dispatchEvent(new Event('change', { bubbles: true }));
    paint(S.root);
}

function disabled(c, k) {
    return (c.min && k < c.min) || (c.max && k > c.max);
}

function bounds() {
    const { cfg: c, pend, hover } = S;
    const [a, b] = c.inputs.map((x) => x.value.slice(0, 10));
    let s = pend || a;
    let e = pend ? hover : b;
    if (s && e && e < s) [s, e] = [e, s];
    return [s, e];
}

function cell(day, cur, today, s, e) {
    const { cfg: c } = S;
    const k = iso(day);
    const range = c.mode === 'range';
    const off = disabled(c, k);
    const picked = range ? k === s || k === e : k === c.inputs[0].value.slice(0, 10);
    const band = range && s && e && k > s && k < e;
    let cls = 'h-9 w-full text-sm tabular-nums transition ';
    if (picked) {
        const edge = range && s !== e ? (k === s ? 'rounded-s-lg' : 'rounded-e-lg') : 'rounded-lg';
        cls += `bg-coral font-bold text-white ${edge}`;
    } else if (band) {
        cls += 'bg-coral-soft text-coral-700';
    } else {
        cls += `rounded-lg ${day.getMonth() === cur.getMonth() ? 'text-ink-900' : 'text-ink-500/55'}`;
        if (!off) cls += ' hover:bg-cream-200';
    }
    if (k === today && !picked) cls += ' ring-1 ring-inset ring-coral';
    if (off) cls += ' cursor-not-allowed opacity-35';
    const label = fmt(c, { dateStyle: 'full' }).format(day);
    return `<button type="button" role="gridcell" class="${cls}" data-d="${k}" aria-label="${esc(label)}" aria-selected="${picked}"${off ? ' aria-disabled="true"' : ''}${k === iso(S.cursor) ? ' data-c tabindex="0"' : ' tabindex="-1"'}>${day.getDate()}</button>`;
}

function daysBody() {
    const { cfg: c, cursor } = S;
    const first = mk(cursor.getFullYear(), cursor.getMonth(), 1);
    const start = addDays(first, -weekPos(first));
    const today = iso(new Date());
    const [s, e] = bounds();
    const sat = mk(2024, 0, 6);
    const style = c.lang === 'ar' ? 'narrow' : 'short';
    const head = [0, 1, 2, 3, 4, 5, 6].map((n) => `<span role="columnheader" class="grid h-8 place-items-center text-xs font-semibold text-ink-500">${esc(fmt(c, { weekday: style }).format(addDays(sat, n)))}</span>`).join('');
    let rows = '';
    for (let r = 0; r < 6; r++) {
        const cells = [0, 1, 2, 3, 4, 5, 6].map((n) => cell(addDays(start, r * 7 + n), cursor, today, s, e)).join('');
        rows += `<div role="row" class="grid grid-cols-7 gap-y-0.5">${cells}</div>`;
    }
    return `<div role="grid"><div role="row" class="grid grid-cols-7">${head}</div>${rows}</div>`;
}

function gridBody(items) {
    const cls = 'h-14 rounded-lg text-sm font-semibold tabular-nums transition';
    return `<div class="grid grid-cols-3 gap-1.5">${items.map((it) => `<button type="button" class="${cls} ${it.on ? 'bg-coral text-white' : 'text-ink-900 hover:bg-cream-200'}" ${it.attr}${it.cur ? ' data-c' : ''}>${esc(it.text)}</button>`).join('')}</div>`;
}

function monthsBody() {
    const { cfg: c, cursor } = S;
    const items = [...Array(12).keys()].map((m) => ({
        text: fmt(c, { month: monthStyle(c) }).format(mk(2024, m, 1)),
        attr: `data-m="${m}"`, cur: m === cursor.getMonth(), on: m === cursor.getMonth(),
    }));
    return gridBody(items);
}

function yearsBody() {
    const y0 = Math.floor(S.cursor.getFullYear() / 12) * 12;
    const items = [...Array(12).keys()].map((n) => ({
        text: String(y0 + n), attr: `data-y="${y0 + n}"`,
        cur: y0 + n === S.cursor.getFullYear(), on: y0 + n === S.cursor.getFullYear(),
    }));
    return gridBody(items);
}

function titleText() {
    const { cfg: c, cursor, view } = S;
    if (view === 'years') {
        const y0 = Math.floor(cursor.getFullYear() / 12) * 12;
        return `${y0} – ${y0 + 11}`;
    }
    return fmt(c, view === 'months' ? { year: 'numeric' } : { month: 'long', year: 'numeric' }).format(cursor);
}

function timeRow() {
    const { cfg: c } = S;
    if (c.mode !== 'datetime') return '';
    const cur = timeOf(c.inputs[0].value);
    const [h, m] = cur.split(':').map(Number);
    const opts = (n, step, now, name) => {
        const vals = new Set([...Array(Math.ceil(n / step)).keys()].map((x) => x * step));
        vals.add(now);
        return [...vals].sort((a, b) => a - b).map((v) => `<option value="${v}"${v === now ? ' selected' : ''}>${pad(v)}</option>`).join('');
    };
    return `<div dir="ltr" class="mt-2 flex items-center justify-center gap-2 border-t border-ink-200 pt-3"><select data-t="h" class="${SEL}" aria-label="${esc(c.t.hour)}">${opts(24, 1, h)}</select><span class="font-bold text-ink-500">:</span><select data-t="m" class="${SEL}" aria-label="${esc(c.t.minute)}">${opts(60, 5, m)}</select></div>`;
}

function presets() {
    const { cfg: c } = S;
    if (c.mode !== 'range') return '';
    const chip = (k) => `<button type="button" data-p="${k}" class="rounded-lg bg-cream-200 px-2.5 py-1 text-xs font-semibold text-ink-700 transition hover:bg-coral-soft hover:text-coral-700">${esc(c.t[k])}</button>`;
    return `<div class="mb-3 flex flex-wrap gap-1.5 border-b border-ink-200 pb-3">${['last_7d', 'last_30d', 'this_month', 'last_month'].map(chip).join('')}</div>`;
}

function render(focus = '[data-c]') {
    const { cfg: c, view } = S;
    const body = { days: daysBody, months: monthsBody, years: yearsBody }[view]();
    const done = c.mode === 'datetime' ? `<button type="button" data-a="done" class="rounded-lg bg-coral-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-coral-700">${esc(c.t.done)}</button>` : '';
    pop.innerHTML = `${presets()}<div class="mb-2 flex items-center justify-between gap-1"><button type="button" data-a="prev" class="${NAV}" aria-label="${esc(c.t.prev)}">${CHEV('m15 18-6-6 6-6')}</button><button type="button" data-a="title" class="rounded-lg px-2.5 py-1 text-sm font-bold text-ink-900 transition hover:bg-cream-200" aria-live="polite">${esc(titleText())}</button><button type="button" data-a="next" class="${NAV}" aria-label="${esc(c.t.next)}">${CHEV('m9 18 6-6-6-6')}</button></div><div class="h-60">${body}</div>${timeRow()}<div class="mt-2 flex items-center justify-between border-t border-ink-200 pt-2"><div class="flex gap-1"><button type="button" data-a="today" class="${BTN}">${esc(c.t.today)}</button><button type="button" data-a="clear" class="${BTN}">${esc(c.t.clear)}</button></div>${done}</div>`;
    if (focus) pop.querySelector(focus)?.focus();
}

function place() {
    if (!S) return;
    const r = S.trig.getBoundingClientRect();
    const w = pop.offsetWidth;
    const h = pop.offsetHeight;
    const rtl = getComputedStyle(pop).direction === 'rtl';
    let left = rtl ? r.right - w : r.left;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
    const below = r.bottom + 6;
    const flip = below + h > window.innerHeight - 8 && r.top - h - 6 > 8;
    pop.style.left = `${left}px`;
    pop.style.top = `${Math.max(8, flip ? r.top - h - 6 : below)}px`;
}

function close(refocus) {
    if (!S) return;
    const { trig } = S;
    trig.setAttribute('aria-expanded', 'false');
    pop.remove();
    document.removeEventListener('mousedown', outside, true);
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', place, true);
    S = null;
    if (refocus) trig.focus();
}

function outside(e) {
    if (!pop.contains(e.target) && !S.root.contains(e.target)) close(false);
}

function open(trig) {
    const root = trig.closest('[data-dp]');
    if (S && S.trig === trig) return close(true);
    close(false);
    const c = cfg(root);
    const i = c.trigs.indexOf(trig);
    const today = new Date();
    let cursor = parse(c.inputs[i].value) || parse(c.inputs[0].value) || today;
    const k = iso(cursor);
    if (c.min && k < c.min) cursor = parse(c.min);
    if (c.max && k > c.max) cursor = parse(c.max);
    S = { root, cfg: c, trig, i, view: 'days', cursor, hover: '', pend: '' };
    pop ||= buildPop();
    pop.dir = document.documentElement.dir || 'ltr';
    pop.setAttribute('aria-label', document.querySelector(`label[for="${trig.id}"]`)?.textContent.replace('*', '').trim() || '');
    document.body.append(pop);
    trig.setAttribute('aria-expanded', 'true');
    render();
    place();
    document.addEventListener('mousedown', outside, true);
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
}

function buildPop() {
    const el = document.createElement('div');
    el.setAttribute('role', 'dialog');
    el.className = 'fixed z-50 w-72 rounded-2xl border border-ink-200 bg-cream-100 p-3 text-ink-900 shadow-[0_12px_28px_-10px_rgb(0_0_0/0.2)]';
    el.addEventListener('click', onClick);
    el.addEventListener('keydown', onKey);
    el.addEventListener('change', onTime);
    el.addEventListener('mouseover', (e) => {
        const k = e.target.closest('[data-d]')?.dataset.d;
        if (S?.pend && k && k !== S.hover) { S.hover = k; render(null); }
    });
    return el;
}

function commitRange(a, b) {
    const [s, e] = a <= b ? [a, b] : [b, a];
    setVal(0, s);
    setVal(1, e);
    S.pend = '';
}

function pick(k) {
    const { cfg: c } = S;
    if (disabled(c, k)) return;
    S.cursor = parse(k);
    if (c.mode === 'range') {
        if (!S.pend) { S.pend = k; S.hover = k; return render(); }
        commitRange(S.pend, k);
        return close(true);
    }
    setVal(0, k, timeOf(c.inputs[0].value));
    if (c.mode === 'date') return close(true);
    render();
}

function preset(p) {
    const t = new Date();
    const ranges = {
        last_7d: [addDays(t, -6), t],
        last_30d: [addDays(t, -29), t],
        this_month: [mk(t.getFullYear(), t.getMonth(), 1), t],
        last_month: [mk(t.getFullYear(), t.getMonth() - 1, 1), mk(t.getFullYear(), t.getMonth(), 0)],
    };
    const { cfg: c } = S;
    let [a, b] = ranges[p].map(iso);
    if (c.min && a < c.min) a = c.min;
    if (c.max && b > c.max) b = c.max;
    if (a > b) return;
    commitRange(a, b);
    close(true);
}

function nav(dir) {
    const { view, cursor } = S;
    S.cursor = view === 'days' ? addMonths(cursor, dir) : addMonths(cursor, dir * (view === 'months' ? 12 : 144));
    render('[data-a="' + (dir < 0 ? 'prev' : 'next') + '"]');
}

function action(a) {
    const { cfg: c } = S;
    if (a === 'prev') return nav(-1);
    if (a === 'next') return nav(1);
    if (a === 'title') { S.view = S.view === 'days' ? 'months' : 'years'; return render(); }
    if (a === 'done') return close(true);
    if (a === 'clear') {
        c.inputs.forEach((_, i) => setVal(i, ''));
        return close(true);
    }
    const k = iso(new Date());
    if (c.mode === 'range') return disabled(c, k) ? close(true) : (commitRange(k, k), close(true));
    S.cursor = new Date();
    if (disabled(c, k)) return render();
    pick(k);
}

function onClick(e) {
    const t = e.target.closest('button');
    if (!t || !S) return;
    const d = t.dataset;
    if (d.d) pick(d.d);
    else if (d.a) action(d.a);
    else if (d.p) preset(d.p);
    else if (d.m) { S.cursor = mk(S.cursor.getFullYear(), +d.m, 1); S.view = 'days'; render(); }
    else if (d.y) { S.cursor = mk(+d.y, S.cursor.getMonth(), 1); S.view = 'months'; render(); }
}

function onTime(e) {
    if (!e.target.dataset.t) return;
    const { cfg: c } = S;
    const cur = c.inputs[0].value.slice(0, 10) || iso(S.cursor);
    const h = pop.querySelector('[data-t="h"]').value;
    const m = pop.querySelector('[data-t="m"]').value;
    setVal(0, cur, `${pad(h)}:${pad(m)}`);
}

function move(e) {
    const rtl = pop.dir === 'rtl';
    const h = rtl ? -1 : 1;
    const { view, cursor } = S;
    const unit = { days: 1, months: 1, years: 12 }[view];
    const row = { days: 7, months: 3, years: 3 }[view];
    const step = { ArrowRight: h, ArrowLeft: -h, ArrowDown: row, ArrowUp: -row }[e.key];
    if (step === undefined) {
        if (view !== 'days') return false;
        const from = { Home: -weekPos(cursor), End: 6 - weekPos(cursor), PageUp: 0, PageDown: 0 }[e.key];
        if (from === undefined) return false;
        S.cursor = e.key.startsWith('Page') ? addMonths(cursor, (e.key === 'PageUp' ? -1 : 1) * (e.shiftKey ? 12 : 1)) : addDays(cursor, from);
    } else {
        S.cursor = view === 'days' ? addDays(cursor, step) : addMonths(cursor, step * unit);
    }
    return true;
}

function onKey(e) {
    if (!S) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); return close(true); }
    if (e.key === 'Tab') {
        const f = [...pop.querySelectorAll('button:not([tabindex="-1"]), select')];
        const last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); f[0].focus(); }
        return;
    }
    if (!e.target.closest('[data-d], [data-m], [data-y]') || !move(e)) return;
    e.preventDefault();
    render();
}

function onTrigClick(e) {
    const t = e.target.closest('[data-dp-trigger]');
    if (t) open(t);
}

function guardSubmit(form) {
    form.addEventListener('submit', (e) => {
        const empty = [...form.querySelectorAll('[data-dp-input][required]')].find((i) => !i.value);
        if (!empty) return;
        e.preventDefault();
        const c = cfg(empty.closest('[data-dp]'));
        c.trigs[c.inputs.indexOf(empty)].focus();
    });
}

function init() {
    const roots = [...document.querySelectorAll('[data-dp]')];
    roots.forEach(paint);
    new Set(roots.map((r) => r.closest('form')).filter(Boolean)).forEach(guardSubmit);
    document.addEventListener('click', onTrigClick);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
