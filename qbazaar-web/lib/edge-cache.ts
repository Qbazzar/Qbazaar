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
const STATIC_TTL: CacheTtl = { sMaxAge: 3600, staleWhileRevalidate: 86400 };

/**
 * The allow-list: a path pattern per public page and its TTL. Anything not
 * matching (api, account, checkout, post-ad, auth pages, search, /ads/{id}/buy
 * and /offer, help search, `.rsc` files ...) is never marked.
 */
const ROUTES: ReadonlyArray<{ pattern: RegExp; ttl: CacheTtl }> = [
  { pattern: /^\/$/, ttl: LISTING_TTL },
  { pattern: /^\/categories$/, ttl: LISTING_TTL },
  { pattern: /^\/c\/[^/.]+$/, ttl: LISTING_TTL },
  { pattern: /^\/ads\/[^/.]+$/, ttl: RECORD_TTL },
  { pattern: /^\/u\/[^/.]+$/, ttl: RECORD_TTL },
  { pattern: /^\/companies$/, ttl: RECORD_TTL },
  { pattern: /^\/p\/[^/.]+$/, ttl: STATIC_TTL },
  { pattern: /^\/help$/, ttl: STATIC_TTL },
  { pattern: /^\/help\/(articles|c)\/[^/.]+$/, ttl: STATIC_TTL },
];

/** The only query strings that are cached: the first listing pages. */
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

function hasCacheableQuery(search: string): boolean {
  const query = search.startsWith('?') ? search.slice(1) : search;
  return query === '' || ALLOWED_QUERY.test(query);
}

/** The TTL for this request, or null when the response must stay private. */
export function edgeCacheTtl(request: EdgeCacheRequest): CacheTtl | null {
  if (request.method !== 'GET' && request.method !== 'HEAD') return null;
  if (!isAnonymousArabic(parseCookies(request.cookieHeader))) return null;
  if (isFlightRequest(request) || !hasCacheableQuery(request.search)) return null;
  return ROUTES.find(({ pattern }) => pattern.test(request.pathname))?.ttl ?? null;
}

/** `Cache-Control` value of a shared copy. `max-age=0` makes browsers revalidate against the edge. */
export function publicCacheControl({ sMaxAge, staleWhileRevalidate }: CacheTtl): string {
  return `public, max-age=0, s-maxage=${sMaxAge}, stale-while-revalidate=${staleWhileRevalidate}`;
}

/**
 * Applies the public marking unless the response would set a cookie: a copy
 * carrying `Set-Cookie` would hand one visitor's cookie to everyone.
 */
export function markPublic(headers: Headers, ttl: CacheTtl): boolean {
  if (headers.has('set-cookie')) return false;
  headers.set('Cache-Control', publicCacheControl(ttl));
  return true;
}
