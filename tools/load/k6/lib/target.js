// Where the load goes, and the guard that keeps it off production (OPS-18.17).
//
// Hosts come only from the environment (BASE_URL, WS_URL), never from the repo.
// Production is refused before a single request: every host in the qbazaar.qa
// zone (the live site, its API, its CDN and its sockets all live there) and
// every host listed in PROD_HOSTS, a comma-separated list for names or
// addresses the repo cannot know (the origin server's IP, a second domain).
// An entry that starts with a dot also covers its subdomains: ".example.com".
//
// ALLOW_PRODUCTION=yes switches the guard off. Never set it: a load test
// against production slows every real user down and pages the owner.

const PRODUCTION_ZONE = 'qbazaar.qa';

// k6 has no URL class, so the host is cut out by hand: scheme, user info,
// then a bracketed IPv6 address or everything up to the port or path.
export function hostOf(url) {
  const rest = String(url)
    .trim()
    .replace(/^[a-z][a-z0-9+.-]*:\/\//i, '')
    .replace(/^[^/?#@]*@/, '');
  const host = rest.startsWith('[') ? rest.slice(1, rest.indexOf(']')) : rest.split(/[/:?#]/)[0];

  return host.replace(/\.+$/, '').toLowerCase();
}

function productionHosts() {
  return (__ENV.PROD_HOSTS || '')
    .split(',')
    .map((entry) => entry.trim().toLowerCase().replace(/\.+$/, ''))
    .filter(Boolean);
}

export function isProductionHost(host) {
  if (host === PRODUCTION_ZONE || host.endsWith(`.${PRODUCTION_ZONE}`)) {
    return true;
  }

  return productionHosts().some((entry) =>
    entry.startsWith('.') ? host === entry.slice(1) || host.endsWith(entry) : host === entry,
  );
}

export function refuseProduction(name, url) {
  const host = hostOf(url);

  if (!host) {
    throw new Error(`${name} has no host: ${url}`);
  }

  if (isProductionHost(host) && __ENV.ALLOW_PRODUCTION !== 'yes') {
    throw new Error(
      `${name} points at ${host}, a production host. Load tests run against staging only (DOCS/LOAD-TEST.md).`,
    );
  }
}

// An http(s) or ws(s) base URL from the environment, without a trailing slash.
export function targetUrl(name, example) {
  const value = (__ENV[name] || '').trim();

  if (!value) {
    throw new Error(`Set ${name} to the staging address, e.g. -e ${name}=${example}`);
  }

  refuseProduction(name, value);

  return value.replace(/\/+$/, '');
}
