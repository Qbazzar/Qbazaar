/**
 * Which responses may sit in a shared cache (a CDN in front of the site).
 *
 * The pages stay dynamic (the locale comes from a cookie), so a shared copy is
 * safe only for one kind of request: an anonymous visitor, reading an Arabic
 * public page, without RSC traffic or odd query strings. Everything else keeps
 * Next's private/no-store default. Pure functions, used by `proxy.ts`.
 */
import { DEFAULT_LOCALE, LOCALE_COOKIE } from '@/lib/i18n/locale';

/** Cookies that mark a signed-in browser (see lib/api/refresh-cookie.ts). */
const AUTH_COOKIES = ['qb_refresh_token', 'qb_session_only'];

/** Seconds a shared cache may serve a copy, and how long it may serve it stale while it refetches. */
export interface CacheTtl {
  sMaxAge: number;
  staleWhileRevalidate: number;
}

const LISTING_TTL: CacheTtl = { sMaxAge: 60, staleWhileRevalidate: 300 };
const RECORD_TTL: CacheTtl = { sMaxAge: 120, staleWhileRevalidate: 300 };
// Short stale window: a page rendered from a failed API call (200 with empty content) must not linger.
const STATIC_TTL: CacheTtl = { sMaxAge: 3600, staleWhileRevalidate: 600 };

/**
 * The allow-list: a path pattern per public page and its TTL. `paginated` marks
 * the routes that read `?page=`; on any other route a query string is never cached.
 * Anything not matching (api, account, checkout, post-ad, auth pages, search,
 * /ads/{id}/buy and /offer, help search, `.rsc` files ...) is never marked.
 */
const ROUTES: ReadonlyArray<{ pattern: RegExp; ttl: CacheTtl; paginated?: boolean }> = [
  { pattern: /^\/$/, ttl: LISTING_TTL },
  { pattern: /^\/categories$/, ttl: LISTING_TTL, paginated: true },
  { pattern: /^\/c\/[^/.]+$/, ttl: LISTING_TTL, paginated: true },
  { pattern: /^\/ads\/[^/.]+$/, ttl: RECORD_TTL },
  { pattern: /^\/u\/[^/.]+$/, ttl: RECORD_TTL },
  { pattern: /^\/companies$/, ttl: RECORD_TTL, paginated: true },
  { pattern: /^\/p\/[^/.]+$/, ttl: STATIC_TTL },
  { pattern: /^\/help$/, ttl: STATIC_TTL },
  { pattern: /^\/help\/(articles|c)\/[^/.]+$/, ttl: STATIC_TTL },
];

/** The only query strings that are cached, and only on paginated routes: the first listing pages. */
const ALLOWED_QUERY = /^page=[2-5]$/;

export interface EdgeCacheRequest {
  method: string;
  pathname: string;
  /** Raw query string with or without the leading `?`. */
  search: string;
  /** The raw `Cookie` header, so a duplicated cookie name is still visible. */
  cookieHeader: string | null;
  /** Lower-cased names of the request headers. */
  headerNames: readonly string[];
}

function parseCookies(header: string | null): Array<[string, string]> {
  if (!header) return [];
  return header
    .split(';')
    .map((part) => part.trim())
    .filter(Boolean)
    .map((part) => {
      const at = part.indexOf('=');
      return at < 0 ? [part, ''] : [part.slice(0, at).trim(), part.slice(at + 1).trim()];
    });
}

function isAnonymousArabic(cookies: Array<[string, string]>): boolean {
  const signedIn = cookies.some(([name]) => AUTH_COOKIES.includes(name));
  const otherLocale = cookies.some(([name, value]) => name === LOCALE_COOKIE && value !== DEFAULT_LOCALE);
  return !signedIn && !otherLocale;
}

function isFlightRequest({ headerNames, search }: EdgeCacheRequest): boolean {
  const query = new URLSearchParams(search);
  return (
    query.has('_rsc') ||
    headerNames.some((name) => name === 'rsc' || name === 'next-action' || name.startsWith('next-router-'))
  );
}

function hasCacheableQuery(search: string, paginated: boolean): boolean {
  const query = search.startsWith('?') ? search.slice(1) : search;
  return query === '' || (paginated && ALLOWED_QUERY.test(query));
}

/** The TTL for this request, or null when the response must stay private. */
export function edgeCacheTtl(request: EdgeCacheRequest): CacheTtl | null {
  if (request.method !== 'GET' && request.method !== 'HEAD') return null;
  if (!isAnonymousArabic(parseCookies(request.cookieHeader))) return null;
  if (isFlightRequest(request)) return null;
  const route = ROUTES.find(({ pattern }) => pattern.test(request.pathname));
  if (!route || !hasCacheableQuery(request.search, route.paginated === true)) return null;
  return route.ttl;
}

/** `Cache-Control` value of a shared copy. `max-age=0` makes browsers revalidate against the edge. */
export function publicCacheControl({ sMaxAge, staleWhileRevalidate }: CacheTtl): string {
  return `public, max-age=0, s-maxage=${sMaxAge}, stale-while-revalidate=${staleWhileRevalidate}`;
}

/**
 * Applies the public marking unless the headers already hold a `Set-Cookie`.
 * This only sees headers the proxy itself set: cookies a route handler or page
 * writes later are invisible here. Any new cookie writer on a marked path needs
 * review; the edge rule (never cache a response with Set-Cookie) is the second line of defence.
 */
export function markPublic(headers: Headers, ttl: CacheTtl): boolean {
  if (headers.has('set-cookie')) return false;
  headers.set('Cache-Control', publicCacheControl(ttl));
  return true;
}
