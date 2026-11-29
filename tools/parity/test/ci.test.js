const test = require('node:test');
const assert = require('node:assert/strict');
const { NEEDS_LOGIN } = require('../src/config');
const { judgeGate, designPalette, blockingViolations, judgeLighthouse, judgeQuality } = require('../src/ci');

const report = (findings, skipped = []) => ({
  meta: { locale: 'en' },
  findings,
  skipped,
  accepted: [{ rule: 'arabic-font', count: 3, reason: 'Noto Kufi Arabic' }],
  totals: { bySeverity: findings.reduce((acc, f) => ({ ...acc, [f.severity]: (acc[f.severity] || 0) + 1 }), {}) },
});
const finding = { page: 'index', locale: 'en', category: 'colour', severity: 'high' };

test('the gate passes only when every leg wrote a report without findings', () => {
  assert.equal(judgeGate([{ id: 'en-1440', report: report([]) }, { id: 'ar', report: report([]) }]).passed, true);
  const withFinding = judgeGate([{ id: 'en-1440', report: report([finding]) }]);
  assert.equal(withFinding.passed, false);
  assert.equal(withFinding.findings, 1);
  assert.match(withFinding.markdown, /\| index \| en \| 0 \| 1 \|/);
  const broken = judgeGate([{ id: 'en-1440', report: report([]) }, { id: 'en-390', report: null }]);
  assert.equal(broken.passed, false);
  assert.deepEqual(broken.broken, ['en-390']);
});

test('the gate summary says when the signed-in pages were skipped for want of the demo secrets', () => {
  const skipped = judgeGate([{ id: 'en-1440', report: report([], [{ what: 'account', reason: NEEDS_LOGIN }]) }]);
  assert.equal(skipped.passed, true);
  assert.match(skipped.markdown, /Signed-in pages: \*\*skipped\*\*/);
  assert.match(skipped.markdown, /QB_DEMO_EMAIL/);
  assert.match(skipped.markdown, /\| arabic-font \| 3 \|/);
  assert.doesNotMatch(judgeGate([{ id: 'en-1440', report: report([]) }]).markdown, /skipped\*\*/);
});

test('the design palette reads every declared colour as lowercase #rrggbb', () => {
  const palette = designPalette('--qb-brand: #F38057; --qb-white: #fff; --qb-line: #e0e0e0; color: #12345678;');
  assert.ok(palette.has('#f38057'));
  assert.ok(palette.has('#ffffff'));
  assert.ok(palette.has('#e0e0e0'));
  assert.equal(palette.size, 3);
});

const palette = designPalette('#f38057 #ffffff #9e9e9e');
const contrast = (pairs) => ({ id: 'color-contrast', impact: 'serious', nodeCount: pairs.length, nodes: [{ target: '.x' }], contrast: pairs.map(([fg, bg]) => ({ fg, bg })) });

test('contrast between two design colours is accepted; any other pair and other serious rules block', () => {
  const accepted = blockingViolations({ violations: [contrast([['#ffffff', '#f38057'], ['#9e9e9e', '#ffffff']])] }, palette);
  assert.deepEqual(accepted, { blocking: [], acceptedContrast: 2 });
  const mixed = blockingViolations({ violations: [contrast([['#ffffff', '#f38057'], ['#777777', '#ffffff']])] }, palette);
  assert.equal(mixed.acceptedContrast, 1);
  assert.equal(mixed.blocking[0].nodes, 1);
  assert.match(mixed.blocking[0].example, /#777777 on #ffffff/);
  const other = blockingViolations({ violations: [{ id: 'target-size', impact: 'serious', nodeCount: 4, nodes: [{ target: '.dot' }] }, { id: 'region', impact: 'moderate', nodeCount: 9, nodes: [] }] }, palette);
  assert.deepEqual(other.blocking, [{ rule: 'target-size', impact: 'serious', nodes: 4, example: '.dot' }]);
});

const cellOf = (page, locale, performance) => ({ page, locale, form: 'mobile', result: { performance, accessibility: 96, fcp: 900, lcp: 1800, tbt: 120, cls: 0, speedIndex: 1500, bytes: 400000, benchmarkIndex: 1800, opportunities: [] } });

test('mobile performance must reach the bar on every page and locale', () => {
  assert.deepEqual(judgeLighthouse([cellOf('home', 'ar', 92), cellOf('home', 'en', 90)]).failures, []);
  const low = judgeLighthouse([cellOf('home', 'ar', 89), { page: 'login', locale: 'en', form: 'mobile', error: 'lighthouse exited with 1' }, { ...cellOf('home', 'ar', 10), form: 'desktop' }]);
  assert.equal(low.failures.length, 2);
  assert.match(low.failures[0], /home ar mobile performance 89 < 90/);
  assert.match(low.failures[1], /not measured/);
});

test('the quality verdict joins Lighthouse, axe and the document checks', () => {
  const a11y = { runs: [{ page: 'home', locale: 'ar', viewport: 390, issues: [], violations: [contrast([['#ffffff', '#f38057']])] }] };
  const passed = judgeQuality({ lighthouse: { cells: [cellOf('home', 'ar', 95)] }, a11y, palette });
  assert.equal(passed.passed, true);
  assert.match(passed.markdown, /\| home \| ar \| 95 \|/);
  const failed = judgeQuality({ lighthouse: { cells: [cellOf('home', 'ar', 95)] }, a11y: { runs: [{ ...a11y.runs[0], issues: ['html dir is "ltr", expected "rtl"'] }, { page: 'login', locale: 'en', viewport: 390, error: 'timeout' }] }, palette });
  assert.equal(failed.passed, false);
  assert.equal(failed.failures.length, 2);
});

test('a merged report lists every width its legs covered', () => {
  const { merge } = require('../scripts/merge-reports');
  const leg = (viewports) => ({ meta: { locale: 'en', viewports }, findings: [], skipped: [], accepted: [], referenceOnly: [], compared: [], coverage: [] });
  assert.deepEqual(merge([leg([1440]), leg([744]), leg([390])]).meta.viewports, [1440, 744, 390]);
  assert.equal(merge([leg([1440]), leg([390])]).meta.runs, 2);
});
