const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const path = require('path');
const { execFileSync, spawnSync } = require('child_process');
const { PNG } = require('pngjs');
const { Findings } = require('../src/findings');
const { UnitComparer } = require('../src/unit');
const { pixelmatchVersion, diffImages } = require('../src/pixels');
const { ratiosTable, writeRatios, compareRatios } = require('../src/ratios');
const { formatComparison } = require('../scripts/compare-ratios');
const { merge } = require('../scripts/merge-reports');

const OUT = path.join(__dirname, '..', 'out', 'test-ratios');

const solid = (grey, changed = 0) => {
  const png = new PNG({ width: 10, height: 10 });
  png.data.fill(grey);
  for (let i = 3; i < png.data.length; i += 4) png.data[i] = 255;
  png.data.fill(0, 0, changed * 4);
  for (let i = 0; i < changed; i++) png.data[i * 4 + 3] = 255;
  return PNG.sync.write(png);
};

// A page whose every crop is the given picture.
const pageShowing = (buffer) => {
  const locator = { first: () => locator, scrollIntoViewIfNeeded: async () => {}, screenshot: async () => buffer,
    // paintOffset reads the box's place on the page; isRound, its corners.
    evaluate: async (fn) => (String(fn).includes('scrollX') ? [0, 0] : false) };
  return { locator: () => locator };
};

const comparerFor = (findings, ref, target) => new UnitComparer({
  ref: { page: pageShowing(ref) }, target: { page: pageShowing(target) }, findings, base: { page: 'index', viewport: 1440, locale: 'en' },
});

const row = (key, ratio, extra = {}) => ({ key, page: key.split('|')[1], ratio, totalPixels: 100, pass: ratio < 0.02, ...extra });

test('every pixel crop is recorded, passing or not, and only a failing one is a finding', async (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const findings = new Findings();
  const unit = { name: 'header', refSel: 'a', tgtSel: 'a' };
  await comparerFor(findings, solid(255), solid(255)).pixelDiff(unit, OUT);
  await comparerFor(findings, solid(255), solid(0)).pixelDiff(unit, OUT);
  const [same, different] = findings.ratios;
  assert.deepEqual(same, { key: 'en|index|1440|header|default', page: 'index', viewport: 1440, locale: 'en', component: 'header', state: 'default', ratio: 0, diffPixels: 0, totalPixels: 100, threshold: 0.02, pass: true });
  assert.deepEqual([different.key, different.diffPixels, different.pass], ['en|index|1440|header|default#2', 100, false]);
  assert.equal(findings.list.length, 1);
});

test('a crop at exactly the ratio threshold fails the gate', async (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const findings = new Findings();
  await comparerFor(findings, solid(255), solid(255, 2)).pixelDiff({ name: 'header', refSel: 'a', tgtSel: 'a' }, OUT);
  const [measured] = findings.ratios;
  assert.deepEqual([measured.diffPixels, measured.ratio, measured.pass], [2, 0.02, false]);
  assert.equal(findings.list.length, 1);
});

test('the colour threshold falls between white against grey 223 and against grey 224', async (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const against = async (grey) => (await diffImages(solid(255), solid(grey), path.join(OUT, `grey-${grey}.png`))).ratio;
  assert.deepEqual([await against(223), await against(224)], [1, 0]);
});

test('merged chunks keep every row, and a report without ratios adds none', () => {
  const run = (ratios) => ({ meta: { locale: 'en', viewports: [1440] }, findings: [], skipped: [], referenceOnly: [], ...(ratios && { ratios }) });
  assert.deepEqual(merge([run([row('en|a|1440|x|default', 0)]), run(), run([row('en|b|390|y|default', 0.1)])]).ratios.map((r) => r.page), ['a', 'b']);
});

test('the table of a run holds what measured it and its rows in key order', (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const meta = { locale: 'en', viewports: [390], pixelmatch: pixelmatchVersion(), colourThreshold: 0.1 };
  const reports = [{ meta, ratios: [row('en|b|390|y|default', 0)] }, { meta, ratios: [row('en|a|390|x|default', 0)] }];
  writeRatios(path.join(OUT, 'ratios.json'), reports);
  const written = JSON.parse(fs.readFileSync(path.join(OUT, 'ratios.json'), 'utf8'));
  assert.deepEqual(written, ratiosTable(reports));
  assert.deepEqual(written.rows.map((r) => r.page), ['a', 'b']);
  assert.match(written.runs[0].pixelmatch, /^\d+\./);
});

test('two tables compare per crop and per page', () => {
  const measured = (pixelmatch) => ({ pixelmatch, colourThreshold: 0.1 });
  const a = { runs: [measured('7.2.0'), measured('7.2.0')], rows: [row('en|a|1440|x|default', 0.01), row('en|a|1440|y|default', 0.05), row('en|b|1440|gone|default', 0)] };
  const b = { runs: [measured('8.0.0')], rows: [row('en|a|1440|x|default', 0.03), row('en|a|1440|y|default', 0.04), row('en|b|1440|new|default', 0)] };
  const result = compareRatios(a, b);
  assert.equal(result.deltas[0].key, 'en|a|1440|x|default');
  assert.equal(result.deltas[0].flipped, true);
  assert.ok(Math.abs(result.maxDelta - 0.02) < 1e-9);
  assert.deepEqual(result.pages.map((p) => [p.page, p.crops]), [['a', 2]]);
  assert.deepEqual([result.onlyInA, result.onlyInB], [['en|b|1440|gone|default'], ['en|b|1440|new|default']]);
  assert.match(formatComparison(result), /^A: pixelmatch 7\.2\.0 · colourThreshold 0\.1\nB: pixelmatch 8\.0\.0 · colourThreshold 0\.1\n/);
  assert.match(formatComparison(result), /max delta 2\.000%.*1 pass\/fail flips/);
});

test('the largest difference counts whichever way it goes, and a crop of another size is marked', () => {
  const a = { rows: [row('en|a|1440|x|default', 0.05), row('en|a|1440|y|default', 0.01)] };
  const b = { rows: [row('en|a|1440|x|default', 0.01), row('en|a|1440|y|default', 0.02, { totalPixels: 120 })] };
  const result = compareRatios(a, b);
  assert.equal(result.deltas[0].key, 'en|a|1440|x|default');
  assert.ok(Math.abs(result.maxDelta - 0.04) < 1e-9);
  assert.ok(Math.abs(result.pages[0].maxDelta - 0.04) < 1e-9);
  assert.deepEqual(result.deltas.map((d) => d.resized), [false, true]);
});

const writeJson = (file, value) => {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, JSON.stringify(value));
  return file;
};

const script = (name) => path.join(__dirname, '..', 'scripts', name);

test('comparing two tables with no crop in common fails', (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const a = writeJson(path.join(OUT, 'a.json'), { rows: [row('en|a|1440|x|default', 0)] });
  const b = writeJson(path.join(OUT, 'b.json'), { rows: [row('en|b|1440|y|default', 0)] });
  const run = spawnSync(process.execPath, [script('compare-ratios.js'), a, b], { encoding: 'utf8' });
  assert.notEqual(run.status, 0);
  assert.match(run.stderr, /no crop is in both tables/);
});

test('the gate script writes every leg\'s rows into ratios.json', (t) => {
  t.after(() => fs.rmSync(OUT, { recursive: true, force: true }));
  const leg = (width, key) => writeJson(path.join(OUT, 'legs', `parity-en-${width}`, 'report.json'),
    { meta: { locale: 'en', viewports: [width] }, findings: [], skipped: [], referenceOnly: [], ratios: [row(key, 0)] });
  leg(1440, 'en|a|1440|x|default');
  leg(390, 'en|a|390|x|default');
  execFileSync(process.execPath, [script('ci-gate.js'), path.join(OUT, 'legs'), path.join(OUT, 'report'), '--legs', 'en-1440,en-390']);
  const table = JSON.parse(fs.readFileSync(path.join(OUT, 'report', 'ratios.json'), 'utf8'));
  assert.deepEqual(table.rows.map((r) => r.key), ['en|a|1440|x|default', 'en|a|390|x|default']);
});
