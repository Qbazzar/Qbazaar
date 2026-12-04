// Proxy handler for the localhost CORS harness. Kept free of Playwright so it can be unit tested.
const stats = { aborted: 0, retried: 0 };

// A read that failed on the way (a reset connection to the live API) is tried once more: a page that rendered without
// its data reports the data as design differences. Writes are never repeated.
const RETRY_METHODS = new Set(['GET', 'HEAD']);
const RETRY_PAUSE_MS = 300;

async function fetchWithRetry(route) {
  try {
    return await route.fetch();
  } catch (error) {
    if (!RETRY_METHODS.has(route.request().method())) throw error;
    stats.retried += 1;
    await new Promise((resolve) => { setTimeout(resolve, RETRY_PAUSE_MS); });
    return route.fetch();
  }
}

/** Builds the route handler: forwards the request with CORS headers, counts every request it had to abort. */
function createProxyHandler(cors) {
  return async (route) => {
    if (route.request().method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    // A page that closes while its request is in flight makes fetch() reject; that must not end the run,
    // and the error is not printed because Playwright's call log carries the session's Authorization header.
    // The count is reported at the end of the run, so a real API outage is not lost in the silence.
    try {
      const response = await fetchWithRetry(route);
      await route.fulfill({ response, headers: { ...response.headers(), ...cors } });
    } catch {
      stats.aborted += 1;
      await route.abort().catch(() => {});
    }
  };
}

const abortedCount = () => stats.aborted;
const proxySummaryLine = () => `proxy: ${stats.aborted} requests aborted, ${stats.retried} reads retried`;
const resetProxyStats = () => { stats.aborted = 0; stats.retried = 0; };

module.exports = { createProxyHandler, abortedCount, proxySummaryLine, resetProxyStats };
