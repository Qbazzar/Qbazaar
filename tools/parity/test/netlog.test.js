// The failed-request log (netlog.js): what it keeps, and what it leaves out.
const test = require('node:test');
const assert = require('node:assert/strict');
const { EventEmitter } = require('node:events');
const { watchContext, failures, resetFailures, plainUrl, MAX_ENTRIES } = require('../src/netlog');

const request = (url, method = 'GET', failure = null) => ({ url: () => url, method: () => method, failure: () => failure, frame: () => ({ page: () => ({ url: () => 'https://ref.example/index.html?x=1' }) }) });
const response = (status, req) => ({ status: () => status, url: () => req.url(), request: () => req });

test('error answers and failed requests are kept without their query string; good answers are not', () => {
  resetFailures();
  const context = new EventEmitter();
  watchContext(context, 'target');
  context.emit('response', response(200, request('http://localhost:8000/api/ok')));
  context.emit('response', response(429, request('http://localhost:8000/api/ads?token=secret')));
  context.emit('requestfailed', request('https://unpkg.com/react.js', 'GET', { errorText: 'net::ERR_TIMED_OUT' }));
  const [limited, failed] = failures();
  assert.deepEqual([limited.side, limited.status, limited.url, limited.page], ['target', 429, 'http://localhost:8000/api/ads', 'https://ref.example/index.html']);
  assert.deepEqual([failed.status, failed.failure, failed.url], [0, 'net::ERR_TIMED_OUT', 'https://unpkg.com/react.js']);
  assert.equal(failures().length, 2);
});

test('the log is capped', () => {
  resetFailures();
  const context = new EventEmitter();
  watchContext(context, 'reference');
  for (let i = 0; i < MAX_ENTRIES + 5; i++) context.emit('requestfailed', request(`https://x.example/${i}`));
  assert.equal(failures().length, MAX_ENTRIES);
  assert.equal(plainUrl('not a url?a=b'), 'not a url');
});
