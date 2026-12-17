// The prototype's engine.js runs in <head> and loads React from unpkg.com before app.js can define its inline copies
// (window.__resources). When the CDN answers late, the prototype's DOMContentLoaded scripts (mobilemenu.js, photos.js)
// edit the raw <x-dc> template before the engine compiles it, so every data-dc-tpl number after the edit moves and the
// inventory selectors name other nodes: the category title, filters and list cards, the parent-category cards. Served
// from memory, React is always there before app.js, the order a fast CDN gives and the one the inventories were taken in.
const REFERENCE_SCRIPTS = [
  'https://unpkg.com/react@18.3.1/umd/react.production.min.js',
  'https://unpkg.com/react-dom@18.3.1/umd/react-dom.production.min.js',
];
const REFERENCE_SCRIPT_ORIGIN = 'https://unpkg.com/**';
const FETCH_ATTEMPTS = 3;
const FETCH_TIMEOUT_MS = 15000;

// A CDN that was down when the run started is asked again by the next context, but not on every page.
const RETRY_AFTER_MS = 60000;

const store = new Map();
let lastWarmAt = 0;
let inFlight = null;

async function fetchScript(url, fetchImpl) {
  for (let attempt = 1; attempt <= FETCH_ATTEMPTS; attempt++) {
    try {
      const response = await fetchImpl(url, { signal: AbortSignal.timeout(FETCH_TIMEOUT_MS) });
      if (response.ok) return { body: Buffer.from(await response.arrayBuffer()), contentType: response.headers.get('content-type') || 'application/javascript' };
    } catch {
      // A failed download leaves the page to load the script from the CDN itself, as it did before the cache.
    }
  }
  return null;
}

/** Downloads the reference's CDN scripts once per run; a script that cannot be fetched is left to the network. */
async function warmReferenceScripts({ urls = REFERENCE_SCRIPTS, fetchImpl = fetch, cache = store } = {}) {
  for (const url of urls.filter((u) => !cache.has(u))) {
    const script = await fetchScript(url, fetchImpl);
    if (script) cache.set(url, script);
  }
  return cache.size;
}

/** Warms the cache; a script still missing is asked for again later, and the run says which ones the network serves. */
async function warmOnce({ now = Date.now(), warm = warmReferenceScripts, cache = store, log = console.log } = {}) {
  if (inFlight) return inFlight;
  if (cache.size === REFERENCE_SCRIPTS.length || now - lastWarmAt < RETRY_AFTER_MS) return cache.size;
  lastWarmAt = now;
  inFlight = warm();
  const served = await inFlight.finally(() => { inFlight = null; });
  if (served < REFERENCE_SCRIPTS.length) log(`::warning title=Parity reference scripts::${served} of ${REFERENCE_SCRIPTS.length} CDN scripts served from memory; the page loads the rest from the CDN and may compile its template late`);
  return served;
}

/**
 * Route handler for the reference's CDN: a cached script is answered from memory with the CORS header its
 * integrity check needs; any other request goes to the network unchanged.
 */
function createReferenceScriptHandler(cache = store) {
  return async (route) => {
    const script = cache.get(route.request().url());
    if (!script) return route.fallback();
    return route.fulfill({
      status: 200,
      headers: { 'content-type': script.contentType, 'access-control-allow-origin': '*', 'cache-control': 'public, max-age=31536000, immutable' },
      body: script.body,
    });
  };
}

/** Serves the reference's CDN scripts from the run's cache in this context. */
async function serveReferenceScripts(context) {
  await warmOnce();
  await context.route(REFERENCE_SCRIPT_ORIGIN, createReferenceScriptHandler());
}

module.exports = { warmOnce, RETRY_AFTER_MS, REFERENCE_SCRIPTS, warmReferenceScripts, createReferenceScriptHandler, serveReferenceScripts };
