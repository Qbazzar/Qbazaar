// Confirmation pass (pure part): a finding the baseline does not know fails the gate only when it shows up in every
// capture: the first one and CONFIRM_ROUNDS more of its page, width and phase, each on a fresh page. Live API data, the
// prototype's own timing and a busy runner can each put a finding in one capture; a real regression is in all of them.
// A later round captures only the units that still have a finding, and nothing is loosened: the same ids, at the same
// severities. A capture that breaks proves nothing, so its findings stay (the gate fails closed).
const { splitFindings } = require('./ci');

// Captures after the first one; a finding must be in every one of them to count.
const CONFIRM_ROUNDS = 2;

// A unit with at least this many new findings in one capture was captured in a broken state (a page without its styles,
// a reference whose template shifted), not compared. Two such captures with different ids are not a flake that went away.
const WHOLE_PAGE_FINDINGS = 20;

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
 * dropped. A unit whose second capture broke (`inconclusive`) proves nothing, so its findings stay confirmed; so do
 * the findings of a unit that was a whole-page failure in both captures (`unstable`).
 */
function confirmFindings({ fresh, second, known, inconclusive = new Set() }) {
  const secondFresh = splitFindings(second, known).fresh;
  const stillNew = new Set(secondFresh.map((finding) => finding.id));
  const unstable = unstableUnits(fresh, secondFresh);
  const confirmed = [];
  const dropped = [];
  for (const finding of fresh) {
    if (inconclusive.has(unitKeyOf(finding)) || stillNew.has(finding.id) || unstable.has(unitKeyOf(finding))) confirmed.push(finding);
    else dropped.push(finding);
  }
  return { confirmed, dropped, unstable: [...unstable] };
}

const countByUnit = (findings) => findings.reduce((counts, finding) => counts.set(unitKeyOf(finding), (counts.get(unitKeyOf(finding)) || 0) + 1), new Map());

/** Units that were broken in both captures: a whole-page failure each time, only not with the same ids. */
function unstableUnits(first, second) {
  const secondCounts = countByUnit(second);
  return new Set([...countByUnit(first)].filter(([key, count]) => count >= WHOLE_PAGE_FINDINGS && (secondCounts.get(key) || 0) >= WHOLE_PAGE_FINDINGS).map(([key]) => key));
}

/**
 * Runs the confirmation rounds. `capture(units)` captures those units again and returns `{ second, inconclusive }`
 * (the findings of the captures, and the keys of the units whose capture broke). Returns the confirmed findings (in
 * every round, or in a unit whose capture broke) and the dropped ones with the round that did not find them.
 */
async function confirmInRounds({ fresh, known, capture, rounds = CONFIRM_ROUNDS }) {
  let pending = fresh;
  const dropped = [];
  const broken = [];
  const unstable = [];
  let captured = 0;
  for (let round = 1; round <= rounds && pending.length; round++) {
    const units = recaptureUnits(pending);
    const { second, inconclusive } = await capture(units, round);
    captured += units.length;
    broken.push(...inconclusive);
    const split = confirmFindings({ fresh: pending, second, known, inconclusive: new Set(inconclusive.map((entry) => entry.unit)) });
    unstable.push(...split.unstable);
    dropped.push(...split.dropped.map((finding) => ({ ...finding, droppedInRound: round })));
    pending = split.confirmed;
  }
  return { confirmed: pending, dropped, inconclusive: broken, unstable: [...new Set(unstable)], recaptured: captured };
}

/** Why a run skips the second capture, or null when it runs it. */
function recaptureSkipReason(units, max = MAX_RECAPTURE_UNITS) {
  if (!units.length) return null;
  return units.length > max ? `${units.length} units have new findings (more than ${max}): not captured again, every new finding counts` : null;
}

module.exports = { WHOLE_PAGE_FINDINGS, CONFIRM_ROUNDS, confirmInRounds, MAX_RECAPTURE_UNITS, phaseOf, unitKeyOf, recaptureUnits, newSkips, confirmFindings, recaptureSkipReason };
