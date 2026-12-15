// Confirmation pass (runner): captures again the units that produced findings the baseline does not know, and keeps
// only the findings every capture shares (confirm.js). The dropped ones go to report.json under "unconfirmed".
const fs = require('fs');
const path = require('path');
const { auditPage } = require('./audit');
const { auditRtl } = require('./rtl');
const { runScenario } = require('./scenarios');
const { runFlows } = require('./flows');
const { runSweep } = require('./sweep');
const { selectPages } = require('./pages');
const { ensureBrowser } = require('./browser');
const { Findings } = require('./findings');
const { readBaseline, splitFindings } = require('./ci');
const { recaptureUnits, unitKeyOf, newSkips, confirmInRounds, recaptureSkipReason, CONFIRM_ROUNDS } = require('./confirm');
const { loadScenarios } = require('../scenarios');

const UNIT_RUNNERS = {
  page: (env, unit, viewport) => {
    const pageDef = selectPages(env.config).find((p) => p.id === unit.page);
    if (!pageDef) throw new Error(`page ${unit.page} is not in pages.json`);
    return (env.config.locale === 'ar' ? auditRtl : auditPage)(env, pageDef, viewport);
  },
  scenario: async (env, unit, viewport) => {
    const scenario = loadScenarios().find((s) => s.id === unit.scenario);
    if (!scenario) throw new Error(`scenario ${unit.scenario} not found`);
    await runScenario(env, scenario, viewport);
  },
  flows: (env, unit, viewport, skipped) => runFlows(env, skipped),
  sweep: (env, unit, viewport, skipped) => runSweep(env, skipped),
};

// One unit runs on the run's env with its own findings, notes and a config narrowed to the unit's page and width; the
// browser and the demo session it leaves behind carry on into the rest of the run.
async function inScope(env, overrides, work) {
  const saved = Object.fromEntries(Object.keys(overrides).map((key) => [key, env[key]]));
  Object.assign(env, overrides);
  try {
    return await work();
  } finally {
    Object.assign(env, saved);
  }
}

/** Captures one unit again; `broken` says why the capture proves nothing (it failed or skipped a step this time). */
async function recaptureUnit(env, unit, firstSkipped) {
  const viewport = env.config.viewports.find((v) => v.width === unit.viewport);
  const scope = {
    config: { ...env.config, pages: [unit.page], viewports: [viewport], only: null },
    findings: new Findings(),
    summary: { compared: [] },
    warnings: [],
    swept: new Set(),
  };
  const skipped = [];
  try {
    await ensureBrowser(env);
    await inScope(env, scope, () => UNIT_RUNNERS[unit.kind](env, unit, viewport, skipped));
  } catch (error) {
    return { findings: scope.findings.list, broken: error.message.split(String.fromCharCode(10))[0] };
  }
  const broke = newSkips(firstSkipped, skipped);
  return { findings: scope.findings.list, broken: broke.length ? `${broke[0].what}: ${broke[0].reason}` : null };
}

// The first capture's pictures of a page (the diffs folder) are copied aside before a second capture can overwrite them.
function keepFirstCapture(outDir, units) {
  for (const page of new Set(units.map((unit) => unit.page))) {
    const from = path.join(outDir, 'diffs', page);
    if (fs.existsSync(from)) fs.cpSync(from, path.join(outDir, 'first-capture', page), { recursive: true });
  }
}

/** Counts the dropped findings per unit and prints a workflow warning for each, so a dropped unit is never silent. */
function warnAboutDrops(dropped) {
  const counts = new Map();
  for (const finding of dropped) counts.set(unitKeyOf(finding), (counts.get(unitKeyOf(finding)) || 0) + 1);
  for (const [unit, count] of counts) console.log(`::warning title=Parity findings dropped::${unit}: ${count} findings seen once and not confirmed by a second capture`);
  return Object.fromEntries(counts);
}

/**
 * The confirmation pass over a finished run: returns the findings to report, the dropped (unconfirmed) ones and a
 * summary for report.json. Without new findings it captures nothing.
 */
async function confirmNewFindings(env, skipped, baselineFile) {
  const known = readBaseline(JSON.parse(fs.readFileSync(baselineFile, 'utf8'))).findings;
  const all = env.findings.list;
  const { fresh } = splitFindings(all, known);
  const units = recaptureUnits(fresh);
  const summary = { fresh: fresh.length, units: units.length, recaptured: 0, inconclusive: [], dropped: 0, skippedReason: recaptureSkipReason(units) };
  if (!units.length || summary.skippedReason) {
    if (summary.skippedReason) console.log(`confirmation: ${summary.skippedReason}`);
    return { findings: all, unconfirmed: [], summary };
  }
  keepFirstCapture(env.outDir, units);
  const capture = async (roundUnits, round) => {
    const second = [];
    const inconclusive = [];
    for (const unit of roundUnits) {
      process.stdout.write(`confirm round ${round} ${unit.key} (${unit.ids.length} still new) ... `);
      const result = await recaptureUnit(env, unit, skipped);
      second.push(...result.findings);
      if (result.broken) inconclusive.push({ unit: unit.key, reason: result.broken });
      console.log(result.broken ? `inconclusive (${result.broken})` : 'done');
    }
    return { second, inconclusive };
  };
  const result = await confirmInRounds({ fresh, known, capture });
  const droppedIds = new Set(result.dropped.map((finding) => finding.id));
  Object.assign(summary, { recaptured: result.recaptured, inconclusive: result.inconclusive, dropped: result.dropped.length, droppedUnits: warnAboutDrops(result.dropped), unstable: result.unstable, rounds: CONFIRM_ROUNDS });
  console.log(`confirmation: ${fresh.length} new findings, ${result.confirmed.length} in every capture, ${result.dropped.length} seen once or not in every capture (dropped)`);
  return { findings: all.filter((finding) => !droppedIds.has(finding.id)), unconfirmed: result.dropped, summary };
}

module.exports = { confirmNewFindings, recaptureUnit };
