// Verdicts and job summaries for .github/workflows/web-quality.yml: the parity gate legs, and the Lighthouse + axe job
// (FE-16.17, FE-16.7). Pure functions over the reports the gate, `npm run a11y` and `npm run lighthouse` write.
const { NEEDS_LOGIN } = require('./config');
const { CATEGORIES } = require('./findings');

const BLOCKING_IMPACTS = ['critical', 'serious'];
const MIN_MOBILE_PERFORMANCE = 90;
const TABLE_ROWS = 30;

const cell = (value) => String(value ?? '—').replaceAll('|', '\\|').replace(/\s+/g, ' ').trim();
const table = (headers, rows) => [headers, headers.map(() => '---'), ...rows].map((cells) => `| ${cells.map(cell).join(' | ')} |`).join('\n');

// ---------------------------------------------------------------------------------------------- parity gate

/** One leg's numbers: findings by severity, and whether its signed-in pages were left out for want of the demo login. */
function legRow({ id, report }) {
  if (!report) return { id, broken: true };
  const bySeverity = report.totals?.bySeverity || {};
  return {
    id,
    findings: report.findings.length,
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

/**
 * The parity verdict over every leg. `legs` is [{ id, report }] (report null when the leg wrote none); the gate
 * passes only when every leg wrote a report and no report holds a finding.
 */
function judgeGate(legs, { demoAccount = false } = {}) {
  const rows = legs.map(legRow);
  const reports = legs.map((leg) => leg.report).filter(Boolean);
  const findings = reports.flatMap((report) => report.findings);
  const broken = rows.filter((row) => row.broken).map((row) => row.id);
  const pages = findingsByPage(findings);
  const markdown = [
    '## Web · Parity gate',
    '',
    `**${findings.length} findings**${broken.length ? ` · **no report from ${broken.join(', ')}** (the run broke)` : ''} · reference https://qbazzar.github.io/Qbazaar-front/`,
    '',
    table(['leg', 'findings', 'high', 'medium', 'low', 'skipped'], rows.map((r) => (r.broken ? [r.id, 'no report', '', '', '', ''] : [r.id, r.findings, r.high, r.medium, r.low, r.skipped]))),
    '',
    signedInLine(rows, demoAccount),
    '',
    pages.length ? '### Findings by page' : '',
    pages.length ? table(['page', 'locale', ...CATEGORIES, 'total'], pages.slice(0, TABLE_ROWS).map((p) => [p.page, p.locale, ...CATEGORIES.map((c) => p[c]), p.total])) : '',
    '',
    '### Accepted differences (owner decisions, counted once)',
    '',
    table(['rule', 'occurrences', 'why'], acceptedRows(reports).map((a) => [a.rule, a.count, a.reason])),
    '',
    'The full reports (report.json, report.md, diff PNGs) are in the `parity-report` artifact.',
  ].join('\n');
  return { passed: !findings.length && !broken.length, findings: findings.length, broken, markdown };
}

// ------------------------------------------------------------------------------------------------- axe

/** Every colour the design declares (styles/design-tokens.css), as lowercase #rrggbb. */
function designPalette(css) {
  const expand = (hex) => (hex.length === 4 ? `#${[...hex.slice(1)].map((c) => c + c).join('')}` : hex);
  return new Set((String(css).match(/#[0-9a-f]{3}(?:[0-9a-f]{3})?\b/gi) || []).map((hex) => expand(hex.toLowerCase())));
}

const isDesignPair = (palette, node) => palette.has(String(node.fg).toLowerCase()) && palette.has(String(node.bg).toLowerCase());

/**
 * Serious and critical axe violations of one run, without the contrast failures between two design colours: the owner
 * keeps the exact design colours (never darkened for contrast, 2026-10-08), so those are counted as accepted. A contrast
 * failure with any colour outside the design palette still blocks.
 */
function blockingViolations(run, palette) {
  const blocking = [];
  let acceptedContrast = 0;
  for (const violation of run.violations || []) {
    if (!BLOCKING_IMPACTS.includes(violation.impact)) continue;
    if (violation.id !== 'color-contrast') {
      blocking.push({ rule: violation.id, impact: violation.impact, nodes: violation.nodeCount, example: violation.nodes[0]?.target });
      continue;
    }
    const outside = (violation.contrast || []).filter((node) => !isDesignPair(palette, node));
    acceptedContrast += violation.nodeCount - outside.length;
    if (outside.length) blocking.push({ rule: 'color-contrast', impact: violation.impact, nodes: outside.length, example: outside.map((n) => `${n.fg} on ${n.bg}`).slice(0, 3).join(', ') });
  }
  return { blocking, acceptedContrast };
}

function judgeAxe(runs, palette) {
  const rows = runs.map((run) => {
    if (run.error) return { ...run, notAudited: true, blocking: [], acceptedContrast: 0 };
    return { ...run, ...blockingViolations(run, palette) };
  });
  const failures = [
    ...rows.filter((r) => r.notAudited).map((r) => `axe: ${r.page} ${r.locale} @${r.viewport} not audited (${r.error})`),
    ...rows.flatMap((r) => r.blocking.map((b) => `axe: ${r.page} ${r.locale} @${r.viewport} ${b.impact} ${b.rule} on ${b.nodes} nodes (${b.example || 'no target'})`)),
    ...rows.flatMap((r) => (r.issues || []).map((issue) => `document: ${r.page} ${r.locale} @${r.viewport} ${issue}`)),
  ];
  return { rows, failures };
}

// ------------------------------------------------------------------------------------------------- Lighthouse

function judgeLighthouse(cells, minPerformance = MIN_MOBILE_PERFORMANCE) {
  const mobile = cells.filter((c) => c.form === 'mobile');
  const failures = mobile
    .filter((c) => !c.result || c.result.performance == null || c.result.performance < minPerformance)
    .map((c) => `lighthouse: ${c.page} ${c.locale} mobile performance ${c.result ? c.result.performance : `not measured (${c.error})`} < ${minPerformance}`);
  return { cells: mobile, failures };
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
    ['page', 'locale', 'width', 'serious + critical', 'contrast between design colours (accepted)', 'document checks'],
    rows.map((r) => [r.page, r.locale, r.viewport, r.notAudited ? `not audited: ${r.error}` : r.blocking.reduce((sum, b) => sum + b.nodes, 0), r.acceptedContrast, (r.issues || []).join('; ') || 'ok']),
  );
}

/** The FE-16.7 verdict: mobile performance at or above the bar on every page and locale, and no blocking axe node. */
function judgeQuality({ lighthouse, a11y, palette, minPerformance = MIN_MOBILE_PERFORMANCE }) {
  const lh = judgeLighthouse(lighthouse.cells, minPerformance);
  const axe = judgeAxe(a11y.runs, palette);
  const failures = [...lh.failures, ...axe.failures];
  const markdown = [
    '## Web · Lighthouse + axe',
    '',
    `**${failures.length ? `${failures.length} failures` : 'passed'}** · Lighthouse mobile (simulated throttling, median of the runs) must reach ${minPerformance}; axe must show no serious or critical node.`,
    '',
    '### Lighthouse, mobile',
    '',
    lighthouseTable(lh.cells),
    '',
    '### axe (WCAG 2.0/2.1/2.2 A and AA + best practices)',
    '',
    axeTable(axe.rows),
    '',
    'Contrast failures between two colours of `qbazaar-web/styles/design-tokens.css` are accepted: the owner keeps the exact design colours (never darkened for contrast). Any other colour pair blocks.',
    '',
    failures.length ? '### Failures' : '',
    failures.length ? failures.slice(0, TABLE_ROWS * 2).map((f) => `- ${cell(f)}`).join('\n') : '',
    '',
    'The reports (a11y.md/json, lighthouse.md/json and each Lighthouse run) are in the `quality-report` artifact.',
  ].join('\n');
  return { passed: !failures.length, failures, markdown };
}

module.exports = { judgeGate, designPalette, blockingViolations, judgeAxe, judgeLighthouse, judgeQuality, MIN_MOBILE_PERFORMANCE };
