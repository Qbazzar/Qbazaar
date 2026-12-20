// Inventory sweep: every interactive element of the reference behaviour inventories that no scenario, flow or
// mapped component covers is paired with its twin on the target (same text, same label, same role and order)
// and compared in every state. Elements that change state when clicked are clicked on both sides and compared again.
const { openSide, closeSide, SESSION_LOST } = require('./sides');
const { UnitComparer } = require('./unit');
const { loadStreams, navigationFlows, usedIds } = require('./spec');
const { loadScenarios } = require('../scenarios');
const { selectPages, writeSkipReason, liveDataSkipReason } = require('./pages');
const targets = require('../targets.json');
const twinSelectors = require('../twins.json').sweep;
const { NEEDS_LOGIN } = require('./config');
const { open: browserOpen, ensureBrowser } = require('./browser');

const SWEEP_KINDS = new Set(['button', 'link', 'tab', 'toggle/switch', 'checkbox/radio', 'accordion', 'dropdown/select', 'input', 'chip/pill', 'card', 'pagination', 'menu']);
// A missing counterpart is only a finding for controls a person operates, not for data cards or paging.
const REQUIRED_KINDS = new Set(['tab', 'toggle/switch', 'checkbox/radio', 'accordion', 'dropdown/select', 'input']);
const ACCORDION_MAX_WIDTH = 1000;
const STATE_CHANGING = new Set(['tab', 'checkbox/radio', 'accordion', 'toggle/switch']);
const ROLE_SELECTORS = {
  tab: '[role=tab], button, a', 'toggle/switch': '[role=switch], input[type=checkbox], button[aria-pressed]', 'checkbox/radio': 'input[type=radio], input[type=checkbox], [role=radio], [role=checkbox], label',
  accordion: 'summary, button[aria-expanded]', 'dropdown/select': 'select, [role=combobox], button[aria-haspopup]', input: 'input, textarea, select', menu: 'button[aria-haspopup], [role=menuitem]',
};
const SETTLE_MS = 450;
const CLICK_TIMEOUT_MS = 2500;

// Reference page: what the element says and which kind of twin it needs.
function describeElement({ selector, roleSelector, kind }) {
  const norm = (t) => (t || '').trim().replace(/\s+/g, ' ').toLowerCase();
  const shown = (n) => {
    const r = n.getBoundingClientRect();
    const pinned = (() => { for (let p = n; p; p = p.parentElement) if (getComputedStyle(p).position === 'fixed') return true; return false; })();
    const withinY = pinned ? r.bottom > 0 && r.top < innerHeight : r.bottom + scrollY > 0 && r.top + scrollY < Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
    return r.width > 0 && r.height > 0 && r.right > 0 && r.left < innerWidth && withinY;
  };
  const el = [...document.querySelectorAll(selector)].find(shown);
  if (!el) return null;
  document.querySelectorAll('[data-pgf]').forEach((n) => n.removeAttribute('data-pgf'));
  el.setAttribute('data-pgf', '1');
  const landmark = el.closest('header, footer, aside, nav, main');
  const peers = roleSelector ? [...(landmark || document.body).querySelectorAll(roleSelector)].filter((n) => n.getBoundingClientRect().width > 0) : [];
  const caption = el.closest('label') ? norm(el.closest('label').innerText) : '';
  const box = el.getBoundingClientRect();
  // A wrapper around a field (a label holding a glyph and an input) has no text of its own: the target finds it
  // through the field it holds.
  const fields = el.matches('input, textarea, select') ? [] : [...el.querySelectorAll('input, textarea, select')];
  const field = fields.length === 1 ? fields[0] : null;
  // Selected: an ARIA state, or the one sibling painted apart from its peers (the prototype's current page chip).
  const paint = (n) => getComputedStyle(n).backgroundColor;
  const siblings = el.parentElement ? [...el.parentElement.children].filter((n) => n !== el && n.tagName === el.tagName) : [];
  const ariaOn = ['aria-current', 'aria-selected', 'aria-pressed'].some((a) => el.getAttribute(a) && el.getAttribute(a) !== 'false');
  const paintedApart = siblings.length >= 2 && siblings.every((n) => paint(n) === paint(siblings[0])) && paint(siblings[0]) !== paint(el);
  // A radio or checkbox the prototype draws as a bare ring inside its label, with no input: like a native one, its
  // twin is the target's control (or the box painted for it), not the label that names it.
  const drawnToggle = () => {
    if (kind !== 'checkbox/radio' || el.tagName === 'INPUT' || !el.closest('label') || norm(el.textContent)) return false;
    const s = getComputedStyle(el);
    return box.width >= 8 && box.width <= 48 && Math.abs(box.width - box.height) <= 4 && (parseFloat(s.borderTopWidth) > 0 || s.backgroundColor !== 'rgba(0, 0, 0, 0)');
  };
  return {
    field: field ? { placeholder: norm(field.placeholder), label: norm(field.getAttribute('aria-label')) } : null,
    // Headings or copy inside: the element is a block of content (a tab's panel), not a control.
    content: Boolean(el.querySelector('h1, h2, h3, h4, h5, h6, p')),
    selected: ariaOn || paintedApart,
    fingerprint: el.outerHTML.slice(0, 160),
    // The prototype numbers its template nodes per layout: at another width an inventory id can name an icon.
    icon: Boolean(el.closest('svg')),
    toggle: (el.tagName === 'INPUT' && ['checkbox', 'radio'].includes(el.type)) || drawnToggle(),
    text: norm(el.innerText || el.value || el.placeholder).slice(0, 60) || caption.slice(0, 60),
    label: norm(el.getAttribute('aria-label') || el.getAttribute('title') || el.getAttribute('placeholder')),
    landmark: landmark ? landmark.tagName.toLowerCase() : 'body',
    // -1 when the element is not one of its kind's controls (a styled div acting as a toggle); the target then
    // pairs by where it sits on the page (findTwin).
    ordinal: peers.findIndex((n) => n === el || n.contains(el) || el.contains(n)),
    centre: { x: box.left + box.width / 2, y: box.top + scrollY + box.height / 2 },
  };
}

// Target page: the twin by text or label first, else by position among the same kind of control. A reference
// element that is not one of those controls has no place in their order: the control nearest to where it sits is
// its twin (a list card's heart, not the first filter checkbox of the page). A native checkbox or radio of the
// reference pairs with the control itself (or the box painted for a hidden one), not with the label that names it.
// A wrapper around a field pairs with the target's box around the same field (its placeholder or name), not with
// the bare input. A page chip pairs with a chip in the same state: the prototype's current page is 3, the target's
// is 1, so the reference's inactive "1" is compared with an inactive target chip. When the target shows no chip in
// that state (one page of live data holds only the current chip), there is nothing like it to compare.
// Returns the twin's markup for the finding note, null when the only twin is in another state, or false.
function findTwin({ text, label, landmark, ordinal, centre, roleSelector, clickable, toggle, field, selected, kind, twinSelector }) {
  const norm = (t) => (t || '').trim().replace(/\s+/g, ' ').toLowerCase();
  const visible = (n) => { const r = n.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(n).visibility !== 'hidden'; };
  const scope = landmark === 'body' ? document.body : document.querySelector(landmark) || document.body;
  const pool = [...scope.querySelectorAll(`${clickable}, ${roleSelector || clickable}`)].filter(visible);
  const named = (n) => [n.innerText, n.value, n.placeholder, n.getAttribute('aria-label'), n.getAttribute('title')].map((v) => norm(v).slice(0, 60));
  const byName = pool.filter((n) => (text && named(n).includes(text)) || (label && named(n).includes(label)));
  const byRole = roleSelector ? [...scope.querySelectorAll(roleSelector)].filter(visible) : [];
  const TOGGLES = 'input[type=checkbox], input[type=radio], [role=checkbox], [role=radio], [role=switch]';
  const controlOf = (n) => (n.matches(TOGGLES) ? n : n.control || n.querySelector(TOGGLES) || n);
  const paintedBox = (control) => {
    const r = control.getBoundingClientRect();
    if (r.width >= 4 && r.height >= 4 && getComputedStyle(control).opacity !== '0') return control;
    const scope = control.closest('label') || control.parentElement || control;
    const drawn = (n) => {
      const b = n.getBoundingClientRect();
      const s = getComputedStyle(n);
      return b.width >= 8 && b.width <= 48 && Math.abs(b.width - b.height) <= 4 && (parseFloat(s.borderTopWidth) > 0 || s.backgroundColor !== 'rgba(0, 0, 0, 0)');
    };
    return [...scope.querySelectorAll('*')].find((n) => n !== control && !n.contains(control) && drawn(n)) || control;
  };
  const distance = (n) => {
    const r = n.getBoundingClientRect();
    return Math.hypot(r.left + r.width / 2 - centre.x, r.top + scrollY + r.height / 2 - centre.y);
  };
  const nearest = (nodes) => nodes.reduce((best, n) => (best === undefined || distance(n) < distance(best) ? n : best), undefined);
  const FIELDS = 'input, textarea, select';
  // The box drawn around one field: the nearest ancestor holding only that field that paints a border or background.
  const wrapperOf = (input) => {
    for (let node = input.parentElement; node && node !== document.body && node.querySelectorAll(FIELDS).length === 1; node = node.parentElement) {
      const s = getComputedStyle(node);
      if (parseFloat(s.borderTopWidth) > 0 || s.backgroundColor !== 'rgba(0, 0, 0, 0)' || s.boxShadow !== 'none') return node;
    }
    return input.closest('label') || input;
  };
  const byField = () => {
    if (!field) return undefined;
    const same = [...scope.querySelectorAll(FIELDS)].filter(visible)
      .find((n) => (field.placeholder && norm(n.placeholder) === field.placeholder) || (field.label && norm(n.getAttribute('aria-label')) === field.label));
    return same ? wrapperOf(same) : undefined;
  };
  const placed = ordinal >= 0 || !centre ? byRole[Math.min(Math.max(ordinal, 0), byRole.length - 1)] : nearest(byRole);
  const byPlace = placed && field && placed.matches(FIELDS) ? wrapperOf(placed) : placed;
  const selectedOf = (n) => {
    if (['aria-current', 'aria-selected', 'aria-pressed'].some((a) => n.getAttribute(a) && n.getAttribute(a) !== 'false')) return true;
    const peers = n.parentElement ? [...n.parentElement.children].filter((p) => p !== n && p.tagName === n.tagName) : [];
    const paint = (p) => getComputedStyle(p).backgroundColor;
    return peers.length >= 2 && peers.every((p) => paint(p) === paint(peers[0])) && paint(peers[0]) !== paint(n);
  };
  const sameState = (n) => {
    if (kind !== 'pagination' || typeof selected !== 'boolean' || !n || !n.parentElement || selectedOf(n) === selected) return n;
    return [...n.parentElement.children].find((p) => p.tagName === n.tagName && visible(p) && norm(p.innerText) && selectedOf(p) === selected) || null;
  };
  // A twin named by structure wins over the text pairing the approved copy broke (twins.json).
  const hinted = twinSelector ? [...document.querySelectorAll(twinSelector)].filter(visible)[0] : undefined;
  const candidate = hinted || byName[0] || byField() || byPlace;
  if (!candidate) return false;
  const picked = sameState(candidate);
  if (!picked) return null;
  const found = toggle ? paintedBox(controlOf(picked)) : picked;
  document.querySelectorAll('[data-pgf]').forEach((n) => n.removeAttribute('data-pgf'));
  found.setAttribute('data-pgf', '1');
  return found.outerHTML.replace(/\s+/g, ' ').slice(0, 200);
}

function candidates(pageDef, width, covered) {
  const own = `${pageDef.id}.html`;
  return loadStreams().flatMap((s) => s.elements).filter((e) => {
    const onPage = e.page === own || (pageDef.id === 'index' && /^chrome\./.test(e.id));
    // Footer columns are plain headings on desktop; the accordion only exists on narrower screens.
    if (e.kind === 'accordion' && width > ACCORDION_MAX_WIDTH) return false;
    return onPage && !e.deadCode && e.refSelector && SWEEP_KINDS.has(e.kind) && !covered.has(e.id) && (!e.viewports || !e.viewports.length || e.viewports.includes(width));
  });
}

function coveredIds() {
  const used = new Set(navigationFlows().map((f) => f.element));
  Object.keys(targets).forEach((id) => used.add(id));
  loadScenarios();
  usedIds().forEach((id) => used.add(id));
  return used;
}

async function sweepElement(env, ctx, element) {
  const { reference, target, comparer, base } = ctx;
  const roleSelector = ROLE_SELECTORS[element.kind];
  const description = await reference.page.evaluate(describeElement, { selector: element.refSelector, roleSelector, kind: element.kind });
  // The inventories describe some elements twice (a wrapper and its button, a desktop and a mobile entry).
  if (!description || ctx.seen.has(description.fingerprint)) return;
  ctx.seen.add(description.fingerprint);
  if (description.icon) {
    env.warnings.push({ what: `sweep ${element.id} on ${base.page}@${base.viewport}`, reason: 'its inventory selector names an icon at this width, not the control' });
    return;
  }
  // The seller pages' "tab selected + panel" entries name the panel the tab shows; the tabs themselves are mapped
  // components (targets.json), and a panel paired with a tab button compares a block of copy with a label.
  if (element.kind === 'tab' && description.content) {
    env.warnings.push({ what: `sweep ${element.id} on ${base.page}@${base.viewport}`, reason: 'its inventory selector names the panel a tab shows (headings and copy), not the tab; the tabs are compared as mapped components' });
    return;
  }
  const live = await liveDataSkipReason(target.page, base.page, element.id);
  if (live) {
    ctx.skipped.push({ what: `inventory ${element.id} on ${base.page}@${base.viewport}`, reason: live });
    return;
  }
  const twin = await target.page.evaluate(findTwin, { ...description, roleSelector, kind: element.kind, twinSelector: twinSelectors[element.id], clickable: 'a, button, [role=button], [role=link], label, input' });
  const name = `inv:${element.id}`;
  env.swept.add(element.id);
  if (twin === null) {
    ctx.skipped.push({ what: `inventory ${element.id} on ${base.page}@${base.viewport}`, reason: `the target shows no ${element.kind} control in the reference's state (${description.selected ? 'current' : 'not current'}) to compare it with (live data, not a design difference)` });
    return;
  }
  if (!twin) {
    if (REQUIRED_KINDS.has(element.kind)) env.findings.add({ ...base, component: name, category: 'missing', severity: 'medium', property: 'missing-control', ref: `${element.kind} "${description.text || description.label}"`, target: 'no counterpart', note: element.component });
    return;
  }
  const note = `target twin: ${twin}`;
  // The prototype re-renders its template on state changes; a node that was replaced is no longer the one described.
  const stillMarked = await reference.page.evaluate((fingerprint) => {
    const marked = document.querySelector('[data-pgf]');
    return Boolean(marked) && marked.outerHTML.slice(0, 160) === fingerprint;
  }, description.fingerprint);
  if (!stillMarked) {
    env.warnings.push({ what: `sweep ${element.id} on ${base.page}@${base.viewport}`, reason: 'the reference re-rendered the element before it could be compared' });
    return;
  }
  await comparer.compare({ name, refSel: '[data-pgf]', tgtSel: '[data-pgf]', states: ctx.states, icons: true, mask: [], note });
  const writes = element.kind === 'toggle/switch' && !env.config.writesAllowed;
  if (STATE_CHANGING.has(element.kind) && !writes) await compareAfterClick(env, ctx, name, note);
}

// What a click can change on a page: its markup, the state of its form controls, the focus and the scroll position.
function pageSignature() {
  const markup = document.body.innerHTML;
  let hash = 0;
  for (let i = 0; i < markup.length; i++) hash = (hash * 31 + markup.charCodeAt(i)) | 0;
  const controls = [...document.querySelectorAll('input, select, textarea')].map((n) => `${n.checked ? 1 : 0}${n.value}`).join('|');
  const focused = document.activeElement ? document.activeElement.outerHTML.slice(0, 120) : '';
  return [markup.length, hash, controls, focused, scrollX, scrollY].join(':');
}

const clickMarked = (side) => side.page.locator('[data-pgf]').first().click({ timeout: CLICK_TIMEOUT_MS, force: true }).then(() => true, () => false);

async function compareAfterClick(env, ctx, name, note) {
  const { reference, target, comparer, base } = ctx;
  // The reference is clicked first: a decoration the prototype gives no handler (its filter radios) shows no
  // after-click state, and its target twin stays unclicked, so a later element is not compared with a target that
  // this click changed (a radio checked through its label row).
  const before = await reference.page.evaluate(pageSignature).catch(() => null);
  // A control that cannot be clicked on either side has no after-click state to compare.
  if (!(await clickMarked(reference))) return;
  await reference.page.waitForTimeout(SETTLE_MS);
  const after = await reference.page.evaluate(pageSignature).catch(() => null);
  if (before && before === after) {
    env.warnings.push({ what: `sweep ${name} on ${base.page}@${base.viewport}`, reason: 'a click changes nothing on the reference (no handler in the prototype): no after-click state to compare' });
    return;
  }
  if (!(await clickMarked(target))) return;
  await target.page.waitForTimeout(SETTLE_MS);
  comparer.stateLabel = 'after-click';
  await comparer.compare({ name, refSel: '[data-pgf]', tgtSel: '[data-pgf]', states: false, icons: false, dedupeKey: name, note });
  comparer.stateLabel = null;
}

/** Reopens a side whose page navigated away; false when it cannot get back to its page. */
async function stayOnPage(side) {
  const path = (url) => new URL(url).pathname;
  if (path(side.page.url()) === path(side.landed.url)) return true;
  await browserOpen(side.page, side.landed.url).catch(() => {});
  return path(side.page.url()) === path(side.landed.url);
}

async function sweepPage(env, pageDef, width, skipped) {
  const viewport = env.config.viewports.find((v) => v.width === width);
  const elements = candidates(pageDef, width, coveredIds());
  if (!elements.length) return;
  const reference = await openSide(env, 'reference', pageDef, viewport);
  const target = await openSide(env, 'target', pageDef, viewport);
  const base = { page: pageDef.id, viewport: width, locale: env.config.locale };
  const comparer = new UnitComparer({ ref: reference.probe, target: target.probe, findings: env.findings, base, nameIcon: env.nameIcon });
  const ctx = { seen: new Set(), reference, target, comparer, base, skipped, states: width >= 1000 ? ['hover', 'focus-visible', 'active'] : ['focus-visible', 'active'] };
  try {
    if (target.sessionLost) { skipped.push({ what: `inventory sweep ${pageDef.id}@${width}`, reason: SESSION_LOST }); return; }
    for (const element of elements) {
      // An earlier click can leave the page (a link twin, a session that ran out and sent the target to /login):
      // every element is compared on its own page, never on wherever the last click went.
      const back = await Promise.all([reference, target].map(stayOnPage));
      if (back.includes(false)) {
        skipped.push({ what: `inventory sweep ${pageDef.id}@${width}`, reason: `the target left ${new URL(target.landed.url).pathname} (now ${target.page.url()}) and did not come back; the remaining elements were not compared` });
        break;
      }
      try {
        await sweepElement(env, ctx, element);
      } catch (error) {
        skipped.push({ what: `inventory ${element.id} @${width}`, reason: `sweep failed: ${error.message.split(String.fromCharCode(10))[0].slice(0, 160)}` });
        await Promise.all([reference, target].map((side) => browserOpen(side.page, side.landed.url))).catch(() => {});
      }
    }
  } finally {
    await closeSide(env, reference);
    await closeSide(env, target);
  }
}

async function runSweep(env, skipped) {
  const { config } = env;
  if (config.skipInventory || config.locale === 'ar') return;
  for (const pageDef of selectPages(config)) {
    const reason = writeSkipReason(pageDef, config) || (pageDef.login && !env.storageState ? NEEDS_LOGIN : null);
    if (reason) { skipped.push({ what: `inventory sweep ${pageDef.id}`, reason }); continue; }
    for (const width of pageDef.viewports) {
      process.stdout.write(`inventory ${pageDef.id} @${width} ... `);
      await ensureBrowser(env);
      await sweepPage(env, pageDef, width, skipped);
      console.log('done');
    }
  }
}

module.exports = { runSweep, sweepElement, findTwin, describeElement, pageSignature };
