// Pixel diff ratios of every measured crop: the row key, the table of a whole run and the delta between two tables.
const fs = require('fs');
const path = require('path');

/** A crop mismatching this share of its pixels, or more, is a finding. */
const RATIO_THRESHOLD = 0.02;

const ratioKey = ({ locale = 'en', page, viewport, component, state = 'default' }) => [locale, page, viewport, component, state].join('|');

/** One table from the reports of a run's legs: what measured it (per locale) and every row, in key order. */
function ratiosTable(reports) {
  const runs = reports.map(({ meta }) => ({ locale: meta.locale, viewports: meta.viewports, pixelmatch: meta.pixelmatch, colourThreshold: meta.colourThreshold }));
  const rows = reports.flatMap((report) => report.ratios || []).sort((a, b) => a.key.localeCompare(b.key));
  return { runs, rows };
}

function writeRatios(file, reports) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, `${JSON.stringify(ratiosTable(reports), null, 1)}\n`);
}

const largest = (rows) => rows.reduce((max, row) => Math.max(max, Math.abs(row.delta)), 0);

function pageMaxima(deltas) {
  const byPage = new Map();
  for (const row of deltas) byPage.set(row.page, [...(byPage.get(row.page) || []), row]);
  return [...byPage].map(([page, rows]) => ({ page, crops: rows.length, maxDelta: largest(rows) })).sort((a, b) => b.maxDelta - a.maxDelta);
}

/** Pairs the rows of two tables by key; a delta is b's ratio minus a's. */
function compareRatios(a, b) {
  const after = new Map(b.rows.map((row) => [row.key, row]));
  const before = new Set(a.rows.map((row) => row.key));
  const deltas = a.rows.filter((row) => after.has(row.key)).map((row) => {
    const next = after.get(row.key);
    return { key: row.key, page: row.page, a: row.ratio, b: next.ratio, delta: next.ratio - row.ratio, flipped: row.pass !== next.pass, resized: row.totalPixels !== next.totalPixels };
  }).sort((x, y) => Math.abs(y.delta) - Math.abs(x.delta));
  return {
    runs: { a: a.runs || [], b: b.runs || [] },
    deltas,
    pages: pageMaxima(deltas),
    maxDelta: largest(deltas),
    onlyInA: a.rows.filter((row) => !after.has(row.key)).map((row) => row.key),
    onlyInB: b.rows.filter((row) => !before.has(row.key)).map((row) => row.key),
  };
}

module.exports = { RATIO_THRESHOLD, ratioKey, ratiosTable, writeRatios, compareRatios };
