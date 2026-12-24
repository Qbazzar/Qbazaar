#!/usr/bin/env node
// The parity verdict of .github/workflows/web-quality.yml: reads each leg's report, merges them per locale into
// <out>/<locale> (report.json, report.md, diffs/), prints the job summary (Markdown) and exits 1 on a finding the
// baseline does not know (or knows at a lower severity), or on a leg that wrote no report.
// Usage: node scripts/ci-gate.js <legs dir> <out dir> --legs en-1440,en-744,en-390,ar [--baseline baseline.json]
const fs = require('fs');
const path = require('path');
const { parseArgs } = require('../src/config');
const { judgeGate } = require('../src/ci');
const { mergeRuns } = require('./merge-reports');
const { writeRatios } = require('../src/ratios');

const [legsDir, outDir] = process.argv.slice(2);
const args = parseArgs(process.argv.slice(2));
if (!legsDir || !outDir || !args.legs) throw new Error('usage: node scripts/ci-gate.js <legs dir> <out dir> --legs a,b [--baseline file]');

const legIds = String(args.legs).split(',');
const legDir = (id) => path.join(legsDir, `parity-${id}`);
const readReport = (id) => {
  const file = path.join(legDir(id), 'report.json');
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : null;
};
const legs = legIds.map((id) => ({ id, report: readReport(id) }));
// A named baseline must exist: a typo in the path would otherwise turn the gate strict without a word.
const baseline = args.baseline ? JSON.parse(fs.readFileSync(String(args.baseline), 'utf8')) : null;

const byLocale = new Map();
for (const leg of legs.filter((l) => l.report)) byLocale.set(leg.report.meta.locale, [...(byLocale.get(leg.report.meta.locale) || []), legDir(leg.id)]);
for (const [locale, dirs] of byLocale) mergeRuns(path.join(outDir, locale), dirs);

// Every leg's pixel measurements in one table, so two runs can be compared (scripts/compare-ratios.js).
writeRatios(path.join(outDir, 'ratios.json'), legs.map((leg) => leg.report).filter(Boolean));

// --title / --baseline-name / --require-coverage: the local-stack job names itself and its own baseline, and fails when a
// leg lost pages (demo login failed, a phase stopped, a capture broke); the production job passes none of them.
const verdict = judgeGate(legs, {
  demoAccount: process.env.DEMO_ACCOUNT === 'true',
  baseline,
  ...(args.title && { title: String(args.title) }),
  ...(args['baseline-name'] && { baselineFile: String(args['baseline-name']) }),
  requireCoverage: Boolean(args['require-coverage']),
});
process.stdout.write(`${verdict.markdown}\n`);
if (!verdict.passed) {
  console.error(`parity gate: ${verdict.fresh} new findings (${verdict.findings} in all)${verdict.lost.length ? `, ${verdict.lost.length} skipped for lost coverage` : ''}${verdict.broken.length ? `, no report from ${verdict.broken.join(', ')}` : ''}`);
  process.exitCode = 1;
}
