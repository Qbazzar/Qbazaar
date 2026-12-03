// Owner-accepted differences the comparers meet element by element (findings.js ACCEPTED_REASONS holds the wording).
// Each is counted once per rule under "Accepted differences", never reported as a finding. The focus ring lives in
// focus.js; demo state, sample data and the kept copy are listed in reference-text.json (matching.js).

const ARABIC = /[؀-ۿݐ-ݿࢠ-ࣿﭐ-﷿ﹰ-﻿]/;
const LATIN = /[A-Za-z]/;
const KUFI = /noto ?kufi/i;
const FONT_PROPS = new Set(['font-family', 'rendered-font']);

/** Arabic letters and no Latin one: digits and punctuation may sit next to them, a Latin word may not. */
const isArabicText = (text) => ARABIC.test(String(text || '')) && !LATIN.test(String(text || ''));

const firstFont = (stack) => String(stack).split(',')[0].trim().replace(/^["']|["']$/g, '');
const renderedList = (value) => String(value || '').split(' + ').map((f) => f.trim()).filter(Boolean);

// The stack's first font is the one the text asks for, so Noto Kufi must lead it: a Latin font first with Noto Kufi
// behind it is still a Latin font choice. The fonts that really drew the text (rendered-font, capture.js) may hold
// Noto Kufi next to fonts the reference drew with too (Poppins for the digits), never a font of the target's own.
function drawnInKufi(diff) {
  if (diff.property === 'font-family') return KUFI.test(firstFont(diff.target));
  const [ref, target] = [renderedList(diff.ref), renderedList(diff.target)];
  return target.some((f) => KUFI.test(f)) && target.filter((f) => !KUFI.test(f)).every((f) => ref.includes(f));
}

/**
 * Arabic text drawn in Noto Kufi Arabic on the target. `ownText` is the text the element writes itself (not the
 * text of its descendants), so a Latin label in a container that also holds Arabic is still compared.
 */
function arabicFontRule(ownText, diff) {
  return FONT_PROPS.has(diff.property) && isArabicText(ownText) && drawnInKufi(diff) ? 'arabic-font' : null;
}

// A list item's margin follows its place in the list (a staggered row of pills): an item that sits at another place
// in its list on the other side (sample data in another order) keeps the margin of that place, not its own. Only the
// lists components.json names in placeLists give their items a place (inpage.js), so no other margin gets here.
const LIST_MIN = 3;
const placesDiffer = (r, t) => Boolean(r.place && t.place) && r.place.count >= LIST_MIN && t.place.count >= LIST_MIN && r.place.index !== t.place.index;

// The row stretches each pill to the height its place's margin leaves, and a pill (or circle) on both sides draws
// half that height as its radius. A radius set below that is the item's own and is still compared.
const followsPlace = (ref, target, property) => property === 'margin'
  || (property === 'border-radius' && ref.place.round === true && target.place.round === true);

/** The margin, or a pill's drawn radius, of a list item compared at another place in its list (counted, never dropped without a trace). */
function listPlaceRule(ref, target, diff) {
  return placesDiffer(ref, target) && followsPlace(ref, target, diff.property) ? 'list-place' : null;
}

/**
 * A language flag on either side (inpage isFlag: 'flag' for an SVG flag, 'static' for the auth pill's fallback rect).
 * The reference's static rect is the auth-static-pill difference; any other flag pair is the svg-flags one.
 */
function flagRule(refFlag, targetFlag) {
  if (refFlag === 'static') return 'auth-static-pill';
  return refFlag || targetFlag ? 'svg-flags' : null;
}

// Linux reads a web font's family from another name record than Windows does, and the Google Fonts files the
// prototype links name their family differently from the same subsets the target hosts: one Poppins Medium face
// came out as "Poppins" on one side and "Poppins Medium" on the other. Its PostScript name is the face itself.
const sameFace = (a, b) => a.familyName === b.familyName || (Boolean(a.custom && b.custom && a.postScriptName) && a.postScriptName === b.postScriptName);

/** The faces that drew a text (capture.js renderedFonts); a bare label names families only. */
const facesOf = (fonts) => fonts.faces || renderedList(fonts.label).map((familyName) => ({ familyName }));

/** Both sides drew the text with the same faces, however each platform named their families. */
function sameFaces(ref, target) {
  const [faces, left] = [facesOf(ref), [...facesOf(target)]];
  if (faces.length !== left.length) return false;
  return faces.every((face) => {
    const index = left.findIndex((other) => sameFace(face, other));
    if (index < 0) return false;
    left.splice(index, 1);
    return true;
  });
}

const EMOJI_FONT = /emoji/i;

/**
 * The fonts that drew a language pill: the prototype's emoji flag brings the emoji font in, the target's SVG flag
 * draws no text (the svg-flags difference). Only when the target element holds an SVG flag, and every other face
 * the reference used drew the target too, and nothing more.
 */
function flagFontRule(ref, target, targetHasFlag) {
  if (!targetHasFlag) return null;
  const faces = facesOf(ref);
  const drawn = faces.filter((face) => !EMOJI_FONT.test(face.familyName));
  return drawn.length < faces.length && sameFaces({ faces: drawn }, target) ? 'svg-flags' : null;
}

module.exports = { ARABIC, isArabicText, arabicFontRule, flagRule, flagFontRule, sameFaces, placesDiffer, listPlaceRule };
