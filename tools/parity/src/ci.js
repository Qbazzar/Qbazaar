// Verdicts and job summaries for .github/workflows/web-quality.yml: the parity gate legs, and the Lighthouse + axe job
// (FE-16.17, FE-16.7). Pure functions over the reports the gate, `npm run a11y` and `npm run lighthouse` write.
// A baseline (baseline.json) lists the residuals known on main while those tasks are open: they are reported with
// their numbers but do not fail a check, while anything new or worse does. Without a baseline every check is strict.
const { NEEDS_LOGIN } = require('./config');
const { CATEGORIES } = require('./findings');

const BLOCKING_IMPACTS = ['critical', 'serious'];
const MIN_MOBILE_PERFORMANCE = 90;
const TABLE_ROWS = 30;
const SEVERITY_RANK = { low: 1, medium: 2, high: 3 };

const cell = (value) => String(value ?? '—').replaceAll('|', '\\|').replace(/\s+/g, ' ').trim();
const table = (headers, rows) => [headers, headers.map(() => '---'), ...rows].map((cells) => `| ${cells.map(cell).join(' | ')} |`).join('\n');
const bulletList = (lines) => lines.slice(0, TABLE_ROWS * 2).map((line) => `- ${cell(line)}`).join('\n');

// ---------------------------------------------------------------------------------------------- baseline

/**
 * baseline.json in the shape the verdicts use: the parity findings, and the quality floors and axe rules, each section
 * with the run it was measured by. null or {} is an empty baseline, so every check is strict.
 */
function readBaseline(json) {
  const data = json || {};
  return {
    parityMeasuredOn: data.parity?.measuredOn || null,
    findings: data.parity?.findings || {},
    qualityMeasuredOn: data.quality?.measuredOn || null,
    floors: data.quality?.floors || {},
    axe: data.quality?.axe || [],
  };
}

function measuredOnText(measuredOn) {
  if (!measuredOn || !measuredOn.run) return 'an earlier run';
  return `Actions run [${measuredOn.run}](https://github.com/Qbazzar/Qbazaar/actions/runs/${measuredOn.run}) on head \`${String(measuredOn.head).slice(0, 8)}\``;
}

/** A finding the baseline knows at the same or a higher severity. A finding that got worse counts as new. */
const isKnownFinding = (finding, known) => Boolean(known) && (SEVERITY_RANK[finding.severity] || 0) <= (SEVERITY_RANK[known.severity] || 0);

/** Splits findings into known (in the baseline) and new, and lists the baseline ids this run did not find. */
function splitFindings(findings, known) {
  const seen = new Set(findings.map((finding) => finding.id));
  return {
    known: findings.filter((finding) => isKnownFinding(finding, known[finding.id])),
    fresh: findings.filter((finding) => !isKnownFinding(finding, known[finding.id])),
    gone: Object.keys(known).filter((id) => !seen.has(id)),
  };
}

// ---------------------------------------------------------------------------------------------- parity gate

/** One leg's numbers: findings by severity, new ones, and the signed-in pages left out for want of the demo login. */
function legRow({ id, report }, known) {
  if (!report) return { id, broken: true };
  const bySeverity = report.totals?.bySeverity || {};
  return {
    id,
    findings: report.findings.length,
    fresh: splitFindings(report.findings, known).fresh.length,
    high: bySeverity.high || 0,
    medium: bySeverity.medium || 0,
    low: bySeverity.low || 0,
    signedInSkipped: report.skipped.filter((s) => s.reason === NEEDS_LOGIN).length,
    skipped: report.skipped.length,
  };
}

function findingsByPage(findings) {
  const pages = new Map();
  for (const finding of findings) {
    const key = `${finding.page}|${finding.locale}`;
    const row = pages.get(key) || { page: finding.page, locale: finding.locale, total: 0, ...Object.fromEntries(CATEGORIES.map((c) => [c, 0])) };
    row[finding.category] = (row[finding.category] || 0) + 1;
    row.total += 1;
    pages.set(key, row);
  }
  return [...pages.values()].sort((a, b) => b.total - a.total);
}

function acceptedRows(reports) {
  const rules = new Map();
  for (const entry of reports.flatMap((report) => report.accepted || [])) {
    const seen = rules.get(entry.rule) || { rule: entry.rule, count: 0, reason: entry.reason };
    seen.count += entry.count;
    rules.set(entry.rule, seen);
  }
  return [...rules.values()];
}

function signedInLine(rows, demoAccount) {
  const skipped = rows.reduce((sum, row) => sum + (row.signedInSkipped || 0), 0);
  if (!skipped) return demoAccount ? 'Signed-in pages: compared with the demo account.' : '';
  return `Signed-in pages: **skipped** (${skipped} pages, scenarios, flows and sweeps across the legs). The repository secrets `
    + '`QB_DEMO_EMAIL` and `QB_DEMO_PASSWORD` are not set, so the gate ran the public pages only; they run once both secrets exist.';
}

/** Baseline entries with a "why" are owner-accepted exceptions; the others are residuals the task still has to fix. */
function countBaseline(findings) {
  const entries = Object.values(findings);
  const accepted = entries.filter((entry) => entry.why);
  return { total: entries.length, accepted: accepted.map((entry) => entry.what), residuals: entries.length - accepted.length };
}

function acceptedLines(accepted) {
  if (!accepted.length) return [];
  return ['', 'Accepted exceptions (an owner decision with its reason in the baseline; they stay when FE-16.17 closes):', bulletList(accepted)];
}

function gateBaselineLines(split, known, baselineFile) {
  const { total, accepted, residuals } = countBaseline(known.findings);
  if (!total) return [];
  return [
    `Baseline: \`${baselineFile}\` holds the ${total} findings of ${measuredOnText(known.parityMeasuredOn)} (FE-16.17 is open). `
      + 'They are reported here and do not fail the check; a finding outside it, or one at a higher severity, does.',
    '',
    `**${residuals} ${residuals === 1 ? 'residual' : 'residuals'}, ${accepted.length} accepted**: FE-16.17 can close when the residuals reach 0.`,
    ...acceptedLines(accepted),
    ...(split.gone.length ? ['', `**${split.gone.length} baseline findings were not found in this run**: once they stay fixed, drop them with \`npm run baseline\` (tools/parity/README.md, CI).`] : []),
    '',
  ];
}

// A run that lost part of its coverage reports no finding for what it never compared, so a verdict on findings alone
// would pass it. Only a job that expects every page (the local stack, with its own demo login) asks for this check.
const LOST_COVERAGE = /^(stopped:|capture failed|run failed)/;
const lostCoverage = (skipped) => skipped.filter((s) => s.what === 'demo login' || s.reason === NEEDS_LOGIN || LOST_COVERAGE.test(s.reason || ''));

function lostCoverageLines(lost) {
  if (!lost.length) return [];
  return [
    '### Coverage lost (fails the check)',
    '',
    'The run did not compare these, so a clean result would say nothing about them:',
    '',
    table(['leg', 'what', 'reason'], lost.slice(0, TABLE_ROWS).map((l) => [l.leg, l.what, l.reason])),
    lost.length > TABLE_ROWS ? `\n… and ${lost.length - TABLE_ROWS} more in the report.` : '',
    '',
  ];
}

const FINDING_HEADERS = ['page', 'locale', 'width', 'component', 'property', 'severity', 'reference', 'target', 'id'];
const findingRow = (f) => [f.page, f.locale, f.viewport, f.component, f.property || f.note, f.severity, f.ref, f.target, f.id];

/** What the legs' confirmation passes did (report.confirmation): units captured again, findings kept and dropped. */
function confirmationLines(reports) {
  const passes = reports.map((report) => report.confirmation).filter(Boolean);
  const sum = (key) => passes.reduce((total, pass) => total + (pass[key] || 0), 0);
  if (!sum('fresh')) return [];
  const inconclusive = passes.flatMap((pass) => pass.inconclusive || []);
  const strict = passes.map((pass) => pass.skippedReason).filter(Boolean);
  const unstable = passes.flatMap((pass) => pass.unstable || []);
  return [
    `Confirmation pass: ${sum('fresh')} new findings in ${sum('units')} units; ${sum('recaptured')} units captured again, `
      + `${sum('dropped')} findings seen once, not confirmed (dropped).`
      + (inconclusive.length ? ` ${inconclusive.length} second captures broke, so their findings count: ${inconclusive.map((i) => i.unit).join(', ')}.` : '')
      + (unstable.length ? ` Broken in both captures (a whole page of findings each time, with different ids), so their findings count: ${unstable.join(', ')}.` : '')
      + (strict.length ? ` Not captured again: ${strict.join('; ')}.` : ''),
    '',
  ];
}

function unconfirmedLines(unconfirmed) {
  if (!unconfirmed.length) return [];
  return [
    '### Seen once, not confirmed (dropped: they do not fail the check)',
    '',
    'Each leg captures the page, width and phase of a new finding up to two more times on a fresh page; these were not in every capture '
      + '(live API data, the prototype\'s load order, a busy runner). A real regression is in all of them and stays under "New findings". '
      + 'How often they come up is worth a look: the same ids again and again point at a fixture that is not steady.',
    '',
    table(FINDING_HEADERS, unconfirmed.slice(0, TABLE_ROWS).map(findingRow)),
    unconfirmed.length > TABLE_ROWS ? `\n… and ${unconfirmed.length - TABLE_ROWS} more in the \`parity-report\` artifact.` : '',
    '',
  ];
}

function newFindingsLines(fresh) {
  if (!fresh.length) return [];
  return [
    '### New findings (they fail the check)',
    '',
    table(FINDING_HEADERS, fresh.slice(0, TABLE_ROWS).map(findingRow)),
    fresh.length > TABLE_ROWS ? `\n… and ${fresh.length - TABLE_ROWS} more in the \`parity-report\` artifact.` : '',
    '',
  ];
}

/**
 * The parity verdict over every leg. `legs` is [{ id, report }] (report null when the leg wrote none); the gate
 * passes only when every leg wrote a report and no report holds a finding the baseline does not know.
 */
function judgeGate(legs, { demoAccount = false, baseline = null, title = 'Web · Parity gate', baselineFile = 'tools/parity/baseline.json', requireCoverage = false } = {}) {
  const known = readBaseline(baseline);
  const rows = legs.map((leg) => legRow(leg, known.findings));
  const reports = legs.map((leg) => leg.report).filter(Boolean);
  const findings = reports.flatMap((report) => report.findings);
  const split = splitFindings(findings, known.findings);
  const broken = rows.filter((row) => row.broken).map((row) => row.id);
  const pages = findingsByPage(findings);
  const unconfirmed = reports.flatMap((report) => report.unconfirmed || []);
  const lost = requireCoverage ? legs.filter((leg) => leg.report).flatMap((leg) => lostCoverage(leg.report.skipped).map((s) => ({ leg: leg.id, ...s }))) : [];
  const markdown = [
    `## ${title}`,
    '',
    `**${findings.length} findings: ${split.fresh.length} new, ${split.known.length} known in the baseline**${broken.length ? ` · **no report from ${broken.join(', ')}** (the run broke)` : ''} · reference https://qbazzar.github.io/Qbazaar-front/`,
    '',
    ...gateBaselineLines(split, known, baselineFile),
    table(['leg', 'findings', 'new', 'high', 'medium', 'low', 'skipped'], rows.map((r) => (r.broken ? [r.id, 'no report', '', '', '', '', ''] : [r.id, r.findings, r.fresh, r.high, r.medium, r.low, r.skipped]))),
    '',
    signedInLine(rows, demoAccount),
    '',
    ...confirmationLines(reports),
    ...lostCoverageLines(lost),
    ...newFindingsLines(split.fresh),
    ...unconfirmedLines(unconfirmed),
    pages.length ? '### Findings by page' : '',
    pages.length ? table(['page', 'locale', ...CATEGORIES, 'total'], pages.slice(0, TABLE_ROWS).map((p) => [p.page, p.locale, ...CATEGORIES.map((c) => p[c]), p.total])) : '',
    '',
    '### Accepted differences (owner decisions, counted once)',
    '',
    table(['rule', 'occurrences', 'why'], acceptedRows(reports).map((a) => [a.rule, a.count, a.reason])),
    '',
    'The full reports (report.json, report.md, diff PNGs) are in the `parity-report` artifact.',
  ].join('\n');
  return { passed: !split.fresh.length && !broken.length && !lost.length, lost, findings: findings.length, fresh: split.fresh.length, known: split.known.length, gone: split.gone, broken, dropped: unconfirmed.length, markdown };
}

// ------------------------------------------------------------------------------------------------- axe

/** Every colour the design declares (styles/design-tokens.css), as lowercase #rrggbb. */
function designPalette(css) {
  const expand = (hex) => (hex.length === 4 ? `#${[...hex.slice(1)].map((c) => c + c).join('')}` : hex);
  return new Set((String(css).match(/#[0-9a-f]{3}(?:[0-9a-f]{3})?\b/gi) || []).map((hex) => expand(hex.toLowerCase())));
}

const pairKey = (fg, bg) => `${String(fg).toLowerCase()} on ${String(bg).toLowerCase()}`;

/**
 * The contrast pairs the owner's exact-colours rule covers (accepted-contrast.json), keyed "fg on bg". A listed pair
 * counts only while both of its colours are still design tokens.
 */
function acceptedContrastPairs(json, palette) {
  const pairs = (json && json.pairs) || [];
  return new Map(pairs
    .filter((pair) => palette.has(String(pair.fg).toLowerCase()) && palette.has(String(pair.bg).toLowerCase()))
    .map((pair) => [pairKey(pair.fg, pair.bg), pair]));
}

/** A serious axe rule the baseline lists for this page (and width, when it names one), with no more nodes than it recorded. */
const isKnownViolation = (run, violation, knownAxe) => knownAxe.some((known) => known.page === run.page && known.rule === violation.id
  && (known.viewport == null || known.viewport === run.viewport) && violation.nodeCount <= known.nodes);

/**
 * Serious and critical axe violations of one run. A contrast failure of a documented pair is accepted: the owner keeps
 * the exact design colours (never darkened for contrast, 2026-10-08). Any other pair blocks, and so does every other
 * serious rule the baseline does not list.
 */
function blockingViolations(run, acceptedPairs, knownAxe = []) {
  const blocking = [];
  const known = [];
  const accepted = {};
  for (const violation of run.violations || []) {
    if (!BLOCKING_IMPACTS.includes(violation.impact)) continue;
    if (violation.id !== 'color-contrast') {
      const entry = { rule: violation.id, impact: violation.impact, nodes: violation.nodeCount, example: violation.nodes[0]?.target };
      (isKnownViolation(run, violation, knownAxe) ? known : blocking).push(entry);
      continue;
    }
    const outside = [];
    for (const node of violation.contrast || []) {
      const key = pairKey(node.fg, node.bg);
      if (acceptedPairs.has(key)) accepted[key] = (accepted[key] || 0) + 1;
      else outside.push(key);
    }
    if (outside.length) blocking.push({ rule: 'color-contrast', impact: violation.impact, nodes: outside.length, example: [...new Set(outside)].slice(0, 3).join(', ') });
  }
  return { blocking, known, accepted, acceptedContrast: Object.values(accepted).reduce((sum, count) => sum + count, 0) };
}

function judgeAxe(runs, acceptedPairs, knownAxe = []) {
  const rows = runs.map((run) => {
    if (run.error) return { ...run, notAudited: true, blocking: [], known: [], accepted: {}, acceptedContrast: 0 };
    return { ...run, ...blockingViolations(run, acceptedPairs, knownAxe) };
  });
  const describe = (r, v) => `axe: ${r.page} ${r.locale} @${r.viewport} ${v.impact} ${v.rule} on ${v.nodes} nodes (${v.example || 'no target'})`;
  const failures = [
    ...rows.filter((r) => r.notAudited).map((r) => `axe: ${r.page} ${r.locale} @${r.viewport} not audited (${r.error})`),
    ...rows.flatMap((r) => r.blocking.map((b) => describe(r, b))),
    ...rows.flatMap((r) => (r.issues || []).map((issue) => `document: ${r.page} ${r.locale} @${r.viewport} ${issue}`)),
  ];
  return { rows, failures, known: rows.flatMap((r) => r.known.map((k) => describe(r, k))) };
}

// ------------------------------------------------------------------------------------------------- Lighthouse

/**
 * Mobile performance must reach the bar on every page and locale. A page the baseline gives a floor passes under the
 * bar while it stays at or above the floor (known, FE-16.18 open); under the floor, or not measured, it fails.
 */
function judgeLighthouse(cells, minPerformance = MIN_MOBILE_PERFORMANCE, floors = {}) {
  const mobile = cells.filter((c) => c.form === 'mobile');
  const failures = [];
  const known = [];
  for (const c of mobile) {
    const score = c.result ? c.result.performance : null;
    if (score != null && score >= minPerformance) continue;
    const floor = floors[c.page];
    const line = `lighthouse: ${c.page} ${c.locale} mobile performance ${score ?? `not measured (${c.error || 'no score'})`} < ${minPerformance}`;
    if (score != null && floor != null && score >= floor) known.push(`${line}, at or above its baseline floor ${floor}`);
    else failures.push(score != null && floor != null ? `${line} and under its baseline floor ${floor}` : line);
  }
  const cleared = Object.keys(floors).filter((page) => {
    const scored = mobile.filter((c) => c.page === page);
    return scored.length > 0 && scored.every((c) => c.result?.performance >= minPerformance);
  });
  return { cells: mobile, failures, known, cleared };
}

const seconds = (ms) => (ms == null ? '—' : (ms / 1000).toFixed(2));

function lighthouseTable(cells) {
  return table(
    ['page', 'locale', 'performance', 'accessibility', 'FCP (s)', 'LCP (s)', 'TBT (ms)', 'CLS', 'SI (s)', 'KB', 'CPU index', 'top savings'],
    cells.map(({ page, locale, result: r, error }) => (r
      ? [page, locale, r.performance, r.accessibility, seconds(r.fcp), seconds(r.lcp), Math.round(r.tbt ?? 0), r.cls == null ? '—' : r.cls.toFixed(3), seconds(r.speedIndex), Math.round((r.bytes || 0) / 1024), r.benchmarkIndex, (r.opportunities || []).join(', ')]
      : [page, locale, error || 'no result', '', '', '', '', '', '', '', '', ''])),
  );
}

function axeTable(rows) {
  return table(
    ['page', 'locale', 'width', 'serious + critical (blocking)', 'known (baseline)', 'accepted contrast nodes', 'document checks'],
    rows.map((r) => [
      r.page, r.locale, r.viewport,
      r.notAudited ? `not audited: ${r.error}` : r.blocking.reduce((sum, b) => sum + b.nodes, 0),
      r.known.reduce((sum, k) => sum + k.nodes, 0),
      r.acceptedContrast,
      (r.issues || []).join('; ') || 'ok',
    ]),
  );
}

/** Every documented pair with the nodes this run found it on, so the accepted pairs are listed, not only counted. */
function acceptedPairsTable(rows, acceptedPairs) {
  const nodes = {};
  for (const row of rows) for (const [key, count] of Object.entries(row.accepted)) nodes[key] = (nodes[key] || 0) + count;
  return table(
    ['pair (text on background)', 'tokens', 'where the web draws it', 'nodes in this run'],
    [...acceptedPairs.entries()].map(([key, pair]) => [key, pair.tokens, pair.where, nodes[key] || 0]),
  );
}

function qualityBaselineLines(known, lh, minPerformance) {
  const floors = Object.entries(known.floors).map(([page, floor]) => `${page} ${floor}`).join(', ');
  if (!floors && !known.axe.length) return [];
  return [
    `Baseline: \`tools/parity/baseline.json\`, measured by ${measuredOnText(known.qualityMeasuredOn)} (FE-16.18 and FE-16.7 are open). `
      + `A page under ${minPerformance} passes only at or above its floor (${floors || 'none'}); an axe rule it lists passes only on its page and width with no more nodes. Everything else is judged as above.`,
    ...(lh.cleared.length ? ['', `**${lh.cleared.join(', ')} reached ${minPerformance} in every locale**: remove the floor from the baseline.`] : []),
    '',
  ];
}

/**
 * The FE-16.7 verdict: mobile performance at or above the bar (or its baseline floor) on every page and locale, and no
 * serious or critical axe node outside the documented contrast pairs and the baseline.
 */
function judgeQuality({ lighthouse, a11y, acceptedPairs, baseline = null, minPerformance = MIN_MOBILE_PERFORMANCE }) {
  const known = readBaseline(baseline);
  const lh = judgeLighthouse(lighthouse.cells, minPerformance, known.floors);
  const axe = judgeAxe(a11y.runs, acceptedPairs, known.axe);
  const failures = [...lh.failures, ...axe.failures];
  const residuals = [...lh.known, ...axe.known];
  const markdown = [
    '## Web · Lighthouse + axe',
    '',
    `**${failures.length ? `${failures.length} failures` : 'passed'}**${residuals.length ? ` · ${residuals.length} known residuals (baseline)` : ''} · Lighthouse mobile (simulated throttling, median of the runs) must reach ${minPerformance}; axe must show no serious or critical node.`,
    '',
    ...qualityBaselineLines(known, lh, minPerformance),
    '### Lighthouse, mobile',
    '',
    lighthouseTable(lh.cells),
    '',
    '### axe (WCAG 2.0/2.1/2.2 A and AA + best practices)',
    '',
    axeTable(axe.rows),
    '',
    '### Accepted contrast pairs (owner rule: the exact design colours are kept, never darkened)',
    '',
    'Only the pairs listed in `tools/parity/accepted-contrast.json` are accepted, each while both colours are design tokens; any other pair blocks.',
    '',
    acceptedPairsTable(axe.rows, acceptedPairs),
    '',
    failures.length ? '### Failures' : '',
    failures.length ? bulletList(failures) : '',
    '',
    residuals.length ? '### Known residuals (baseline: reported, not failing)' : '',
    residuals.length ? bulletList(residuals) : '',
    '',
    'The reports (a11y.md/json, lighthouse.md/json and each Lighthouse run) are in the `quality-report` artifact.',
  ].join('\n');
  return { passed: !failures.length, failures, known: residuals, markdown };
}

module.exports = {
  readBaseline,
  splitFindings,
  judgeGate,
  designPalette,
  acceptedContrastPairs,
  blockingViolations,
  judgeAxe,
  judgeLighthouse,
  judgeQuality,
  MIN_MOBILE_PERFORMANCE,
};
