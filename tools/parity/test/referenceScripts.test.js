// The prototype's CDN scripts (React from unpkg.com) served from the run's cache in the reference contexts.
const test = require('node:test');
const assert = require('node:assert/strict');
const { warmOnce, RETRY_AFTER_MS, warmReferenceScripts, createReferenceScriptHandler, REFERENCE_SCRIPTS } = require('../src/referenceScripts');

const response = (body, ok = true) => ({ ok, headers: { get: () => 'application/javascript; charset=utf-8' }, arrayBuffer: async () => new TextEncoder().encode(body).buffer });

test('the reference CDN scripts are fetched once, retried, and left to the network when they cannot be fetched', async () => {
  assert.deepEqual(REFERENCE_SCRIPTS.map((url) => new URL(url).host), ['unpkg.com', 'unpkg.com']);
  const cache = new Map();
  const calls = [];
  const fetchImpl = async (url) => {
    calls.push(url);
    if (url.endsWith('flaky.js') && calls.filter((u) => u === url).length === 1) throw new Error('reset');
    if (url.endsWith('down.js')) return response('', false);
    return response(`/* ${url} */`);
  };
  const urls = ['https://unpkg.com/ok.js', 'https://unpkg.com/flaky.js', 'https://unpkg.com/down.js'];
  assert.equal(await warmReferenceScripts({ urls, fetchImpl, cache }), 2);
  assert.deepEqual([...cache.keys()], ['https://unpkg.com/ok.js', 'https://unpkg.com/flaky.js']);
  assert.equal(calls.filter((u) => u.endsWith('down.js')).length, 3);
  calls.length = 0;
  await warmReferenceScripts({ urls: urls.slice(0, 2), fetchImpl, cache });
  assert.equal(calls.length, 0);
});

test('a cached reference script is answered from memory with the CORS header its integrity check needs', async () => {
  const cache = new Map([['https://unpkg.com/react.js', { body: Buffer.from('react'), contentType: 'application/javascript' }]]);
  const route = (url) => {
    const calls = { fulfill: [], fallback: 0 };
    return { calls, request: () => ({ url: () => url }), fulfill: async (arg) => { calls.fulfill.push(arg); }, fallback: async () => { calls.fallback += 1; } };
  };
  const handler = createReferenceScriptHandler(cache);
  const hit = route('https://unpkg.com/react.js');
  await handler(hit);
  assert.equal(hit.calls.fulfill[0].status, 200);
  assert.equal(hit.calls.fulfill[0].headers['access-control-allow-origin'], '*');
  assert.equal(hit.calls.fulfill[0].body.toString(), 'react');
  const miss = route('https://unpkg.com/other.js');
  await handler(miss);
  assert.equal(miss.calls.fallback, 1);
  assert.equal(miss.calls.fulfill.length, 0);
});

test('a CDN that was down at the start is asked again later, not on every page, and the run says so', async () => {
  const logs = [];
  const calls = [];
  const warm = async () => { calls.push(1); return calls.length < 3 ? 1 : REFERENCE_SCRIPTS.length; };
  const cache = new Map();
  const start = 1_000_000;
  await warmOnce({ now: start, warm, cache, log: (line) => logs.push(line) });
  await warmOnce({ now: start + 1000, warm, cache, log: (line) => logs.push(line) });
  assert.equal(calls.length, 1);
  assert.match(logs[0], /^::warning title=Parity reference scripts::1 of 2 CDN scripts served from memory/);
  await warmOnce({ now: start + RETRY_AFTER_MS + 1, warm, cache, log: (line) => logs.push(line) });
  assert.equal(calls.length, 2);
  await warmOnce({ now: start + 2 * RETRY_AFTER_MS + 2, warm, cache, log: (line) => logs.push(line) });
  assert.equal(calls.length, 3);
  assert.equal(logs.length, 2);
});
