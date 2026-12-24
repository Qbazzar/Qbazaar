#!/usr/bin/env node
// Prints how far the pixel diff ratios of two runs are apart, per page and per crop.
// Usage: node scripts/compare-ratios.js <a/ratios.json> <b/ratios.json>
const fs = require('fs');
const { compareRatios } = require('../src/ratios');

const percent = (ratio) => `${(ratio * 100).toFixed(3)}%`;
const cell = (value) => String(value).replaceAll('|', '\\|');
const table = (headers, rows) => [headers, headers.map(() => '---'), ...rows].map((cells) => `| ${cells.map(cell).join(' | ')} |`).join('\n');

function formatComparison({ deltas, pages, maxDelta, onlyInA, onlyInB }) {
  const flipped = deltas.filter((row) => row.flipped).length;
  return [
    `**max delta ${percent(maxDelta)}** over ${deltas.length} crops · ${flipped} pass/fail flips · ${onlyInA.length} only in A · ${onlyInB.length} only in B`,
    table(['page', 'crops', 'max delta'], pages.map((p) => [p.page, p.crops, percent(p.maxDelta)])),
    table(['crop', 'A', 'B', 'delta', 'note'], deltas.map((d) => [d.key, percent(d.a), percent(d.b), percent(d.delta), [d.flipped && 'flipped', d.resized && 'resized'].filter(Boolean).join(', ')])),
    ...[['Only in A', onlyInA], ['Only in B', onlyInB]].filter(([, keys]) => keys.length).map(([title, keys]) => `${title}:\n${keys.map((key) => `- ${key}`).join('\n')}`),
  ].join('\n\n');
}

function main(files) {
  if (files.length !== 2) throw new Error('usage: node scripts/compare-ratios.js <a/ratios.json> <b/ratios.json>');
  const [a, b] = files.map((file) => JSON.parse(fs.readFileSync(file, 'utf8')));
  process.stdout.write(`${formatComparison(compareRatios(a, b))}\n`);
}

if (require.main === module) main(process.argv.slice(2));

module.exports = { formatComparison };
