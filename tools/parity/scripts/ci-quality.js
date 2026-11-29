#!/usr/bin/env node
// The FE-16.7 verdict of .github/workflows/web-quality.yml: reads lighthouse.json and a11y.json from one --out dir,
// prints the job summary (Markdown) and exits 1 when mobile performance is under the bar (and under the page's
// baseline floor) on any page or locale, or when axe finds a serious or critical node that is neither a documented
// contrast pair of two design colours nor a residual the baseline lists.
// Usage: node scripts/ci-quality.js <out dir> <qbazaar-web/styles/design-tokens.css> --contrast accepted-contrast.json
//        [--baseline baseline.json] [--min 90]
const fs = require('fs');
const path = require('path');
const { parseArgs } = require('../src/config');
const { judgeQuality, designPalette, acceptedContrastPairs, MIN_MOBILE_PERFORMANCE } = require('../src/ci');

const [outDir, tokensFile] = process.argv.slice(2);
const args = parseArgs(process.argv.slice(2));
if (!outDir || !tokensFile || !args.contrast) throw new Error('usage: node scripts/ci-quality.js <out dir> <design-tokens.css> --contrast file [--baseline file] [--min 90]');

const readJson = (name, fallback) => {
  const file = path.join(outDir, name);
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : fallback;
};
// Named files must exist: a typo in a path would otherwise change the verdict without a word.
const readFile = (file) => JSON.parse(fs.readFileSync(String(file), 'utf8'));
const lighthouse = readJson('lighthouse.json', { cells: [] });
const a11y = readJson('a11y.json', { runs: [] });
const verdict = judgeQuality({
  lighthouse,
  a11y,
  acceptedPairs: acceptedContrastPairs(readFile(args.contrast), designPalette(fs.readFileSync(tokensFile, 'utf8'))),
  baseline: args.baseline ? readFile(args.baseline) : null,
  minPerformance: Number(args.min) || MIN_MOBILE_PERFORMANCE,
});
const missing = [!lighthouse.cells.length && 'lighthouse.json', !a11y.runs.length && 'a11y.json'].filter(Boolean);

process.stdout.write(`${verdict.markdown}\n${missing.length ? `\n**Missing reports: ${missing.join(', ')}** (the run broke before writing them).\n` : ''}`);
if (!verdict.passed || missing.length) {
  console.error(`quality: ${verdict.failures.length} failures${missing.length ? `, missing ${missing.join(', ')}` : ''}`);
  process.exitCode = 1;
}
