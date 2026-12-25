// Element matching between the reference and the target: by normalised text, by named
// component, and by position inside a matched component.
const referenceText = require('../reference-text.json');

const MAX_RELATIVE_DISTANCE = 0.3;

const distanceOf = (ref, t) => Math.hypot(t.relTop - ref.relTop, (t.relLeft - ref.relLeft) * 0.5);
const isHeading = (row) => /^h[1-6]$/.test(row.tag);

/**
 * Pairs text rows with the same key, the closest pair on the page first: a text that appears twice on one side (a
 * city pill and an ad's location) pairs by where it sits, not by which comes first in the document. A heading pairs
 * with a heading first: positions are relative to the page height, so a longer target page can put its title nearer
 * the reference's breadcrumb than its own. Pairs keep the reference's document order.
 */
function pairTexts(refRows, targetRows, aliases = {}) {
  const byKey = new Map();
  for (const row of targetRows) byKey.set(row.key, [...(byKey.get(row.key) || []), row]);
  const candidates = [];
  refRows.forEach((ref, refIndex) => {
    for (const t of byKey.get(aliases[ref.key] || ref.key) || []) {
      const distance = distanceOf(ref, t);
      if (distance <= MAX_RELATIVE_DISTANCE) candidates.push({ refIndex, t, distance, crossed: Number(isHeading(ref) !== isHeading(t)) });
    }
  });
  candidates.sort((a, b) => a.crossed - b.crossed || a.distance - b.distance || a.refIndex - b.refIndex);
  const targetOf = new Map();
  const taken = new Set();
  for (const c of candidates) {
    if (targetOf.has(c.refIndex) || taken.has(c.t)) continue;
    targetOf.set(c.refIndex, c.t);
    taken.add(c.t);
  }
  const pairs = [];
  const unmatchedRef = [];
  refRows.forEach((ref, refIndex) => (targetOf.has(refIndex) ? pairs.push({ ref, target: targetOf.get(refIndex) }) : unmatchedRef.push(ref)));
  return { pairs, unmatchedRef };
}

// Text-like inputs are one family: a design's email field may be a plain text input on the other side.
const INPUT_FAMILY = { email: 'text', tel: 'text', search: 'text', url: 'text', number: 'text' };
const familyOf = (input) => INPUT_FAMILY[input.inputType] || input.inputType;

/**
 * Inputs pair by the field they stand for (same label), then by type family in document order: a form with fields
 * the reference lacks (sign-up's full name and phone) still pairs its terms checkbox with the checkbox, not with
 * whatever input comes third.
 */
function pairInputs(refInputs, targetInputs) {
  const twins = new Map();
  const free = [...targetInputs];
  const take = (ref, match) => {
    const index = free.findIndex(match);
    if (index < 0) return;
    twins.set(ref, free[index]);
    free.splice(index, 1);
  };
  for (const ref of refInputs) if (ref.field) take(ref, (t) => t.field === ref.field && familyOf(t) === familyOf(ref));
  for (const ref of refInputs) if (!twins.has(ref)) take(ref, (t) => familyOf(t) === familyOf(ref));
  return twins;
}

/** Descendants are matched by key (text, nth svg, nth image); inputs by field and type, placeholders with their input. */
function pairDescendants(refUnit, targetUnit, unpairedTexts = [], textAliases = {}) {
  // A text the approved copy reuses for another element (the footer's "Businesses" heading is now a link in another
  // column) is not the same element on both sides, whatever the words say.
  const unpaired = new Set(unpairedTexts.map((text) => `t:${text.toLowerCase()}`));
  const isUnpaired = (d) => d.kind === 'text' && unpaired.has(d.key.replace(/#\d+$/, ''));
  const byKey = new Map(targetUnit.descendants.filter((d) => !isUnpaired(d)).map((d) => [d.key, d]));
  // A text the approved copy rewords pairs with its new wording (twins.json 'texts'); its place and styles are still compared.
  const aliasedKey = (key) => {
    const [, base, suffix = ''] = key.match(/^(.*?)(#\d+)?$/);
    const alias = textAliases[base.replace(/^t:/, '')];
    return alias ? `t:${alias}${suffix}` : key;
  };
  const inputsOf = (unit) => unit.descendants.filter((d) => d.kind === 'input');
  // Captures without input types (older reads) keep pairing inputs by their order.
  const typed = inputsOf(refUnit).every((d) => d.inputType) && inputsOf(targetUnit).every((d) => d.inputType);
  const twins = typed ? pairInputs(inputsOf(refUnit), inputsOf(targetUnit)) : new Map();
  const twinKeyOf = new Map([...twins].map(([ref, target]) => [ref.key, target.key]));
  const counterpart = (ref) => {
    if (!typed) return byKey.get(aliasedKey(ref.key));
    if (ref.kind === 'input') return twins.get(ref);
    if (ref.kind === 'placeholder' && ref.of) return targetUnit.descendants.find((d) => d.kind === 'placeholder' && d.of === twinKeyOf.get(ref.of));
    return byKey.get(aliasedKey(ref.key));
  };
  const pairs = [];
  const missing = [];
  for (const ref of refUnit.descendants) {
    const target = isUnpaired(ref) ? undefined : counterpart(ref);
    if (target) pairs.push({ ref, target }); else missing.push(ref);
  }
  return { pairs, missing };
}

/** Text that is content (prices, counts, ad titles) must not count as "missing on target". */
function isUserData(text) {
  return /\d/.test(text) || text.length > 45 || /\bqar\b/i.test(text);
}

const normalise = (text) => String(text).trim().replace(/\s+/g, ' ').toLowerCase();

/** The rule of reference-text.json that makes a text demo state or sample data on this page, or null. */
function referenceOnlyText(text, pageDef, rules = referenceText.rules) {
  const key = normalise(text);
  return rules.find((rule) => rule.texts.some((t) => normalise(t) === key)
    && (!rule.pages || rule.pages.includes(pageDef.id))
    && (!rule.loginPages || Boolean(pageDef.login))) || null;
}

const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/**
 * The reference copy with the owner's kept strings put in the target's words (reference-text.json rules that give
 * targetTexts): the n-th occurrence of a kept string becomes the n-th target wording (the last one repeats).
 */
function withKeptCopy(text, pageDef, rules = referenceText.rules) {
  let out = String(text);
  for (const rule of rules.filter((r) => r.targetTexts && (!r.pages || r.pages.includes(pageDef.id)))) {
    for (const kept of rule.texts) {
      let n = 0;
      out = out.replace(new RegExp(escapeRegExp(kept), 'g'), () => rule.targetTexts[Math.min(n++, rule.targetTexts.length - 1)]);
    }
  }
  return out;
}

module.exports = { pairTexts, pairDescendants, pairInputs, isUserData, referenceOnlyText, withKeptCopy };
