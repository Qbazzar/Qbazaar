// The confirmation pass (confirm.js): which unit a new finding is captured again in, which findings both captures share,
// and the dropped ones in the reports and the job summary.
const test = require('node:test');
const assert = require('node:assert/strict');
const { phaseOf, unitKeyOf, recaptureUnits, newSkips, confirmFindings, confirmInRounds, recaptureSkipReason, MAX_RECAPTURE_UNITS, CONFIRM_ROUNDS, WHOLE_PAGE_FINDINGS } = require('../src/confirm');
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
  assert.match(verdict.markdown, /Confirmation pass: 1 new findings in 1 units; 1 units captured again, 1 findings seen once, not confirmed \(dropped\)\./);
  assert.match(verdict.markdown, /Seen once, not confirmed/);
  assert.match(verdict.markdown, /\| category \| en \| 1440 \| ca\.h1 \| font-size \| high \| 44px \| 16px \| flaky1 \|/);
  const reproduced = judgeGate([{ id: 'en-1440', report: legReport([finding('keep01')], {
    unconfirmed: [], confirmation: { fresh: 1, units: 1, recaptured: 1, inconclusive: [{ unit: 'page|category|1440', reason: 'capture failed' }], dropped: 0, skippedReason: null },
  }) }]);
  assert.equal(reproduced.passed, false);
  assert.match(reproduced.markdown, /1 second captures broke, so their findings count: page\|category\|1440/);
  assert.doesNotMatch(judgeGate([{ id: 'en-1440', report: legReport([]) }]).markdown, /Confirmation pass|Seen once/);
});

test('the merged report and report.md keep the dropped findings', () => {
  const leg = (unconfirmed) => ({ meta: { locale: 'en', viewports: [1440] }, findings: [], unconfirmed, skipped: [], accepted: [], referenceOnly: [], compared: [], coverage: [] });
  const merged = merge([leg([finding('flaky1')]), leg([finding('flaky1'), finding('flaky2')]), leg(undefined)]);
  assert.deepEqual(merged.unconfirmed.map((f) => f.id), ['flaky1', 'flaky2']);
  const markdown = buildMarkdown({ ...merged, meta: { ...merged.meta, target: 't', reference: 'r', finishedAt: 'now' } });
  assert.match(markdown, /## Seen once, not confirmed \(dropped\)/);
  assert.match(markdown, /flaky2/);
  assert.doesNotMatch(buildMarkdown({ ...leg([]), meta: { ...leg([]).meta, target: 't', reference: 'r', finishedAt: 'now' } }), /Seen once/);
});

// A fake capture: each round returns the findings the page "shows" in that round.
const capturing = (...roundsOfFindings) => {
  const calls = [];
  const capture = async (units, round) => {
    calls.push(units.map((u) => u.key));
    const shown = roundsOfFindings[round - 1];
    if (shown instanceof Error) return { second: [], inconclusive: units.map((u) => ({ unit: u.key, reason: shown.message })) };
    return { second: shown, inconclusive: [] };
  };
  return { capture, calls };
};

test('a finding counts only when it shows up in every capture', async () => {
  const fresh = [finding('real01'), finding('once01', { component: 'ca.aside' }), finding('twice1', { component: 'ca.list' })];
  const run = capturing([finding('real01'), finding('twice1', { component: 'ca.list' })], [finding('real01')]);
  const result = await confirmInRounds({ fresh, known, capture: run.capture });
  assert.equal(CONFIRM_ROUNDS, 2);
  assert.deepEqual(result.confirmed.map((f) => f.id), ['real01']);
  assert.deepEqual(result.dropped.map((f) => [f.id, f.droppedInRound]), [['once01', 1], ['twice1', 2]]);
  assert.equal(run.calls.length, 2);
});

test('a finding gone in the first recapture is not captured a third time, and nothing new means no capture at all', async () => {
  const run = capturing([]);
  const result = await confirmInRounds({ fresh: [finding('once01')], known, capture: run.capture });
  assert.deepEqual(result.confirmed, []);
  assert.equal(run.calls.length, 1);
  const idle = capturing();
  assert.deepEqual((await confirmInRounds({ fresh: [], known, capture: idle.capture })).confirmed, []);
  assert.equal(idle.calls.length, 0);
});

test('a confirmation capture that breaks fails closed: the finding stays', async () => {
  const run = capturing(new Error('capture failed'), new Error('capture failed'));
  const result = await confirmInRounds({ fresh: [finding('real01')], known, capture: run.capture });
  assert.deepEqual(result.confirmed.map((f) => f.id), ['real01']);
  assert.equal(result.inconclusive.length, 2);
  assert.deepEqual(result.dropped, []);
});

test('a step that failed on the reference side is confirmed the same way', async () => {
  const stepFailed = finding('refstep', { component: 'scenario:account-security-modals', state: 'scenario:account-security-modals', property: 'step-failed', page: 'account', severity: 'low' });
  const gone = await confirmInRounds({ fresh: [stepFailed], known, capture: capturing([]).capture });
  assert.deepEqual(gone.dropped.map((f) => f.id), ['refstep']);
  const stays = await confirmInRounds({ fresh: [stepFailed], known, capture: capturing([stepFailed], [stepFailed]).capture });
  assert.deepEqual(stays.confirmed.map((f) => f.id), ['refstep']);
});

// A whole page of findings that differs in each capture: a page captured in a broken state both times.
const wholePage = (prefix, count = WHOLE_PAGE_FINDINGS) => Array.from({ length: count }, (_, i) => finding(`${prefix}${String(i).padStart(3, '0')}`, { component: `pc.card~${i}` }));

test('a unit broken in both captures, with different ids, fails: its findings stay', async () => {
  const first = wholePage('first');
  const result = await confirmInRounds({ fresh: first, known, capture: capturing(wholePage('other'), wholePage('another')).capture });
  assert.equal(result.confirmed.length, first.length);
  assert.deepEqual(result.dropped, []);
  assert.deepEqual(result.unstable, ['page|category|1440']);
});

test('a whole page that was broken once and fine the second time is dropped, as is a small difference between two captures', async () => {
  const once = await confirmInRounds({ fresh: wholePage('first'), known, capture: capturing([]).capture });
  assert.equal(once.dropped.length, WHOLE_PAGE_FINDINGS);
  assert.deepEqual(once.unstable, []);
  const small = await confirmInRounds({ fresh: wholePage('first', WHOLE_PAGE_FINDINGS - 1), known, capture: capturing(wholePage('other', WHOLE_PAGE_FINDINGS - 1)).capture });
  assert.equal(small.dropped.length, WHOLE_PAGE_FINDINGS - 1);
});

test('the summary names the units that were broken in both captures', () => {
  const verdict = judgeGate([{ id: 'en-1440', report: legReport(wholePage('first'), { confirmation: { fresh: 20, units: 1, recaptured: 1, inconclusive: [], unstable: ['page|category|1440'], dropped: 0, skippedReason: null } }) }]);
  assert.equal(verdict.passed, false);
  assert.match(verdict.markdown, /Broken in both captures .* page\|category\|1440/);
});
