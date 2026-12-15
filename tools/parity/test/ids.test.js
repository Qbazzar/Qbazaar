const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

// QB_PARITY_IDS is read when the module loads, so each case runs in a process of its own.
const routeOf = (env) => JSON.parse(execFileSync(process.execPath, ['-e',
  "const { selectPages } = require('./src/pages'); process.stdout.write(JSON.stringify(selectPages({ pages: ['product', 'checkout'], viewports: [{ width: 1440 }] }).map((p) => p.route)));"],
{ cwd: path.join(__dirname, '..'), env: { ...process.env, ...env }, encoding: 'utf8' }));

test('a run without QB_PARITY_IDS keeps the production sample ids of pages.json', () => {
  const [product] = routeOf({ QB_PARITY_IDS: '' });
  assert.equal(product, '/ads/01m4edcmd846zpsr94e2jet5ma');
});

test('QB_PARITY_IDS points the routes at the rows of a local API', () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'parity-ids-'));
  const file = path.join(dir, 'ids.json');
  fs.writeFileSync(file, JSON.stringify({ ad: 'localad', order: 'localorder' }));
  assert.deepEqual(routeOf({ QB_PARITY_IDS: file }), ['/ads/localad', '/checkout/localorder']);
  fs.rmSync(dir, { recursive: true });
});
