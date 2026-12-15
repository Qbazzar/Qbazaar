const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const path = require('path');
const { NEEDS_LOGIN } = require('../src/config');
const { judgeGate, designPalette, acceptedContrastPairs, blockingViolations, judgeLighthouse, judgeQuality } = require('../src/ci');
const { baselineFindings, formatBaseline } = require('../scripts/baseline');

const report = (findings, skipped = []) => ({
  meta: { locale: 'en' },
  findings,
  skipped,
  accepted: [{ rule: 'arabic-font', count: 3, reason: 'Noto Kufi Arabic' }],
  totals: { bySeverity: findings.reduce((acc, f) => ({ ...acc, [f.severity]: (acc[f.severity] || 0) + 1 }), {}) },
});
const finding = { id: 'aaaaaaaaaaaa', page: 'index', viewport: 1440, locale: 'en', component: 'header', property: 'color', category: 'colour', severity: 'high' };

test('the gate passes only when every leg wrote a report without findings', () => {
  assert.equal(judgeGate([{ id: 'en-1440', report: report([]) }, { id: 'ar', report: report([]) }]).passed, true);
  const withFinding = judgeGate([{ id: 'en-1440', report: report([finding]) }]);
  assert.equal(withFinding.passed, false);
  assert.equal(withFinding.findings, 1);
  assert.equal(withFinding.fresh, 1);
  assert.match(withFinding.markdown, /\| index \| en \| 0 \| 1 \|/);
  assert.match(withFinding.markdown, /New findings \(they fail the check\)/);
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

test('a job that requires coverage fails when a leg lost the login or a phase, and names the pages', () => {
  const lose = (skipped) => judgeGate([{ id: 'en-1440', report: report([], skipped) }, { id: 'ar', report: report([]) }], { requireCoverage: true });
  const cases = [
    [{ what: 'demo login', reason: 'QB_DEMO_EMAIL / QB_DEMO_PASSWORD are set but the login did not leave /login' }, 'demo login'],
    [{ what: 'account', reason: NEEDS_LOGIN }, 'account'],
    [{ what: 'flows', reason: 'stopped: browser closed' }, 'flows'],
    [{ what: 'wallet @1440', reason: 'capture failed: timeout' }, 'wallet @1440'],
    [{ what: 'scenario account-edit-name-modal @1440', reason: 'run failed: no element' }, 'scenario account-edit-name-modal'],
  ];
  for (const [skip, name] of cases) {
    const verdict = lose([skip]);
    assert.equal(verdict.passed, false, skip.reason);
    assert.deepEqual(verdict.lost.map((l) => l.leg), ['en-1440']);
    assert.match(verdict.markdown, /Coverage lost \(fails the check\)/);
    assert.ok(verdict.markdown.includes(name), name);
  }
  assert.equal(lose([{ what: 'x', reason: 'warning: a click changes nothing' }, { what: 'y', reason: 'the target page shows no saved ads (live data)' }]).passed, true);
});

test('coverage is not judged unless the job asks for it, so the production gate keeps its rules', () => {
  const lost = report([], [{ what: 'account', reason: NEEDS_LOGIN }, { what: 'flows', reason: 'stopped: x' }]);
  assert.equal(judgeGate([{ id: 'en-1440', report: lost }], { demoAccount: true }).passed, true);
  assert.equal(judgeGate([{ id: 'en-1440', report: lost }]).passed, true);
});

test('the summary carries the title and the baseline file the job names', () => {
  const baseline = { parity: { measuredOn: { run: '1', head: 'abcdef0123456789' }, findings: { aaaaaaaaaaaa: { severity: 'high', what: 'x' } } } };
  const local = judgeGate([{ id: 'en-1440', report: report([finding]) }], { baseline, title: 'Parity · local stack', baselineFile: 'tools/parity/baseline-local.json' });
  assert.match(local.markdown, /^## Parity · local stack/);
  assert.match(local.markdown, /baseline-local\.json/);
  assert.doesNotMatch(local.markdown, /Web · Parity gate|baseline\.json`/);
  const production = judgeGate([{ id: 'en-1440', report: report([finding]) }], { baseline });
  assert.match(production.markdown, /^## Web · Parity gate/);
  assert.match(production.markdown, /tools\/parity\/baseline\.json/);
});

const baselineOf = (findings) => ({ parity: { measuredOn: { run: '1', head: 'abcdef0123456789' }, findings } });

test('a finding the baseline lists is reported but passes; a new one or a worse one fails', () => {
  const known = baselineOf({ [finding.id]: { severity: 'high', what: 'index 1440 en header color' } });
  const passed = judgeGate([{ id: 'en-1440', report: report([finding]) }], { baseline: known });
  assert.equal(passed.passed, true);
  assert.deepEqual([passed.findings, passed.fresh, passed.known], [1, 0, 1]);
  assert.match(passed.markdown, /1 findings: 0 new, 1 known in the baseline/);
  assert.match(passed.markdown, /holds the 1 findings of Actions run \[1\]/);

  const other = { ...finding, id: 'bbbbbbbbbbbb' };
  const fresh = judgeGate([{ id: 'en-1440', report: report([finding, other]) }], { baseline: known });
  assert.equal(fresh.passed, false);
  assert.equal(fresh.fresh, 1);
  assert.match(fresh.markdown, /\| bbbbbbbbbbbb \|/);

  const lower = baselineOf({ [finding.id]: { severity: 'medium', what: 'index 1440 en header color' } });
  assert.equal(judgeGate([{ id: 'en-1440', report: report([finding]) }], { baseline: lower }).passed, false);
  assert.equal(judgeGate([{ id: 'en-1440', report: report([{ ...finding, severity: 'low' }]) }], { baseline: lower }).passed, true);
});

test('the gate counts accepted baseline entries (those with a why) apart from the residuals', () => {
  const known = baselineOf({
    cccccccccccc: { severity: 'low', what: 'index 1440 en residual thing' },
    dddddddddddd: { severity: 'low', what: 'index 1440 en accepted thing', why: 'owner decision, accepted exception' },
  });
  const verdict = judgeGate([{ id: 'en-1440', report: report([]) }], { baseline: known });
  assert.match(verdict.markdown, /holds the 2 findings of/);
  assert.match(verdict.markdown, /\*\*1 residual, 1 accepted\*\*/);
  assert.match(verdict.markdown, /- index 1440 en accepted thing/);
  assert.doesNotMatch(verdict.markdown, /- index 1440 en residual thing/);
  const strict = judgeGate([{ id: 'en-1440', report: report([finding]) }], { baseline: known });
  assert.equal(strict.passed, false);
});

test('the gate names the baseline findings a run no longer found', () => {
  const verdict = judgeGate([{ id: 'en-1440', report: report([]) }], { baseline: baselineOf({ cccccccccccc: { severity: 'low', what: 'x' } }) });
  assert.equal(verdict.passed, true);
  assert.deepEqual(verdict.gone, ['cccccccccccc']);
  assert.match(verdict.markdown, /1 baseline findings were not found in this run/);
});

test('the baseline script keeps one finding per line, sorted, and the quality section as it was', () => {
  const findings = baselineFindings([report([{ ...finding, id: 'dddddddddddd', page: 'search' }, finding])]);
  assert.deepEqual(Object.keys(findings), ['aaaaaaaaaaaa', 'dddddddddddd']);
  assert.deepEqual(Object.values(findings).map((entry) => entry.what), ['index 1440 en header color', 'search 1440 en header color']);
  const text = formatBaseline({ about: ['a'], parity: { task: 'FE-16.17', findings }, quality: { floors: { category: 73 } } });
  assert.match(text, /\n {6}"aaaaaaaaaaaa": \{"severity":"high","what":"index 1440 en header color"\},\n {6}"dddddddddddd": /);
  assert.deepEqual(JSON.parse(text).quality, { floors: { category: 73 } });
});

test('a baseline refresh keeps the why of an accepted entry and drops an id no run found with its why', () => {
  const previous = {
    aaaaaaaaaaaa: { severity: 'high', what: 'old', why: 'owner decision' },
    eeeeeeeeeeee: { severity: 'low', what: 'gone', why: 'owner decision' },
  };
  const refreshed = baselineFindings([report([finding, { ...finding, id: 'dddddddddddd', page: 'search' }])], previous);
  assert.equal(refreshed.aaaaaaaaaaaa.why, 'owner decision');
  assert.equal(refreshed.aaaaaaaaaaaa.what, 'index 1440 en header color');
  assert.equal('why' in refreshed.dddddddddddd, false);
  assert.equal('eeeeeeeeeeee' in refreshed, false);
});

test('the design palette reads every declared colour as lowercase #rrggbb', () => {
  const palette = designPalette('--qb-brand: #F38057; --qb-white: #fff; --qb-line: #e0e0e0; color: #12345678;');
  assert.ok(palette.has('#f38057'));
  assert.ok(palette.has('#ffffff'));
  assert.ok(palette.has('#e0e0e0'));
  assert.equal(palette.size, 3);
});

const palette = designPalette('#f38057 #ffffff #9e9e9e');
const pairs = acceptedContrastPairs({ pairs: [
  { fg: '#FFFFFF', bg: '#f38057', tokens: 'qb-on-brand on qb-brand', where: 'buttons' },
  { fg: '#9e9e9e', bg: '#ffffff', tokens: 'qb-ink-subtle on qb-surface', where: 'meta text' },
  { fg: '#777777', bg: '#ffffff', tokens: 'not a token', where: 'nowhere' },
] }, palette);
const contrast = (list) => ({ id: 'color-contrast', impact: 'serious', nodeCount: list.length, nodes: [{ target: '.x' }], contrast: list.map(([fg, bg]) => ({ fg, bg })) });

test('only documented pairs of two design colours are accepted contrast', () => {
  assert.deepEqual([...pairs.keys()], ['#ffffff on #f38057', '#9e9e9e on #ffffff']);
  const accepted = blockingViolations({ violations: [contrast([['#ffffff', '#f38057'], ['#9e9e9e', '#ffffff'], ['#ffffff', '#f38057']])] }, pairs);
  assert.deepEqual(accepted.blocking, []);
  assert.equal(accepted.acceptedContrast, 3);
  assert.deepEqual(accepted.accepted, { '#ffffff on #f38057': 2, '#9e9e9e on #ffffff': 1 });
  // Both colours are design tokens, but the pair is not documented: a token on the wrong background blocks.
  const undocumented = blockingViolations({ violations: [contrast([['#f38057', '#9e9e9e'], ['#777777', '#ffffff']])] }, pairs);
  assert.equal(undocumented.acceptedContrast, 0);
  assert.equal(undocumented.blocking[0].nodes, 2);
  assert.match(undocumented.blocking[0].example, /#f38057 on #9e9e9e, #777777 on #ffffff/);
});

test('a serious rule blocks unless the baseline lists it on that page and width with no more nodes', () => {
  const dots = { id: 'target-size', impact: 'serious', nodeCount: 12, nodes: [{ target: '.dot' }] };
  const moderate = { id: 'region', impact: 'moderate', nodeCount: 9, nodes: [] };
  const strict = blockingViolations({ page: 'home', viewport: 390, violations: [dots, moderate] }, pairs);
  assert.deepEqual(strict.blocking, [{ rule: 'target-size', impact: 'serious', nodes: 12, example: '.dot' }]);
  const knownAxe = [{ page: 'home', viewport: 390, rule: 'target-size', nodes: 12 }];
  const known = blockingViolations({ page: 'home', viewport: 390, violations: [dots] }, pairs, knownAxe);
  assert.deepEqual([known.blocking.length, known.known.length], [0, 1]);
  assert.equal(blockingViolations({ page: 'home', viewport: 390, violations: [{ ...dots, nodeCount: 13 }] }, pairs, knownAxe).blocking.length, 1);
  assert.equal(blockingViolations({ page: 'home', viewport: 1440, violations: [dots] }, pairs, knownAxe).blocking.length, 1);
  assert.equal(blockingViolations({ page: 'search', viewport: 390, violations: [dots] }, pairs, knownAxe).blocking.length, 1);
});

const cellOf = (page, locale, performance) => ({ page, locale, form: 'mobile', result: { performance, accessibility: 96, fcp: 900, lcp: 1800, tbt: 120, cls: 0, speedIndex: 1500, bytes: 400000, benchmarkIndex: 1800, opportunities: [] } });

test('mobile performance must reach the bar on every page and locale', () => {
  assert.deepEqual(judgeLighthouse([cellOf('home', 'ar', 92), cellOf('home', 'en', 90)]).failures, []);
  const low = judgeLighthouse([cellOf('home', 'ar', 89), { page: 'login', locale: 'en', form: 'mobile', error: 'lighthouse exited with 1' }, { ...cellOf('home', 'ar', 10), form: 'desktop' }]);
  assert.equal(low.failures.length, 2);
  assert.match(low.failures[0], /home ar mobile performance 89 < 90/);
  assert.match(low.failures[1], /not measured/);
});

test('a page under the bar passes at or above its baseline floor and fails under it', () => {
  const floors = { category: 73 };
  const verdict = judgeLighthouse([cellOf('category', 'ar', 73), cellOf('category', 'en', 72), cellOf('search', 'en', 80)], 90, floors);
  assert.equal(verdict.known.length, 1);
  assert.match(verdict.known[0], /category ar mobile performance 73 < 90, at or above its baseline floor 73/);
  assert.equal(verdict.failures.length, 2);
  assert.match(verdict.failures[0], /category en mobile performance 72 < 90 and under its baseline floor 73/);
  assert.match(verdict.failures[1], /search en mobile performance 80 < 90$/);
  assert.equal(judgeLighthouse([{ page: 'category', locale: 'ar', form: 'mobile', error: 'timeout' }], 90, floors).failures.length, 1);
  assert.deepEqual(judgeLighthouse([cellOf('category', 'ar', 91), cellOf('category', 'en', 90)], 90, floors).cleared, ['category']);
});

test('the quality verdict joins Lighthouse, axe and the document checks, and lists the accepted pairs', () => {
  const a11y = { runs: [{ page: 'home', locale: 'ar', viewport: 390, issues: [], violations: [contrast([['#ffffff', '#f38057']])] }] };
  const passed = judgeQuality({ lighthouse: { cells: [cellOf('home', 'ar', 95)] }, a11y, acceptedPairs: pairs });
  assert.equal(passed.passed, true);
  assert.match(passed.markdown, /\| home \| ar \| 95 \|/);
  assert.match(passed.markdown, /\| #ffffff on #f38057 \| qb-on-brand on qb-brand \| buttons \| 1 \|/);
  assert.match(passed.markdown, /\| #9e9e9e on #ffffff \| qb-ink-subtle on qb-surface \| meta text \| 0 \|/);
  const failed = judgeQuality({ lighthouse: { cells: [cellOf('home', 'ar', 95)] }, a11y: { runs: [{ ...a11y.runs[0], issues: ['html dir is "ltr", expected "rtl"'] }, { page: 'login', locale: 'en', viewport: 390, error: 'timeout' }] }, acceptedPairs: pairs });
  assert.equal(failed.passed, false);
  assert.equal(failed.failures.length, 2);
  const baseline = { quality: { measuredOn: { run: '2', head: 'abcdef01' }, floors: { category: 73 }, axe: [] } };
  const known = judgeQuality({ lighthouse: { cells: [cellOf('category', 'ar', 79)] }, a11y, acceptedPairs: pairs, baseline });
  assert.equal(known.passed, true);
  assert.equal(known.known.length, 1);
  assert.match(known.markdown, /1 known residuals \(baseline\)/);
  assert.match(known.markdown, /at or above its floor \(category 73\)/);
});

test('the committed baseline and contrast pairs are well formed and use design colours only', () => {
  const root = path.join(__dirname, '..');
  const tokens = designPalette(fs.readFileSync(path.join(root, '..', '..', 'qbazaar-web', 'styles', 'design-tokens.css'), 'utf8'));
  const listed = JSON.parse(fs.readFileSync(path.join(root, 'accepted-contrast.json'), 'utf8')).pairs;
  for (const pair of listed) {
    assert.ok(tokens.has(pair.fg) && tokens.has(pair.bg), `${pair.fg} on ${pair.bg} is not a pair of design tokens`);
    assert.ok(pair.tokens && pair.where, `${pair.fg} on ${pair.bg} needs its tokens and where it is drawn`);
  }
  assert.equal(acceptedContrastPairs({ pairs: listed }, tokens).size, listed.length);

  const baseline = JSON.parse(fs.readFileSync(path.join(root, 'baseline.json'), 'utf8'));
  for (const [id, entry] of Object.entries(baseline.parity.findings)) {
    assert.match(id, /^[0-9a-f]{12}$/);
    assert.ok(['low', 'medium', 'high'].includes(entry.severity), `${id}: severity ${entry.severity}`);
  }
  for (const floor of Object.values(baseline.quality.floors)) assert.ok(floor > 0 && floor < 90);
  for (const rule of baseline.quality.axe) assert.ok(rule.page && rule.rule && rule.nodes > 0 && rule.why);
});

test('a merged report lists every width its legs covered', () => {
  const { merge } = require('../scripts/merge-reports');
  const leg = (viewports) => ({ meta: { locale: 'en', viewports }, findings: [], skipped: [], accepted: [], referenceOnly: [], compared: [], coverage: [] });
  assert.deepEqual(merge([leg([1440]), leg([744]), leg([390])]).meta.viewports, [1440, 744, 390]);
  assert.equal(merge([leg([1440]), leg([390])]).meta.runs, 2);
});
