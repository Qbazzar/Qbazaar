// The confirmation pass (confirm.js): which unit a new finding is captured again in, which findings both captures share,
// and the dropped ones in the reports and the job summary.
const test = require('node:test');
const assert = require('node:assert/strict');
const { phaseOf, unitKeyOf, recaptureUnits, newSkips, confirmFindings, recaptureSkipReason, MAX_RECAPTURE_UNITS } = require('../src/confirm');
const { judgeGate } = require('../src/ci');
const { buildMarkdown } = require('../src/report');
const { merge } = require('../scripts/merge-reports');

const finding = (id, extra = {}) => ({ id, page: 'category', viewport: 1440, locale: 'en', component: 'ca.h1', state: 'default', property: 'font-size', category: 'typography', severity: 'high', ref: '44px', target: '16px', ...extra });
const known = { kkkkkkkkkkkk: { severity: 'medium', what: 'a residual' } };

test('a finding is captured again in the phase that produced it', () => {
  assert.deepEqual(phaseOf(finding('a')), { kind: 'page' });
  assert.deepEqual(phaseOf(finding('b', { component: 'scenario:product-share-modal:modal-open', state: 'scenario:product-share-modal' })), { kind: 'scenario', scenario: 'product-share-modal' });
  assert.deepEqual(phaseOf(finding('c', { component: 'scenario:category-filter-sheet:sheet-open > t:filter', state: 'scenario:category-filter-sheet' })), { kind: 'scenario', scenario: 'category-filter-sheet' });
  assert.deepEqual(phaseOf(finding('d', { component: 'scenario:home-hero-distance', state: 'default' })), { kind: 'scenario', scenario: 'home-hero-distance' });
  assert.deepEqual(phaseOf(finding('e', { component: 'flow:ac.card', state: 'flow' })), { kind: 'flows' });
  assert.deepEqual(phaseOf(finding('f', { component: 'inv:pc.card.fav', state: 'hover' })), { kind: 'sweep' });
  assert.deepEqual(phaseOf(finding('g', { component: 'rtl:Login before Sign Up', locale: 'ar' })), { kind: 'page' });
  assert.equal(unitKeyOf(finding('h', { viewport: 744 })), 'page|category|744');
  assert.equal(unitKeyOf(finding('i', { component: 'scenario:product-share-modal:modal-open', state: 'scenario:product-share-modal', page: 'product' })), 'scenario|product-share-modal|1440');
});

test('new findings group into one unit per phase, page or scenario, and width', () => {
  const units = recaptureUnits([
    finding('a1'), finding('a2', { component: 'ca.aside' }), finding('a3', { viewport: 390 }),
    finding('b1', { page: 'parent-category', viewport: 744, component: 'inv:pc.card.fav' }),
    finding('c1', { page: 'product', component: 'scenario:product-share-modal:modal-open', state: 'scenario:product-share-modal' }),
  ]);
  assert.deepEqual(units.map((u) => [u.key, u.ids]), [
    ['page|category|1440', ['a1', 'a2']],
    ['page|category|390', ['a3']],
    ['sweep|parent-category|744', ['b1']],
    ['scenario|product-share-modal|1440', ['c1']],
  ]);
  assert.equal(units[3].page, 'product');
  assert.equal(units[3].scenario, 'product-share-modal');
});

test('only findings both captures share stay; a second capture that broke proves nothing', () => {
  const fresh = [finding('keep01'), finding('flaky1', { component: 'ca.aside' }), finding('flow01', { component: 'flow:ac.card', state: 'flow', page: 'all-categories' })];
  const second = [finding('keep01')];
  const plain = confirmFindings({ fresh, second, known });
  assert.deepEqual(plain.confirmed.map((f) => f.id), ['keep01']);
  assert.deepEqual(plain.dropped.map((f) => f.id), ['flaky1', 'flow01']);
  const broken = confirmFindings({ fresh, second, known, inconclusive: new Set(['flows|all-categories|1440']) });
  assert.deepEqual(broken.confirmed.map((f) => f.id), ['keep01', 'flow01']);
  assert.deepEqual(broken.dropped.map((f) => f.id), ['flaky1']);
});

test('a finding worse than the baseline must be worse in the second capture too', () => {
  const worse = finding('kkkkkkkkkkkk', { severity: 'high' });
  assert.deepEqual(confirmFindings({ fresh: [worse], second: [worse], known }).confirmed.map((f) => f.id), ['kkkkkkkkkkkk']);
  const back = confirmFindings({ fresh: [worse], second: [{ ...worse, severity: 'medium' }], known });
  assert.deepEqual(back.dropped.map((f) => f.id), ['kkkkkkkkkkkk']);
});

test('a skip the first capture did not have marks a broken second capture', () => {
  const first = [{ what: 'flows all-categories@1440', reason: 'ac.more: destination has no target route' }];
  const again = [...first, { what: 'flow ac.card on all-categories@1440', reason: 'failed: Timeout 5000ms exceeded' }];
  assert.deepEqual(newSkips(first, first), []);
  assert.deepEqual(newSkips(first, again), [again[1]]);
});

test('a change across many units is not captured again: the run stays strict', () => {
  const units = (n) => Array.from({ length: n }, (_, i) => ({ key: `page|p${i}|1440` }));
  assert.equal(recaptureSkipReason([]), null);
  assert.equal(recaptureSkipReason(units(MAX_RECAPTURE_UNITS)), null);
  assert.match(recaptureSkipReason(units(MAX_RECAPTURE_UNITS + 1)), /not captured again, every new finding counts/);
});

const legReport = (findings, extra = {}) => ({ meta: { locale: 'en' }, findings, skipped: [], accepted: [], totals: { bySeverity: {} }, ...extra });

test('the gate passes on findings a second capture dropped and lists them in the summary', () => {
  const dropped = finding('flaky1');
  const verdict = judgeGate([{ id: 'en-1440', report: legReport([], {
    unconfirmed: [dropped],
    confirmation: { fresh: 1, units: 1, recaptured: 1, inconclusive: [], dropped: 1, skippedReason: null },
  }) }]);
  assert.equal(verdict.passed, true);
  assert.equal(verdict.dropped, 1);
  assert.match(verdict.markdown, /Confirmation pass: 1 new findings in 1 units; 1 units captured again, 1 findings not reproduced \(dropped\)\./);
  assert.match(verdict.markdown, /Not reproduced on a second capture/);
  assert.match(verdict.markdown, /\| category \| en \| 1440 \| ca\.h1 \| font-size \| high \| 44px \| 16px \| flaky1 \|/);
  const reproduced = judgeGate([{ id: 'en-1440', report: legReport([finding('keep01')], {
    unconfirmed: [], confirmation: { fresh: 1, units: 1, recaptured: 1, inconclusive: [{ unit: 'page|category|1440', reason: 'capture failed' }], dropped: 0, skippedReason: null },
  }) }]);
  assert.equal(reproduced.passed, false);
  assert.match(reproduced.markdown, /1 second captures broke, so their findings count: page\|category\|1440/);
  assert.doesNotMatch(judgeGate([{ id: 'en-1440', report: legReport([]) }]).markdown, /Confirmation pass|Not reproduced/);
});

test('the merged report and report.md keep the dropped findings', () => {
  const leg = (unconfirmed) => ({ meta: { locale: 'en', viewports: [1440] }, findings: [], unconfirmed, skipped: [], accepted: [], referenceOnly: [], compared: [], coverage: [] });
  const merged = merge([leg([finding('flaky1')]), leg([finding('flaky1'), finding('flaky2')]), leg(undefined)]);
  assert.deepEqual(merged.unconfirmed.map((f) => f.id), ['flaky1', 'flaky2']);
  const markdown = buildMarkdown({ ...merged, meta: { ...merged.meta, target: 't', reference: 'r', finishedAt: 'now' } });
  assert.match(markdown, /## Not reproduced \(dropped\)/);
  assert.match(markdown, /flaky2/);
  assert.doesNotMatch(buildMarkdown({ ...leg([]), meta: { ...leg([]).meta, target: 't', reference: 'r', finishedAt: 'now' } }), /Not reproduced/);
});
