// Like-for-like measurement: the same antialiasing on both sides, a tab's panel never paired with a tab button,
// a page chip only with a chip in its state, and a seller's ad cards only while the seller lists ads.
const test = require('node:test');
const assert = require('node:assert/strict');
const { PNG } = require('pngjs');
const { launch, CHROME_ARGS } = require('../src/browser');
const { sweepElement, findTwin, describeElement } = require('../src/sweep');
const { liveDataRule } = require('../src/pages');
const { pairTexts } = require('../src/matching');

let browser = null;
let page = null;

test.before(async () => {
  try {
    browser = await launch({ chromeChannel: 'chrome' });
    page = await browser.newPage({ viewport: { width: 744, height: 900 }, deviceScaleFactor: 1 });
  } catch (error) {
    browser = null;
  }
});

test.after(async () => { if (browser) await browser.close(); });

const html = (body) => `<!doctype html><html><head><style>body{margin:0;font:16px/24px Arial}</style></head><body>${body}</body></html>`;
const needsChrome = (t) => { if (!page) t.skip('Chrome is not available'); return Boolean(page); };

// The widest spread between the colour channels of any pixel: grey antialiasing keeps it near 0, LCD fringes do not.
function maxChroma(buffer) {
  const png = PNG.sync.read(buffer);
  let max = 0;
  for (let i = 0; i < png.data.length; i += 4) {
    const [r, g, b] = [png.data[i], png.data[i + 1], png.data[i + 2]];
    max = Math.max(max, Math.max(r, g, b) - Math.min(r, g, b));
  }
  return max;
}

test('the gate draws text with grey antialiasing on every layer, so a crop compares glyphs, not layers', async (t) => {
  assert.ok(CHROME_ARGS.includes('--disable-lcd-text'));
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <p id="flat" style="margin:0;padding:10px;width:120px;background:#fff;color:#333;font-weight:600">Login</p>
    <p id="layer" style="margin:0;padding:10px;width:120px;color:#333;font-weight:600;will-change:transform">Login</p>`));
  const [flat, layer] = await Promise.all(['#flat', '#layer'].map((s) => page.locator(s).screenshot()));
  assert.ok(maxChroma(flat) <= 8, `flat text has colour fringes (${maxChroma(flat)})`);
  assert.ok(maxChroma(layer) <= 8, `composited text has colour fringes (${maxChroma(layer)})`);
});

test('a tab entry whose selector names the panel it shows is content, a tab label is not', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <main>
      <div id="tabs"><span id="tab" style="cursor:pointer">About us</span><span style="cursor:pointer">Legal Info</span></div>
      <div id="panel"><h2>We are the first point of contact</h2><p>What we mean by this:</p></div>
    </main>`));
  const roleSelector = '[role=tab], button, a';
  assert.equal((await page.evaluate(describeElement, { selector: '#panel', roleSelector })).content, true);
  assert.equal((await page.evaluate(describeElement, { selector: '#tab', roleSelector })).content, false);
});

test('a page chip with no chip in its state on the target has no twin to compare (null, not the current chip)', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <main><nav aria-label="Pagination"><a href="#" aria-current="page" style="background:rgb(243,128,87)">1</a></nav></main>`));
  const base = { text: '1', label: '', landmark: 'main', ordinal: 0, centre: null, clickable: 'a, button, [role=button], [role=link], label, input', toggle: false, kind: 'pagination' };
  assert.equal(await page.evaluate(findTwin, { ...base, selected: false }), null);
  assert.match(await page.evaluate(findTwin, { ...base, selected: true }), /aria-current="page"/);
  // Nothing at all to pair with stays false.
  assert.equal(await page.evaluate(findTwin, { ...base, text: '9', ordinal: -1, selected: false, landmark: 'footer', roleSelector: 'select' }), false);
});

// A sweep context whose two pages answer from fixed values: the reference describes, the target finds the twin.
function sweepContext(description, twin) {
  const env = { warnings: [], swept: new Set(), findings: { add: (f) => env.added.push(f) }, added: [], config: { writesAllowed: false } };
  const side = (answer) => ({ page: { evaluate: async () => answer } });
  const ctx = { seen: new Set(), reference: side(description), target: side(twin), base: { page: 'seller-organization', viewport: 1440, locale: 'en' }, skipped: [] };
  return { env, ctx };
}

test('the sweep leaves a tab\'s panel out with a warning, and lists a page chip with no same-state twin as skipped', async () => {
  const panel = sweepContext({ content: true, icon: false, fingerprint: '<div>', text: 'we are the first' }, '<button role="tab">');
  await sweepElement(panel.env, panel.ctx, { id: 'sellerOrg.panel.about-us', kind: 'tab', refSelector: '.qb-strig-row + *' });
  assert.deepEqual(panel.env.added, []);
  assert.equal(panel.env.warnings.length, 1);
  assert.match(panel.env.warnings[0].reason, /names the panel a tab shows/);
  assert.equal(panel.env.swept.size, 0);

  const chip = sweepContext({ content: false, icon: false, fingerprint: '<span>2', text: '2', selected: false }, null);
  await sweepElement(chip.env, chip.ctx, { id: 'companies.page', kind: 'pagination', refSelector: 'span.qb-btn' });
  assert.deepEqual(chip.env.added, []);
  assert.equal(chip.ctx.skipped.length, 1);
  assert.match(chip.ctx.skipped[0].reason, /no pagination control in the reference's state \(not current\)/);
});

test('a seller\'s ad cards, hearts and load-more are live data: compared only while the seller lists ads', () => {
  assert.equal(liveDataRule('seller', 'seller.ad-card').items, 'main a[href^="/ads/"]');
  assert.equal(liveDataRule('seller-individual', 'sellerInd.card-fav').what, 'live ads of this seller');
  assert.equal(liveDataRule('seller-organization', 'sellerOrg.ad-card').what, 'live ads of this company');
  // The tabs, the sort and the filters are the page's own controls, compared whatever the seller lists.
  assert.equal(liveDataRule('seller-organization', 'sellerOrg.tabs'), null);
  assert.equal(liveDataRule('seller-individual', 'sellerInd.sort'), null);
});

test('a language row\'s name owns the row on both sides, whether its flag is an emoji or an SVG', async (t) => {
  if (!needsChrome(t)) return;
  const { readUnit } = require('../src/inpage');
  const row = 'style="display:flex;gap:10px;padding:9px 10px;border-radius:9px;background:rgb(255,240,234);border:0"';
  await page.setContent(html(`
    <div id="ref"><h5>Choose your language</h5><button ${row}><span>\u{1F1EC}\u{1F1E7}</span><span>English</span></button></div>
    <div id="tgt"><p>Choose your language</p><button ${row}><svg width="21" height="14" viewBox="0 0 60 40"><rect width="60" height="40"/></svg><span>English</span></button></div>`));
  for (const selector of ['#ref', '#tgt']) {
    const unit = await page.evaluate(readUnit, { selector, descendants: true });
    const name = unit.descendants.find((d) => d.key.startsWith('t:english'));
    assert.equal(name.box.tag, 'button', selector);
    assert.equal(name.box.styles.padding, '9px 10px 9px 10px', selector);
  }
});

test('the emoji font of a prototype flag is the svg-flags difference only next to a target SVG flag', () => {
  const { flagFontRule } = require('../src/accepted');
  const fonts = (label) => ({ label });
  const pill = fonts('DejaVu Sans + Noto Color Emoji + Poppins Medium');
  assert.equal(flagFontRule(pill, fonts('DejaVu Sans + Poppins Medium'), true), 'svg-flags');
  assert.equal(flagFontRule(pill, fonts('DejaVu Sans + Poppins Medium'), false), null);
  // Any other font difference is still a finding.
  assert.equal(flagFontRule(pill, fonts('DejaVu Sans + Poppins'), true), null);
  assert.equal(flagFontRule(fonts('DejaVu Sans + Poppins Medium'), fonts('DejaVu Sans + Poppins'), true), null);
});

test('a web face is the same face on both sides when its PostScript name is, however the platform names its family', () => {
  const { flagFontRule, sameFaces } = require('../src/accepted');
  const face = (familyName, postScriptName, custom = true) => ({ familyName, postScriptName, custom });
  const fonts = (...faces) => ({ label: faces.map((f) => f.familyName).sort().join(' + '), faces });
  // The prototype's Google Fonts file and the target's own subset of Poppins Medium, read on Linux.
  const ref = fonts(face('DejaVu Sans', 'DejaVuSans', false), face('Noto Color Emoji', 'NotoColorEmoji', false), face('Poppins', 'Poppins-Medium'));
  const target = fonts(face('DejaVu Sans', 'DejaVuSans', false), face('Poppins Medium', 'Poppins-Medium'));
  assert.equal(flagFontRule(ref, target, true), 'svg-flags');
  assert.equal(sameFaces(fonts(face('Poppins', 'Poppins-Medium')), fonts(face('Poppins Medium', 'Poppins-Medium'))), true);
  // Another weight is another face, whatever the family is called.
  assert.equal(sameFaces(fonts(face('Poppins', 'Poppins-Regular')), fonts(face('Poppins Medium', 'Poppins-Medium'))), false);
  // A system font is only ever the same font by its family.
  assert.equal(sameFaces(fonts(face('Arial', 'ArialMT', false)), fonts(face('Liberation Sans', 'ArialMT', false))), false);
  // Labels alone (no faces) compare by family, as before.
  assert.equal(sameFaces({ label: 'Poppins' }, { label: 'Poppins' }), true);
  assert.equal(sameFaces({ label: 'Poppins' }, { label: 'Poppins Medium' }), false);
});

test("a language list's crop and a language pill's crop are the svg-flags difference; their styles are still compared", () => {
  const { languageList, languagePill } = require('../scenarios/dsl');
  for (const accepted of [languageList, languagePill]) {
    assert.equal(accepted.rule, 'svg-flags');
    assert.deepEqual(accepted.properties, ['pixel-mismatch']);
  }
  const steps = require('../scenarios/auth').flatMap((s) => s.steps.map((step) => ({ id: s.id, step })));
  const pill = steps.find(({ id, step }) => id === 'login-language-pill' && step.name === 'pill');
  assert.equal(pill.step.what.accepted, languagePill);
});

test('a text box with a margin of its own keeps its place; only a box without one hands it to a wrapper', async (t) => {
  if (!needsChrome(t)) return;
  const { readUnit } = require('../src/inpage');
  await page.setContent(html(`
    <section id="card">
      <h1>Login</h1>
      <div><div style="display:flex;gap:10px"><button aria-label="Google"></button><button aria-label="Apple"></button></div>
        <p style="margin:22px 0 4px">or continue with</p></div>
      <ul style="list-style:none;margin:0;padding:0"><li style="margin-top:18px"><a href="#">Doha</a></li><li><a href="#">Lusail</a></li></ul>
      <div style="margin-top:18px"><label style="display:block;margin-bottom:8px">Email</label><input></div>
    </section>`));
  const unit = await page.evaluate(readUnit, { selector: '#card', descendants: true });
  const divider = unit.descendants.find((d) => d.key.startsWith('t:or continue with'));
  // The divider is its own box: no wrapper's margin stands in for its 22 px / 4 px.
  assert.equal(divider.box, undefined);
  assert.equal(divider.styles.margin, '22px 0px 4px 0px');
  // A link without a margin keeps the place of the list item around it (the staggered pills).
  const pill = unit.descendants.find((d) => d.key.startsWith('t:doha'));
  assert.equal(pill.box.styles.margin, '18px 0px 0px 0px');
  // A label's margin toward its input spaces the two inside the field: the field keeps the place in the form.
  const label = unit.descendants.find((d) => d.key.startsWith('t:email'));
  assert.equal(label.box.styles.margin, '18px 0px 0px 0px');
});

// A white disc over a photo-coloured square: the corners carry the colour behind the control.
function discPng(width, height, behind) {
  const png = new PNG({ width, height });
  const r = Math.min(width, height) / 2;
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const inside = Math.hypot(x + 0.5 - width / 2, y + 0.5 - height / 2) <= r - 1;
      const [cr, cg, cb] = inside ? [255, 255, 255] : behind;
      const i = (y * width + x) * 4;
      png.data[i] = cr; png.data[i + 1] = cg; png.data[i + 2] = cb; png.data[i + 3] = 255;
    }
  }
  return PNG.sync.write(png);
}

test('two round controls of the same size compare without the corners behind them; other pairs are left whole', async (t) => {
  const path = require('path');
  const fs = require('fs');
  const { diffImages, maskRoundPair } = require('../src/pixels');
  const dir = path.join(__dirname, '..', 'out', 'test-round');
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  const [grey, magenta] = [discPng(42, 43, [150, 150, 150]), discPng(42, 43, [160, 20, 90])];
  assert.ok((await diffImages(grey, magenta, path.join(dir, 'whole.png'))).ratio > 0.1);
  const [a, b] = maskRoundPair(grey, magenta, true);
  assert.equal((await diffImages(a, b, path.join(dir, 'masked.png'))).ratio, 0);
  // Not both round, or not the same size: nothing is masked.
  assert.deepEqual(maskRoundPair(grey, magenta, false), [grey, magenta]);
  const bigger = discPng(44, 44, [160, 20, 90]);
  assert.deepEqual(maskRoundPair(grey, bigger, true), [grey, bigger]);
});

test('a circle and a pill are round; a card with rounded corners is not', async (t) => {
  if (!needsChrome(t)) return;
  const { isRound } = require('../src/pixels');
  await page.setContent(html(`
    <button id="arrow" style="width:42px;height:43px;border-radius:50%;border:1px solid #f38057"></button>
    <span id="pill" style="display:inline-block;width:120px;height:40px;border-radius:999px"></span>
    <div id="card" style="width:200px;height:120px;border-radius:12px"></div>`));
  assert.equal(await isRound(page, '#arrow'), true);
  assert.equal(await isRound(page, '#pill'), true);
  assert.equal(await isRound(page, '#card'), false);
  assert.equal(await isRound(page, '#missing'), false);
});

// CSS `ease` and `ease-in` as functions of progress, for series sampled the way a page draws them.
function cubicBezier(x1, y1, x2, y2) {
  const at = (t, a, b) => 3 * (1 - t) ** 2 * t * a + 3 * (1 - t) * t * t * b + t ** 3;
  return (x) => {
    let [lo, hi] = [0, 1];
    for (let i = 0; i < 40; i++) { const t = (lo + hi) / 2; if (at(t, x1, x2) < x) lo = t; else hi = t; }
    return at((lo + hi) / 2, y1, y2);
  };
}

function frameSeries(easing, { phase, durationMs = 180, startMs = 80 }) {
  const samples = [];
  for (let t = phase; t < 700; t += 1000 / 60) {
    const progress = Math.min(Math.max((t - startMs) / durationMs, 0), 1);
    samples.push({ t, v: { opacity: easing(progress), ty: 8 * (1 - easing(progress)) } });
  }
  return samples;
}

test('one motion drawn at other frame times reads the same; another easing does not', () => {
  const { reduceSamples, compareSequences } = require('../src/motion');
  const ease = cubicBezier(0.25, 0.1, 0.25, 1);
  const easeIn = cubicBezier(0.42, 0, 1, 1);
  for (const [a, b] of [[0, 8], [3, 15], [11, 1]]) {
    const [ref, target] = [reduceSamples(frameSeries(ease, { phase: a })), reduceSamples(frameSeries(ease, { phase: b }))];
    assert.deepEqual(compareSequences(ref, target), [], `phases ${a} and ${b}`);
    assert.ok(Math.abs(ref.duration - target.duration) <= 5, `durations ${ref.duration} and ${target.duration}`);
  }
  const problems = compareSequences(reduceSamples(frameSeries(ease, { phase: 0 })), reduceSamples(frameSeries(easeIn, { phase: 0 })));
  assert.deepEqual(problems.map((p) => p.note), ['easing shape differs']);
});

// A CSS animation draws its `from` frame at once on the first frame after the trigger: a rest at 0, a jump to 8 px,
// then a fade back to rest. Chrome may hold the `from` frame for a frame or two (`hold`) before the clock starts.
// Wherever the frames fall and however long it holds, the motion starts when the clock does and its curve spans 0 to 1.
function jumpSeries(easing, { phase, durationMs = 180, triggerMs = 80, hold = 0 }) {
  const frames = [];
  for (let t = phase; t < 700; t += 1000 / 60) frames.push(t);
  const jump = frames.find((t) => t >= triggerMs);
  const t0 = frames[frames.indexOf(jump) + hold];
  return frames.map((t) => {
    const progress = t < jump ? 1 : easing(Math.min(Math.max(t - t0, 0) / durationMs, 1));
    return { t, v: { opacity: progress, ty: t < jump ? 0 : 8 * (1 - progress) } };
  });
}

test('a motion that jumps to its from frame and comes back to rest reads the same at other frame times', () => {
  const { reduceSamples, compareSequences } = require('../src/motion');
  const ease = cubicBezier(0.25, 0.1, 0.25, 1);
  for (const [a, b, hold] of [[0, 8, 0], [3, 15, 1], [11, 1, 2]]) {
    const [ref, target] = [reduceSamples(jumpSeries(ease, { phase: a })), reduceSamples(jumpSeries(ease, { phase: b, hold }))];
    assert.equal(ref.key, 'ty');
    assert.deepEqual(compareSequences(ref, target), [], `phases ${a} and ${b}: ${ref.curve} / ${target.curve}`);
    assert.ok(Math.max(...ref.curve) <= 1 && Math.min(...ref.curve) >= 0, `curve ${ref.curve}`);
    assert.ok(Math.abs(ref.duration - target.duration) <= 17, `durations ${ref.duration} and ${target.duration}`);
  }
  const easeIn = cubicBezier(0.42, 0, 1, 1);
  const problems = compareSequences(reduceSamples(jumpSeries(ease, { phase: 0 })), reduceSamples(jumpSeries(easeIn, { phase: 0 })));
  assert.deepEqual(problems.map((p) => p.note), ['easing shape differs']);
});

test('the sampler reads a CSS fade on every frame: the same fade recorded twice compares equal', async (t) => {
  if (!needsChrome(t)) return;
  const { recordSequence, compareSequences } = require('../src/motion');
  const css = '@keyframes fade{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}} #p.on{animation:fade .18s ease}';
  const record = async () => {
    await page.setContent(html(`<style>${css}</style><div id="p" style="width:200px;height:80px;background:#eee"></div>`));
    return recordSequence(page, '#p', () => page.evaluate(() => document.querySelector('#p').classList.add('on')), 500);
  };
  const [first, second] = [await record(), await record()];
  assert.equal(first.moved, true);
  assert.deepEqual(compareSequences(first, second), []);
});

test('a flag in a language list\'s choice is a flag, not a glyph, even where the list has no language name', async (t) => {
  if (!needsChrome(t)) return;
  const { readUnit } = require('../src/inpage');
  const flag = '<svg viewBox="0 0 60 40" width="20" height="14"><rect width="60" height="40"/></svg>';
  await page.setContent(html(`
    <div id="list" role="listbox" aria-labelledby="title"><p id="title">Choose your language</p>
      <button role="option" lang="en">${flag}<span>English</span></button><button role="option" lang="ar">${flag}<span>العربية</span></button>
      <button id="other">${flag}<span>Share</span></button></div>`));
  const unit = await page.evaluate(readUnit, { selector: '#list', descendants: true });
  const icons = unit.descendants.filter((d) => d.kind === 'icon');
  assert.deepEqual(icons.map((d) => d.flag), ['flag', 'flag', false]);
});

test('a details column that slides on ::details-content reads that transition on its links list', async (t) => {
  if (!needsChrome(t)) return;
  const { readUnit } = require('../src/inpage');
  await page.setContent(html(`
    <style>details::details-content{max-height:0;overflow:hidden;transition:max-height .28s ease, content-visibility .28s ease allow-discrete}
      details[open]::details-content{max-height:640px}</style>
    <footer><details open><summary>Company</summary><ul id="links"><li><a href="#">About</a></li></ul></details>
      <div><ul id="plain"><li><a href="#">Help</a></li></ul></div></footer>`));
  const links = await page.evaluate(readUnit, { selector: '#links', descendants: false });
  assert.match(links.styles['transition-property'], /^max-height/);
  assert.match(links.styles['transition-duration'], /^0\.28s/);
  // A list outside a details keeps its own (no) transition.
  const plain = await page.evaluate(readUnit, { selector: '#plain', descendants: false });
  assert.match(plain.styles['transition-duration'], /^0s/);
});

// An orange button painted from row `top` of a white crop.
function buttonPng(width, height, top) {
  const png = new PNG({ width, height });
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const [r, g, b] = y >= top ? [243, 128, 87] : [255, 255, 255];
      const i = (y * width + x) * 4;
      png.data[i] = r; png.data[i + 1] = g; png.data[i + 2] = b; png.data[i + 3] = 255;
    }
  }
  return PNG.sync.write(png);
}

test('a box painted a row lower in its crop (it sits past a half pixel) compares with its twin on the same row', async () => {
  const path = require('path');
  const { diffImages, alignCrop } = require('../src/pixels');
  const out = (name) => path.join(__dirname, '..', 'out', 'test-align', name);
  const [ref, target] = [buttonPng(60, 20, 1), buttonPng(60, 20, 0)];
  assert.ok((await diffImages(ref, target, out('whole.png'))).ratio >= 0.02);
  assert.equal((await diffImages(ref, alignCrop(target, [0, 1], [0, 0]), out('aligned.png'))).ratio, 0);
  // The same offsets on both sides move nothing.
  assert.equal(alignCrop(target, [0, 1], [0, 1]), target);
});

test('a box\'s paint offset is where Chrome paints it inside a crop that starts at its floor', async (t) => {
  if (!needsChrome(t)) return;
  const { paintOffset } = require('../src/pixels');
  await page.setContent(html(`
    <div style="height:10.6px"></div><button id="low" style="display:block;width:60px;height:20px">A</button>
    <div style="height:9.7px"></div><button id="high" style="display:block;width:60px;height:20px">B</button>`));
  assert.deepEqual(await paintOffset(page, '#low'), [0, 1]);
  assert.deepEqual(await paintOffset(page, '#high'), [0, 0]);
  assert.deepEqual(await paintOffset(page, '#missing'), [0, 0]);
});

test('a title shown twice pairs heading with heading, even when a longer page puts it nearer the breadcrumb', () => {
  const row = (tag, relTop) => ({ key: 'notification', tag, relTop, relLeft: 0 });
  const { pairs } = pairTexts([row('span', 0.15), row('h1', 0.18)], [row('span', 0.1), row('h1', 0.12)]);
  assert.deepEqual(pairs.map((p) => `${p.ref.tag}>${p.target.tag}`), ['span>span', 'h1>h1']);
});
