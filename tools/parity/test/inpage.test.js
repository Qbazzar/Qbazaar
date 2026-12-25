// In-page readers (src/inpage.js, the sweep's twin finder) against small fixtures in a real Chrome. Skipped when
// Chrome cannot start (the gate itself needs it, so a machine that runs the gate runs these too).
const test = require('node:test');
const assert = require('node:assert/strict');
const inpage = require('../src/inpage');
const { findTwin, describeElement, pageSignature } = require('../src/sweep');
const { ownerView } = require('../src/unit');
const { diffStyles } = require('../src/compare');
const { markComponents } = require('../src/marking');

let browser = null;
let page = null;

test.before(async () => {
  try {
    const { chromium } = require('playwright');
    browser = await chromium.launch({ channel: 'chrome' });
    page = await browser.newPage({ viewport: { width: 744, height: 900 } });
  } catch (error) {
    browser = null;
  }
});

test.after(async () => { if (browser) await browser.close(); });

const html = (body) => `<!doctype html><html><head><style>body{margin:0;font:16px/24px Arial}</style></head><body>${body}</body></html>`;
const needsChrome = (t) => { if (!page) t.skip('Chrome is not available'); return Boolean(page); };
const textOf = (unit, key) => unit.descendants.find((d) => d.key.startsWith(key));

test('the box that owns a text: the prototype\'s template wrapper climbs to its heading, the target\'s own heading stays', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <footer id="ref"><div class="qb-facc"><h3 style="margin:0;padding:16px 2px;display:flex;cursor:pointer;font-size:16px;font-weight:600"><span class="sc-interp">Information</span></h3></div></footer>
    <footer id="tgt"><details><summary style="padding:16px 2px;display:flex;cursor:pointer;font-size:16px;font-weight:600">Information</summary></details></footer>`));
  const ref = await page.evaluate(inpage.readUnit, { selector: '#ref', descendants: true });
  const tgt = await page.evaluate(inpage.readUnit, { selector: '#tgt', descendants: true });
  const [r, s] = [textOf(ref, 't:information'), textOf(tgt, 't:information')];
  assert.equal(r.box.tag, 'h3');
  assert.equal(r.box.styles.padding, '16px 2px 16px 2px');
  // The target's summary owns its box; the closed details around it holds the same text and adds nothing.
  assert.equal(s.box.tag, 'summary');
  const [rv, sv] = ownerView(r, s);
  assert.deepEqual(diffStyles(rv.styles, sv.styles, { kind: 'text', ownText: true }), []);
});

test('the climb stops at a box, at a control, and where the parent says more', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <div id="a"><p style="margin:0 0 24px"><span class="sc-interp">Settings</span></p></div>
    <div id="b"><button style="padding:4px 8px"><span class="sc-interp">Save</span></button></div>
    <div id="c"><p style="margin:0 0 24px"><span class="sc-interp">Total</span> <b>12</b></p></div>`));
  const a = await page.evaluate(inpage.readUnit, { selector: '#a', descendants: true });
  assert.equal(textOf(a, 't:settings').box.styles.margin, '0px 0px 24px 0px');
  const b = await page.evaluate(inpage.readUnit, { selector: '#b', descendants: true });
  assert.equal(textOf(b, 't:save').box.tag, 'button');
  const c = await page.evaluate(inpage.readUnit, { selector: '#c', descendants: true });
  assert.equal(textOf(c, 't:total').box, undefined);
  // A plain text unit (its own element is the root) climbs only when asked to (text units pass hop).
  await page.setContent(html('<h2 style="margin:0 0 20px"><span id="t" class="sc-interp">Information</span></h2>'));
  assert.equal((await page.evaluate(inpage.readUnit, { selector: '#t', descendants: false })).box, undefined);
  assert.equal((await page.evaluate(inpage.readUnit, { selector: '#t', descendants: false, hop: true })).box.styles.margin, '0px 0px 20px 0px');
});

test('a wrapper that only adds a margin keeps the box\'s place: its margin is the box\'s', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <div id="ref" style="display:flex;gap:12px"><span class="qb-btn" style="margin-top:8px;padding:10px 20px;background:#fff;border:1px solid #eee"><span class="sc-interp">Lusail</span></span><span class="qb-btn" style="padding:10px 20px;background:#fff">Doha</span></div>
    <ul id="tgt" style="display:flex;gap:12px;list-style:none;margin:0;padding:0"><li style="margin-top:8px"><a href="#" style="display:inline-block;padding:10px 20px;background:#fff;border:1px solid #eee">Lusail</a></li><li><a href="#" style="display:inline-block;padding:10px 20px;background:#fff">Doha</a></li></ul>`));
  const ref = textOf(await page.evaluate(inpage.readUnit, { selector: '#ref', descendants: true }), 't:lusail');
  const tgt = textOf(await page.evaluate(inpage.readUnit, { selector: '#tgt', descendants: true }), 't:lusail');
  assert.equal(ref.box.styles.margin, '8px 0px 0px 0px');
  assert.equal(tgt.box.tag, 'a');
  assert.equal(tgt.box.styles.margin, '8px 0px 0px 0px');
  assert.equal(tgt.box.styles.padding, '10px 20px 10px 20px');
});

// Only a list components.json names (placeLists) sets margins by place; a divider among a card's boxes has no place,
// so its margin is always compared (accepted.js listPlaceRule).
test('a box has a place only in a list that placeLists names', async (t) => {
  if (!needsChrome(t)) return;
  const pill = (name, margin = 0, radius = 0) => `<span class="qb-btn" style="margin-top:${margin}px;padding:10px 20px;background:#fff;border-radius:${radius}px">${name}</span>`;
  await page.setContent(html(`
    <div id="pills" style="display:flex;gap:12px">${pill('Doha', 0, 32)}${pill('Lusail', 8)}${pill('Al Khor', 3, 12)}</div>
    <div id="card"><input><input><p style="margin:22px 0 4px">or continue with</p><button>Google</button></div>`));
  const listed = await page.evaluate(inpage.readUnit, { selector: '#pills', descendants: true, placeLists: ['#pills'] });
  assert.deepEqual(textOf(listed, 't:lusail').place, { index: 1, count: 3, round: false });
  // Stretched by the row, Doha's 32px radius reaches half its height: it is drawn fully round. Al Khor's 12px is not.
  assert.deepEqual(textOf(listed, 't:doha').place, { index: 0, count: 3, round: true });
  assert.equal(textOf(listed, 't:al khor').place.round, false);
  const unlisted = await page.evaluate(inpage.readUnit, { selector: '#pills', descendants: true });
  assert.equal(textOf(unlisted, 't:lusail').place, null);
  const card = await page.evaluate(inpage.readUnit, { selector: '#card', descendants: true, placeLists: ['#pills'] });
  assert.equal(textOf(card, 't:or continue with').place, null);
  const divider = await page.evaluate(inpage.readUnit, { selector: '#card p', descendants: false, hop: true, placeLists: ['#pills'] });
  assert.equal(divider.place, null);
});

test('a label spaced by its own margin and one spaced by the form\'s gap leave the same space', async (t) => {
  if (!needsChrome(t)) return;
  const form = (gap) => `
    <form id="ref" style="padding:20px"><input style="display:block;height:40px"><label style="display:block;margin:18px 0 8px">Email</label><input style="display:block;height:40px"></form>
    <form id="tgt" style="padding:20px;display:flex;flex-direction:column;gap:${gap}px"><input style="height:40px"><div style="display:flex;flex-direction:column;gap:8px"><label>Email</label><input style="height:40px"></div></form>`;
  const read = async () => ['#ref', '#tgt'].map(async (s) => textOf(await page.evaluate(inpage.readUnit, { selector: s, descendants: true }), 't:email'));
  await page.setContent(html(form(18)));
  const [r, s] = await Promise.all(await read());
  assert.equal(r.styles['margin-space'], '18px 8px');
  assert.equal(s.styles['margin-space'], '18px 8px');
  assert.deepEqual(diffStyles(r.styles, s.styles, { kind: 'text', ownText: true }).map((d) => d.property), []);
  // The form really spaces the label less: the margin difference is reported.
  await page.setContent(html(form(12)));
  const [r2, s2] = await Promise.all(await read());
  assert.deepEqual(diffStyles(r2.styles, s2.styles, { kind: 'text', ownText: true }).map((d) => d.property), ['margin']);
});

test('an invisible sizer is not a text: the combobox reads its visible label', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <form id="hero"><div id="cb" role="combobox" style="display:grid;padding:10px 14px;color:#212121;font-size:16px">
      <span style="grid-area:1/1;color:#bdbdbd;font-size:20px">Choose Category</span>
      <span style="grid-area:1/1;visibility:hidden">Choose Category</span>
    </div></form>`));
  const form = await page.evaluate(inpage.readUnit, { selector: '#hero', descendants: true });
  const labels = form.descendants.filter((d) => d.key.startsWith('t:choose category'));
  assert.equal(labels.length, 1);
  assert.equal(labels[0].styles.color, 'rgb(189, 189, 189)');
  // The visible label's own box is the combobox (the sizer does not make the combobox say more).
  assert.equal(labels[0].box.tag, 'div');
  assert.equal(labels[0].box.styles.padding, '10px 14px 10px 14px');
  // The combobox read as a unit of its own writes its text through that label.
  const unit = await page.evaluate(inpage.readUnit, { selector: '#cb', descendants: true });
  assert.deepEqual(unit.textCarrier.styles.color, 'rgb(189, 189, 189)');
  assert.equal(unit.textCarrier.styles['font-size'], '20px');
});

test('a screen-reader-only title is not a text: the visible heading with the same copy keeps the first key', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <div id="sheet" role="dialog">
      <h2 style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap">Filter</h2>
      <p style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)"><span>Close the filter</span></p>
      <span style="display:inline-block;padding:10px 18px;border:1px solid #ededed;border-radius:10px;font-size:24px">Filter</span>
    </div>`));
  const unit = await page.evaluate(inpage.readUnit, { selector: '#sheet', descendants: true });
  const filters = unit.descendants.filter((d) => d.key.startsWith('t:filter#'));
  assert.deepEqual(filters.map((d) => [d.key, d.styles['font-size']]), [['t:filter#0', '24px']]);
  assert.ok(!unit.descendants.some((d) => d.key.startsWith('t:close the filter')));
});

// The arabic-font rule reads the text an element writes itself (accepted.js), never the text of its descendants.
test('own copy: a container reports its own text, its rows theirs, a label carrier the text it writes', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <div id="panel">Choose your language<button>English</button><button><span>العربية</span></button></div>`));
  const unit = await page.evaluate(inpage.readUnit, { selector: '#panel', descendants: true });
  assert.match(unit.text, /English.*العربية/);
  assert.equal(unit.ownCopy, 'Choose your language');
  assert.deepEqual(unit.descendants.filter((d) => d.kind === 'text').map((d) => d.ownCopy), ['English', 'العربية']);
  const row = await page.evaluate(inpage.readUnit, { selector: '#panel button:last-child', descendants: false });
  assert.equal(row.ownCopy, '');
  assert.equal(row.textCarrier.ownCopy, 'العربية');
});

test('icons: hidden svgs are left out, extra roots and CSS-drawn glyphs count, flags are named', async (t) => {
  if (!needsChrome(t)) return;
  const glyph = '<svg width="21" height="21" viewBox="0 0 24 24"><path d="M3 3h18v18H3z" stroke="#333" fill="none"/></svg>';
  await page.setContent(html(`
    <header id="h" style="height:88px"><button style="display:none">${glyph}</button><button aria-label="Language">${glyph}<svg width="20" height="14" viewBox="0 0 60 40"><rect width="60" height="40" fill="#012169"/><path d="M0 0l60 40" stroke="#fff"/></svg></button></header>
    <button id="bell" style="position:fixed;top:14px;right:60px;width:44px;height:44px">${glyph}</button>
    <button id="burger" style="position:fixed;top:14px;right:8px;width:44px;height:44px"><span style="display:block;width:20px;height:2px;background:#333"></span></button>
    <button class="qb-lang" id="pill"><svg width="15" height="15" viewBox="0 0 24 24"><rect width="24" height="24" fill="#364153"/></svg>EN</button>`));
  const own = await page.evaluate(inpage.rasteriseIcons, '#h');
  assert.deepEqual(own.map((i) => i.flag), [false, 'flag']);
  const withBar = await page.evaluate(inpage.rasteriseIcons, { selector: '#h', extra: '#bell, #burger' });
  assert.equal(withBar.filter((i) => !i.flag).length, 2);
  assert.equal(await page.evaluate(inpage.countDrawnIcons, { selector: '#h', extra: '#bell, #burger' }), 1);
  assert.equal(await page.evaluate(inpage.countDrawnIcons, '#h'), 0);
  assert.deepEqual((await page.evaluate(inpage.rasteriseIcons, '#pill')).map((i) => i.flag), ['static']);
});

test('a closed sheet pinned below the screen holds no text a person reads', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <main><h1>Cars</h1><button>Filter</button></main>
    <div style="position:fixed;left:0;right:0;top:0;transform:translateY(120vh)"><button>Apply Filter</button></div>
    <div style="position:fixed;left:0;right:0;bottom:0"><button>Show Results</button></div>`));
  const keys = (await page.evaluate(inpage.collectTexts)).map((r) => r.key);
  assert.ok(keys.includes('filter'));
  assert.ok(keys.includes('show results'));
  assert.ok(!keys.includes('apply filter'));
});

test('a component inside a closed sheet pinned below the screen is not marked; one on the screen is', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <main><aside id="side">Price</aside></main>
    <div style="position:fixed;left:0;right:0;top:0;transform:translateY(120vh)"><aside id="sheet">Price</aside></div>
    <div style="position:fixed;left:0;right:0;bottom:0"><nav id="bar">Home</nav></div>`));
  const found = await markComponents(page, [{ name: 'sheet', selector: '#sheet' }, { name: 'side', selector: '#side' }, { name: 'bar', selector: '#bar' }]);
  assert.deepEqual(found.map((f) => f.id), ['side~0', 'bar~0']);
});

test('sweep twins: a field wrapper pairs with the box around the same field, a page chip with one in its state', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <main>
      <label id="search" style="display:flex;border:1px solid #ededed;border-radius:12px;padding:12px 14px"><svg width="18" height="18"></svg><input placeholder="Search" style="border:0"></label>
      <nav aria-label="Pagination"><a href="#" aria-current="page" style="background:rgb(243,128,87)">1</a><a href="#" style="background:#fff">2</a><a href="#" aria-label="Next page" style="background:#fff">›</a></nav>
    </main>`));
  const base = { text: '', label: '', landmark: 'main', ordinal: 0, centre: null, clickable: 'a, button, [role=button], [role=link], label, input', toggle: false };
  const wrapper = await page.evaluate(findTwin, { ...base, roleSelector: 'input, textarea, select', kind: 'input', field: { placeholder: 'search', label: '' } });
  assert.match(wrapper, /^<label id="search"/);
  const chip = await page.evaluate(findTwin, { ...base, text: '1', kind: 'pagination', selected: false });
  assert.match(chip, />2<\/a>$/);
  // A reference chip in the current state keeps the current target chip.
  assert.match(await page.evaluate(findTwin, { ...base, text: '1', kind: 'pagination', selected: true }), /aria-current="page"/);
  // Without a field the bare input is still found by its role and order, as before.
  assert.match(await page.evaluate(findTwin, { ...base, roleSelector: 'input, textarea, select', kind: 'input' }), /^<input/);
});

test('sweep twins: a radio the prototype draws as a ring in its label pairs with the target\'s radio, not its label', async (t) => {
  if (!needsChrome(t)) return;
  const roleSelector = 'input[type=radio], input[type=checkbox], [role=radio], [role=checkbox], label';
  await page.setContent(html(`
    <aside><label id="row" style="display:flex;gap:10px;margin-bottom:12px"><span id="ring" style="width:18px;height:18px;border:1.5px solid #cbcbcb;border-radius:50%;flex-shrink:0"></span>Available</label></aside>`));
  const ring = await page.evaluate(describeElement, { selector: '#ring', roleSelector, kind: 'checkbox/radio' });
  assert.equal(ring.toggle, true);
  assert.equal(ring.text, 'available');
  // The same ring named as another kind, and the label around it, stay what they are.
  assert.equal((await page.evaluate(describeElement, { selector: '#ring', roleSelector, kind: 'button' })).toggle, false);
  assert.equal((await page.evaluate(describeElement, { selector: '#row', roleSelector, kind: 'checkbox/radio' })).toggle, false);
  // A click on a ring with no handler changes nothing a person sees; a click on a native radio does.
  const before = await page.evaluate(pageSignature);
  await page.click('#ring');
  assert.equal(await page.evaluate(pageSignature), before);
  await page.setContent(html(`
    <aside><label style="display:flex;gap:10px;margin-bottom:12px"><input type="radio" name="offer" style="appearance:none;width:18px;height:18px;margin:0;border:1.5px solid #cbcbcb;border-radius:50%">Available (15)</label></aside>`));
  const twin = await page.evaluate(findTwin, { ...ring, roleSelector, kind: 'checkbox/radio', clickable: 'a, button, [role=button], [role=link], label, input' });
  assert.match(twin, /^<input type="radio"/);
  const unchecked = await page.evaluate(pageSignature);
  await page.click('input');
  assert.notEqual(await page.evaluate(pageSignature), unchecked);
});

test('a photo drawn as an img that covers its box is the box\'s photo; a smaller one is not', async (t) => {
  if (!needsChrome(t)) return;
  const pixel = 'data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=';
  await page.setContent(html(`
    <section id="gallery" style="position:relative;width:600px;height:400px;overflow:hidden;background:#ededed">
      <div style="display:flex;height:100%"><div style="position:relative;flex:0 0 100%"><img src="${pixel}" style="position:absolute;inset:0;width:100%;height:100%"></div>
      <div style="position:relative;flex:0 0 100%"><img src="${pixel}" style="position:absolute;inset:0;width:100%;height:100%"></div></div>
    </section>
    <article id="card" style="width:300px;height:400px"><img src="${pixel}" style="display:block;width:300px;height:200px"><h3>Car</h3></article>`));
  const gallery = await page.evaluate(inpage.readUnit, { selector: '#gallery', descendants: false });
  assert.match(gallery.coverPhoto, /^data:image\/gif/);
  const card = await page.evaluate(inpage.readUnit, { selector: '#card', descendants: false });
  assert.equal(card.coverPhoto, null);
});

test('a modal card alone in an animated fixed overlay moves with the overlay\'s animation; a card beside others does not', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <style>@keyframes qbFade { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }</style>
    <div style="position:fixed;inset:0;display:flex;animation:qbFade .2s ease"><div id="card" style="background:#fff;padding:28px">Share this ad</div></div>
    <main style="animation:qbFade .2s ease"><div><article id="tile">Car</article><article>Bike</article></div></main>`));
  const card = await page.evaluate(inpage.readUnit, { selector: '#card', descendants: false });
  assert.equal(card.styles['animation-name'], 'qbFade');
  assert.equal(card.styles['animation-duration'], '0.2s');
  const tile = await page.evaluate(inpage.readUnit, { selector: '#tile', descendants: false });
  assert.equal(tile.styles['animation-name'], 'none');
});

test('a normal line height is read in the element\'s own font, even where the page restyles the probe by its style attribute', async (t) => {
  if (!needsChrome(t)) return;
  // The prototype's polish.css has no 30px style: anything whose style attribute says 30px is drawn at 28px.
  await page.setContent(html(`
    <style>[style*="font-size: 30px"] { font-size: 28px !important; } .title { margin: 0; font-size: 30px; line-height: normal; }</style>
    <h1 id="title" class="title">Cars</h1>`));
  const unit = await page.evaluate(inpage.readUnit, { selector: '#title', descendants: false });
  const drawn = await page.evaluate(() => `${Math.round(document.getElementById('title').getBoundingClientRect().height * 100) / 100}px`);
  assert.equal(unit.styles['font-size'], '30px');
  assert.equal(unit.styles['line-height'], drawn);
});

// twins.json names the target element a reference element pairs with when the approved copy broke the text pairing.
// The name only picks the element; what is measured on it afterwards is unchanged.
test('sweep twins: a named twin that matches nothing still yields the finding', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html('<main><form><button type="submit">Go</button></form></main>'));
  // No role selector: the only other pairing is by name, and "send" names nothing here.
  const base = { text: 'send', label: '', landmark: 'main', ordinal: -1, centre: null, clickable: 'a, button', toggle: false, kind: 'button' };
  // Nothing carries the name and nothing else pairs: the element is reported as missing, as before.
  assert.equal(await page.evaluate(findTwin, { ...base, twinSelector: 'form button[data-gone]' }), false);
  // A name that matches nothing falls back to the text pairing.
  assert.match(await page.evaluate(findTwin, { ...base, text: 'go', twinSelector: 'form button[data-gone]' }), /^<button type="submit"[^>]*>Go/);
});

test('sweep twins: a named twin is the element picked, so a wrong one shows up as a style difference', async (t) => {
  if (!needsChrome(t)) return;
  const button = 'font:600 15px Poppins,Arial;border:0;border-radius:10px;padding:12px 24px;color:#fff';
  await page.setContent(html(`
    <main id="ref"><button style="${button};background:rgb(243,128,87)">Send</button></main>
    <main id="tgt"><form id="other"><button data-id="other" style="${button};background:rgb(27,173,7)">Search</button></form>
      <form id="own"><button data-id="own" style="${button};background:rgb(243,128,87)">Submit</button></form></main>`));
  const base = { text: 'send', label: '', landmark: '#tgt', ordinal: -1, centre: null, clickable: 'a, button', roleSelector: 'a, button', toggle: false, kind: 'button' };
  const read = (selector) => page.evaluate(inpage.readUnit, { selector, descendants: false });
  const refStyles = (await read('#ref button')).styles;
  // The right twin has the reference's look: nothing to report.
  assert.match(await page.evaluate(findTwin, { ...base, twinSelector: '#own button' }), /data-id="own"/);
  assert.deepEqual(diffStyles(refStyles, (await read('[data-pgf]')).styles, { kind: 'button', ownText: true }), []);
  // A selector that reaches another form's button pairs with it, and its own colour is reported.
  assert.match(await page.evaluate(findTwin, { ...base, twinSelector: '#other button' }), /data-id="other"/);
  const wrong = diffStyles(refStyles, (await read('[data-pgf]')).styles, { kind: 'button', ownText: true });
  assert.ok(wrong.some((d) => d.property === 'background-color'), JSON.stringify(wrong));
});

test('sweep twins: size and spacing differences on a named twin still fail', async (t) => {
  if (!needsChrome(t)) return;
  const look = (extra) => `font:600 15px Poppins,Arial;border:0;border-radius:10px;color:#fff;background:rgb(243,128,87);${extra}`;
  await page.setContent(html(`
    <main id="ref"><button style="${look('padding:12px 24px')}">Send</button></main>
    <main id="tgt"><label id="twin"><input type="checkbox" style="margin:0 0 0 30px"></label><button data-id="twin" style="${look('padding:6px 10px;font-size:18px')}">Submit</button></main>`));
  const base = { text: 'send', label: '', landmark: '#tgt', ordinal: -1, centre: null, clickable: 'a, button', roleSelector: 'a, button', toggle: false, kind: 'button' };
  const read = (selector) => page.evaluate(inpage.readUnit, { selector, descendants: false });
  assert.match(await page.evaluate(findTwin, { ...base, twinSelector: '#tgt button' }), /data-id="twin"/);
  const diffs = diffStyles((await read('#ref button')).styles, (await read('[data-pgf]')).styles, { kind: 'button', ownText: true }).map((d) => d.property);
  assert.ok(diffs.includes('padding'), diffs.join());
  assert.ok(diffs.includes('font-size'), diffs.join());
});

// The box a text is measured on holds that text and nothing else a person sees.
const boxOf = async (selector, key) => textOf(await page.evaluate(inpage.readUnit, { selector, descendants: true }), key);

test('the box that owns a text: a row with a drawn caret is still its label\'s row', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <ul id="list"><li><div style="display:flex;justify-content:space-between;padding:11px 20px"><span>Doha</span><span aria-hidden="true">\u203a</span></div></li></ul>`));
  assert.equal((await boxOf('#list', 't:doha')).box.styles.padding, '11px 20px 11px 20px');
});

test('the box that owns a text: the climb stops before a link that also holds a photo beside the name, not above it', async (t) => {
  if (!needsChrome(t)) return;
  const pixel = 'data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=';
  await page.setContent(html(`
    <section id="seller"><a href="#" style="display:flex;gap:12px"><img src="${pixel}" width="44" height="44" alt=""><span style="display:flex;gap:6px"><span>Mark Toro</span></span></a></section>
    <section id="tile"><a href="#" style="display:block;padding:10px"><img src="${pixel}" width="44" height="44" alt="" style="display:block"><span>Cars</span></a></section>`));
  const name = await boxOf('#seller', 't:mark toro');
  assert.equal(name.box.tag, 'span');
  assert.equal(name.box.styles.gap, '6px 6px');
  assert.equal((await boxOf('#tile', 't:cars')).box.tag, 'a');
});

test('the box that owns a text: a field\'s wrapper does not lend its margin to the label inside it', async (t) => {
  if (!needsChrome(t)) return;
  await page.setContent(html(`
    <form id="form" style="display:flex;flex-direction:column">
      <div style="display:flex;flex-direction:column;gap:8px"><label for="email">New Email</label><input id="email"></div>
    </form>`));
  const label = await boxOf('#form', 't:new email');
  assert.equal((label.box ? label.box.styles : label.styles)['margin-flow'], '0px 0px 8px 0px');
});
