// Confirmation pass (pure part): a finding the baseline does not know fails the gate only when a second capture of
// its page, width and phase finds it again. Live API data (the all-categories cards), the prototype's own timing and a
// busy runner can each put a finding in one capture; a real regression is in both. The second capture runs only for
// the units that produced new findings (recapture.js); nothing is loosened: the same ids, at the same severities.
const { splitFindings } = require('./ci');

// More units than this is a change across the site, not a flake: the run stays strict and does not double its time.
const MAX_RECAPTURE_UNITS = 10;

/** The phase that produced a finding, read from its component and state names, and the scenario it came from. */
function phaseOf(finding) {
  const component = String(finding.component || '');
  const scenario = /^scenario:([^:\s>]+)/.exec(String(finding.state || '')) || /^scenario:([^:\s>]+)/.exec(component);
  if (scenario) return { kind: 'scenario', scenario: scenario[1] };
  if (component.startsWith('flow:')) return { kind: 'flows' };
  if (component.startsWith('inv:')) return { kind: 'sweep' };
  return { kind: 'page' };
}

/** The unit a finding is captured again in: its phase on its page at its width (a scenario is its own unit). */
function unitKeyOf(finding) {
  const phase = phaseOf(finding);
  return [phase.kind, phase.scenario || finding.page, finding.viewport].join('|');
}

/** The units to capture again for these new findings, one per phase, page (or scenario) and width. */
function recaptureUnits(fresh) {
  const units = new Map();
  for (const finding of fresh) {
    const key = unitKeyOf(finding);
    const phase = phaseOf(finding);
    const unit = units.get(key) || { key, kind: phase.kind, page: finding.page, viewport: finding.viewport, scenario: phase.scenario || null, ids: [] };
    unit.ids.push(finding.id);
    units.set(key, unit);
  }
  return [...units.values()];
}

const skipKey = (entry) => `${entry.what}|${entry.reason}`;

/** Skipped entries of a second capture that the first one did not have: a step that broke this time. */
function newSkips(first, second) {
  const seen = new Set(first.map(skipKey));
  return second.filter((entry) => !seen.has(skipKey(entry)));
}

/**
 * Splits the new findings of the first capture into confirmed (the second capture found the same id, still new) and
 * dropped. A unit whose second capture broke (`inconclusive`) proves nothing, so its findings stay confirmed.
 */
function confirmFindings({ fresh, second, known, inconclusive = new Set() }) {
  const stillNew = new Set(splitFindings(second, known).fresh.map((finding) => finding.id));
  const confirmed = [];
  const dropped = [];
  for (const finding of fresh) {
    if (inconclusive.has(unitKeyOf(finding)) || stillNew.has(finding.id)) confirmed.push(finding);
    else dropped.push(finding);
  }
  return { confirmed, dropped };
}

/** Why a run skips the second capture, or null when it runs it. */
function recaptureSkipReason(units, max = MAX_RECAPTURE_UNITS) {
  if (!units.length) return null;
  return units.length > max ? `${units.length} units have new findings (more than ${max}): not captured again, every new finding counts` : null;
}

module.exports = { MAX_RECAPTURE_UNITS, phaseOf, unitKeyOf, recaptureUnits, newSkips, confirmFindings, recaptureSkipReason };
