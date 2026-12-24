#!/usr/bin/env node
// Merges the report.json files of several runs (a full baseline is run in chunks) into one report.json + report.md.
// Usage: node scripts/merge-reports.js <out dir> <run dir> [<run dir> ...]
const fs = require('fs');
const path = require('path');
const { writeReports } = require('../src/report');

function readRun(dir) {
  return JSON.parse(fs.readFileSync(path.join(dir, 'report.json'), 'utf8'));
}

// An element counts as exercised when any chunk exercised it, so the unexercised set is the intersection.
function mergeCoverage(runs) {
  const groups = new Map();
  for (const entry of runs.flatMap((r) => r.coverage || [])) {
    const seen = groups.get(entry.group);
    if (!seen) { groups.set(entry.group, { ...entry }); continue; }
    seen.unexercised = seen.unexercised.filter((id) => entry.unexercised.includes(id));
  }
  return [...groups.values()].map((g) => ({ ...g, exercised: g.elements - g.unexercised.length }));
}

// Accepted differences add up across chunks: occurrences sum, pages and examples join.
function mergeAccepted(runs) {
  const rules = new Map();
  for (const entry of runs.flatMap((r) => r.accepted || [])) {
    const seen = rules.get(entry.rule) || { ...entry, count: 0, pages: [], examples: [] };
    seen.count += entry.count;
    seen.pages = [...new Set([...seen.pages, ...entry.pages])];
    seen.examples = [...seen.examples, ...entry.examples].slice(0, 5);
    rules.set(entry.rule, seen);
  }
  return [...rules.values()];
}

function merge(runs) {
  const findings = new Map();
  const unconfirmed = new Map();
  const skipped = new Map();
  const compared = [];
  const ratios = [];
  for (const run of runs) {
    run.findings.forEach((f) => findings.set(f.id, f));
    (run.unconfirmed || []).forEach((f) => unconfirmed.set(f.id, f));
    run.skipped.forEach((s) => skipped.set(`${s.what}|${s.reason}`, s));
    compared.push(...(run.compared || []));
    ratios.push(...(run.ratios || []));
  }
  const last = runs[runs.length - 1];
  // Chunks may each cover one width (the CI legs), so the merged run lists every width any chunk covered.
  const viewports = [...new Set(runs.flatMap((r) => r.meta.viewports || []))].sort((a, b) => b - a);
  return { meta: { ...last.meta, viewports, runs: runs.length }, findings: [...findings.values()], unconfirmed: [...unconfirmed.values()], accepted: mergeAccepted(runs), skipped: [...skipped.values()], referenceOnly: last.referenceOnly, compared, coverage: mergeCoverage(runs), ratios };
}

/** Merges run directories into outDir (report.json, report.md, diffs/); returns the merged totals. */
function mergeRuns(outDir, runDirs) {
  const totals = writeReports(path.resolve(outDir), merge(runDirs.map(readRun)));
  runDirs.forEach((dir) => {
    const diffs = path.join(dir, 'diffs');
    if (fs.existsSync(diffs)) fs.cpSync(diffs, path.join(path.resolve(outDir), 'diffs'), { recursive: true });
  });
  return totals;
}

if (require.main === module) {
  const [outDir, ...runDirs] = process.argv.slice(2);
  if (!outDir || !runDirs.length) throw new Error('usage: node scripts/merge-reports.js <out dir> <run dir> [...]');
  const totals = mergeRuns(outDir, runDirs);
  console.log(`${totals.findings} findings merged from ${runDirs.length} runs`);
}

module.exports = { merge, mergeRuns, readRun };
