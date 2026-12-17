// Failed requests of a run (an HTTP error answer or a request that never finished), kept for report.json's neighbour
// network-failures.json: when a unit is captured in a broken state, the log says whether the reference's CDN, the
// reference's own assets or the local API answered badly at that time. Free of Playwright so it can be unit tested.
const MAX_ENTRIES = 300;
const entries = [];

// The query string can carry tokens, so only origin and path are kept.
const plainUrl = (raw) => { try { const url = new URL(raw); return `${url.origin}${url.pathname}`; } catch { return String(raw).split('?')[0]; } };

function record(entry) {
  if (entries.length < MAX_ENTRIES) entries.push({ at: new Date().toISOString(), ...entry, url: plainUrl(entry.url) });
}

/** Watches one context: `side` is "reference" or "target"; `pageUrl` tells which page the request belonged to. */
function watchContext(context, side) {
  const pageOf = (request) => { try { return plainUrl(request.frame().page().url()); } catch { return null; } };
  context.on('response', (response) => {
    if (response.status() < 400) return;
    record({ side, status: response.status(), method: response.request().method(), url: response.url(), page: pageOf(response.request()) });
  });
  context.on('requestfailed', (request) => record({ side, status: 0, failure: request.failure()?.errorText || 'failed', method: request.method(), url: request.url(), page: pageOf(request) }));
}

const failures = () => entries.slice();
const resetFailures = () => { entries.length = 0; };

module.exports = { watchContext, record, failures, resetFailures, plainUrl, MAX_ENTRIES };
