// Loads pages.json and resolves routes, viewports and login needs for a run.
const fs = require('fs');
const pagesFile = require('../pages.json');

const ALL_VIEWPORTS = [1440, 744, 390];

// pages.json names the production sample ad and sellers. A run against a local API seeds its own rows, so the job
// that boots one writes their ids to a JSON file and points QB_PARITY_IDS at it; those ids win.
const idsFile = process.env.QB_PARITY_IDS;
const ids = idsFile ? { ...pagesFile.ids, ...JSON.parse(fs.readFileSync(idsFile, 'utf8')) } : pagesFile.ids;

function resolveRoute(route, ids) {
  return route.replace(/\{(\w+)\}/g, (_, key) => ids[key]);
}

function selectPages(config) {
  return pagesFile.pages
    .filter((p) => !config.pages || config.pages.includes(p.id))
    .map((p) => ({
      ...p,
      route: resolveRoute(p.route, ids),
      aliases: p.aliases || [],
      viewports: (p.viewports || ALL_VIEWPORTS).filter((w) => config.viewports.some((v) => v.width === w)),
    }));
}

const referenceOnly = () => pagesFile.referenceOnly;

/**
 * Why a page is not opened on this target: its route writes through the API on open (pages.json `writes`, the code
 * step that sends a one-time code), which only a local web and API may do. Null when the page can be opened.
 */
function writeSkipReason(pageDef, config) {
  return pageDef.writes && !config.writesAllowed ? `skipped: ${pageDef.writes}, runs only against a local web and API` : null;
}

/**
 * Inventory elements that exist only when the target page lists live data (pages.json liveData): the ads of a
 * category, the demo account's saved ads or searches. Returns the page's rule when it names this element, else null.
 */
function liveDataRule(pageId, elementId) {
  const page = pagesFile.pages.find((p) => p.id === pageId);
  return page && page.liveData && page.liveData.elements.includes(elementId) ? page.liveData : null;
}

/**
 * Inventory elements that exist only in the empty state of a list (pages.json liveData.emptyElements): the "Browse Ads"
 * button of an empty saved-search list. Returns the page's rule when it names this element, else null.
 */
function emptyStateRule(pageId, elementId) {
  const page = pagesFile.pages.find((p) => p.id === pageId);
  return page && page.liveData && (page.liveData.emptyElements || []).includes(elementId) ? page.liveData : null;
}

const emptyStateReason = (rule) => `the target page lists ${rule.what}, so its empty-state element is not on the page (compared only when the list is empty, live data not a design difference)`;

/** True when the target page shows none of the items a live-data element needs (an empty result or account list). */
async function lacksLiveData(page, rule) {
  return !(await page.evaluate((items) => Boolean(document.querySelector(items)), rule.items).catch(() => true));
}

const liveDataReason = (rule) => `the target page shows no ${rule.what} to compare it with (live data, not a design difference)`;

/**
 * The headings of a page's live list (pages.json liveData texts), lower-cased, when the target page shows none of
 * its items: the target leaves an empty list out, heading and all. Empty when the page lists items or has no such rule.
 */
async function liveDataTexts(page, pageId) {
  const pageDef = pagesFile.pages.find((p) => p.id === pageId);
  const rule = pageDef && pageDef.liveData;
  if (!rule || !rule.texts || !(await lacksLiveData(page, rule))) return { texts: [], reason: null };
  return { texts: rule.texts.map((t) => t.trim().toLowerCase()), reason: liveDataReason(rule) };
}

/**
 * Why a live-data element is not compared on this target page: the page lists none of the items it needs. Null when
 * it is compared: with items on the page, an element the target cannot show is a real gap.
 */
async function liveDataSkipReason(page, pageId, elementId) {
  const rule = liveDataRule(pageId, elementId);
  if (rule) return (await lacksLiveData(page, rule)) ? liveDataReason(rule) : null;
  const empty = emptyStateRule(pageId, elementId);
  return empty && !(await lacksLiveData(page, empty)) ? emptyStateReason(empty) : null;
}

module.exports = { selectPages, referenceOnly, writeSkipReason, liveDataRule, emptyStateRule, liveDataSkipReason, liveDataTexts, ids };
