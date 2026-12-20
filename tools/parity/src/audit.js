// Audits one reference page against its target route at one viewport.
const { openSide, closeSide, onLoginPage, SessionLostError } = require('./sides');
const inpage = require('./inpage');
const { markComponents } = require('./marking');
const { UnitComparer } = require('./unit');
const { pairTexts, isUserData, referenceOnlyText } = require('./matching');
const textTwins = require('../twins.json').texts;
const { compareKeyframes } = require('./motion');
const componentsFile = require('../components.json');
const targetsFile = require('../targets.json');
const { loadStreams } = require('./spec');
const { liveDataSkipReason, liveDataTexts } = require('./pages');

const INTERACTIVE_CAP = 40;
const TEXT_CAP = 250;
const HEADING = /^h[1-6]$/;

// Hand-written components, plus every inventory element that targets.json maps to a target selector.
function componentsFor(pageId) {
  const own = componentsFile.pages[pageId] || {};
  const inherited = own.$extends ? componentsFile.pages[own.$extends] : {};
  const { $extends, ...specific } = own;
  const merged = { ...componentsFile.shared, ...inherited, ...specific };
  const fromInventory = loadStreams().flatMap((s) => s.elements)
    .filter((e) => e.page === `${pageId}.html` && targetsFile[e.id])
    .map((e) => [e.id, { ref: e.refSelector, interactive: Boolean(e.interactive), pixel: false, ...targetsFile[e.id] }]);
  return Object.entries({ ...Object.fromEntries(fromInventory), ...merged }).map(([name, c]) => ({ name, ...c }));
}

function statesForViewport(config, width) {
  return width >= 1000 || config.hoverEverywhere ? ['hover', 'focus-visible', 'active'] : ['focus-visible', 'active'];
}

async function markUnits(refSide, targetSide, components) {
  const refComps = components.filter((c) => c.ref).map((c) => ({ name: c.name, selector: c.ref, all: c.all }));
  const tgtComps = components.filter((c) => c.target).map((c) => ({ name: c.name, selector: c.target, all: c.all }));
  const [refFound, tgtFound] = await Promise.all([
    markComponents(refSide.page, refComps),
    markComponents(targetSide.page, tgtComps),
  ]);
  return { refFound, tgtFound };
}

function componentUnits(components, found, config, width, textAliases = {}) {
  const tgtIds = new Set(found.tgtFound.map((f) => f.id));
  const states = statesForViewport(config, width);
  const units = [];
  const missing = [];
  for (const ref of found.refFound) {
    const spec = components.find((c) => c.name === ref.name);
    if (!tgtIds.has(ref.id)) {
      // Later items of a repeated component depend on how much data the target has.
      if (ref.id.endsWith('~0')) missing.push({ name: ref.id.replace(/~0$/, ''), spec });
      continue;
    }
    units.push({
      name: ref.id.replace(/~0$/, ''), refSel: `[data-pgc="${ref.id}"]`, tgtSel: `[data-pgc="${ref.id}"]`,
      fixedSize: spec.fixedSize, overlay: spec.overlay, mask: spec.mask, icons: spec.icons !== false,
      states: spec.interactive ? states : false, pixel: spec.pixel !== false,
      unpairedTexts: spec.unpairedTexts, textAliases, refExtra: spec.refExtra, targetExtra: spec.targetExtra, countDrawn: Boolean(spec.countDrawn), accepted: spec.accepted,
    });
  }
  const refNames = new Set(found.refFound.map((f) => f.name));
  const targetOnly = components.filter((c) => c.ref && c.target && !refNames.has(c.name) && found.tgtFound.some((f) => f.name === c.name));
  return { units, missing, targetOnly };
}

function textUnits(pairs, config, width) {
  const states = statesForViewport(config, width);
  const seen = new Map();
  const units = [];
  const interactiveMismatch = [];
  let interactiveCount = 0;
  for (const { ref, target } of pairs.slice(0, TEXT_CAP)) {
    const n = seen.get(ref.key) || 0;
    seen.set(ref.key, n + 1);
    const name = `text:${ref.key}${n ? `#${n}` : ''}`;
    const bothInteractive = ref.interactive && target.interactive;
    if (ref.interactive && !target.interactive) interactiveMismatch.push({ name, ref, target });
    if (bothInteractive && interactiveCount < INTERACTIVE_CAP) {
      interactiveCount++;
      units.push({ name, refSel: `[data-pgi="${ref.id}"]`, tgtSel: `[data-pgi="${target.id}"]`, states,
        statesOnly: ref.inComponent || target.inComponent, icons: !ref.inComponent });
    } else if (!ref.inComponent && !target.inComponent) {
      // A plain text's box (margin, padding, border) belongs to the element that owns the text (unit.js ownerView).
      units.push({ name, refSel: `[data-pgt="${ref.id}"]`, tgtSel: `[data-pgt="${target.id}"]`, descendants: false, states: false, hop: true });
    }
  }
  return { units, interactiveMismatch };
}

// A card of a live list (pages.json liveData) is missing when the target lists no items: data, not design. With items
// on the page, a card its selector cannot find is a real gap.
async function reportMissingComponents(env, targetPage, base, missing, emit) {
  for (const m of missing) {
    const live = await liveDataSkipReason(targetPage, base.page, m.name);
    if (live) { env.warnings.push({ what: `component ${m.name} on ${base.page}@${base.viewport}`, reason: live }); continue; }
    emit({ component: m.name, category: 'missing', severity: 'high', property: 'missing-component', ref: m.spec.ref, target: 'not found', note: `component ${m.name} is on the reference but its target selector (${m.spec.target}) matches nothing visible` });
  }
}

async function reportUnmatchedTexts(env, targetPage, base, unmatched, emit, accept, pageDef) {
  const live = await liveDataTexts(targetPage, pageDef.id);
  for (const row of unmatched) {
    // Links inside content cards carry data (category and place names), so only headings and chrome count.
    if (isUserData(row.text) || !(HEADING.test(row.tag) || (row.interactive && row.chrome))) continue;
    if (live.texts.includes(row.text.trim().toLowerCase())) { env.warnings.push({ what: `text "${row.text}" on ${base.page}@${base.viewport}`, reason: live.reason }); continue; }
    const demo = referenceOnlyText(row.text, pageDef);
    if (demo) { accept(demo.accepted || `reference-${demo.id}`, { component: `text:${row.key}`, property: 'missing-text', ref: row.text, target: 'absent' }); continue; }
    emit({ component: `text:${row.key}`, category: 'missing', severity: 'medium', property: 'missing-text', ref: row.text, target: 'absent',
      note: `"${row.text}" (${row.tag}) is on the reference page but not on the target page` });
  }
}

async function checkKeyframes(refSide, targetSide, emit) {
  const [refFrames, refUses, targetFrames, targetUses] = await Promise.all([
    refSide.probe.keyframes(), refSide.probe.usedAnimations(), targetSide.probe.keyframes(), targetSide.probe.usedAnimations(),
  ]);
  for (const p of compareKeyframes(refFrames, refUses, targetFrames, targetUses)) emit({ component: 'page', category: 'motion', severity: 'medium', ...p });
}

async function timed(config, label, work) {
  const started = Date.now();
  await work();
  if (config.verbose) console.log(`  ${Date.now() - started}ms ${label}`);
}

// The prototype keeps its demo user's avatar in the guest header, after Login and Sign Up (mobilemenu.js guestHeader:
// "always visible"). A guest has no avatar, so on pages the target opens signed out the reference header is measured
// without it; a style rule, not an inline style, because the prototype resets the avatar's display after each render.
const DEMO_AVATAR = 'header :has(> button[title="Account"])';

async function hideDemoAvatar(page) {
  const shown = await page.evaluate((selector) => [...document.querySelectorAll(selector)].some((el) => el.getBoundingClientRect().width > 0), DEMO_AVATAR);
  if (shown) await page.addStyleTag({ content: `${DEMO_AVATAR} { display: none !important; }` });
  return shown;
}

async function auditPage(env, pageDef, viewport) {
  const { config, findings, summary } = env;
  const base = { page: pageDef.id, viewport: viewport.width, locale: config.locale };
  const emit = (extra) => findings.add({ ...base, ...extra });
  const accept = (rule, extra) => findings.accept(rule, { ...base, ...extra });
  const refSide = await openSide(env, 'reference', pageDef, viewport);
  const targetSide = await openSide(env, 'target', pageDef, viewport);
  try {
    if (targetSide.sessionLost) throw new SessionLostError();
    // A signed-in page that still lands on /login after a fresh sign-in is unavailable to its user: one finding.
    if (targetSide.landed.status >= 400 || (onLoginPage(targetSide.landed.url) && !/login/.test(pageDef.id))) {
      emit({ component: 'page', category: 'missing', severity: 'high', property: 'page-unavailable', ref: 'renders', target: `HTTP ${targetSide.landed.status} at ${targetSide.landed.url}` });
      return;
    }
    if (!pageDef.login && await hideDemoAvatar(refSide.page)) {
      accept('demo-avatar', { component: 'header', property: 'demo-avatar', ref: 'FA avatar after Login and Sign Up', target: 'Login and Sign Up' });
    }
    const components = componentsFor(pageDef.id).filter((c) => !(c.guestOnly && pageDef.login));
    const found = await markUnits(refSide, targetSide, components);
    const comps = componentUnits(components, found, config, viewport.width, textTwins[pageDef.id]);
    await reportMissingComponents(env, targetSide.page, base, comps.missing, emit);
    const [refRows, tgtRows] = await Promise.all([refSide.page.evaluate(inpage.collectTexts), targetSide.page.evaluate(inpage.collectTexts)]);
    const { pairs, unmatchedRef } = pairTexts(refRows, tgtRows, textTwins[pageDef.id]);
    await reportUnmatchedTexts(env, targetSide.page, base, unmatchedRef, emit, accept, pageDef);
    const texts = textUnits(pairs, config, viewport.width);
    for (const m of texts.interactiveMismatch) {
      emit({ component: m.name, category: 'states', severity: 'medium', property: 'not-interactive', ref: `interactive (${m.ref.tag} inside a button/link)`, target: 'plain text on the target', note: 'the reference makes this text clickable, the target does not' });
    }
    const comparer = new UnitComparer({ ref: refSide.probe, target: targetSide.probe, findings, base, nameIcon: env.nameIcon });
    for (const unit of [...comps.units, ...texts.units]) await timed(config, unit.name, () => comparer.compare(unit));
    for (const unit of comps.units.filter((u) => u.pixel)) await timed(config, `pixels ${unit.name}`, () => comparer.pixelDiff(unit, env.outDir));
    await checkKeyframes(refSide, targetSide, emit);
    summary.compared.push({ ...base, components: comps.units.length, texts: pairs.length, unmatched: unmatchedRef.length });
  } finally {
    await closeSide(env, refSide);
    await closeSide(env, targetSide);
  }
}

module.exports = { auditPage, componentsFor, componentUnits, reportMissingComponents, reportUnmatchedTexts };
