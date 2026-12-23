import type { PaginatedEnvelope } from '@/lib/api/types';

/**
 * SEO helpers shared by robots / sitemap / manifest / per-page metadata.
 *
 * `NEXT_PUBLIC_APP_URL` is the public site origin (canonical + OG/sitemap URLs);
 * `NEXT_PUBLIC_API_URL` is the API origin the server-side SEO fetches hit.
 */

const DEFAULT_SITE_URL = 'https://qbazaar.qa';
const DEFAULT_API_URL = 'http://localhost:8000';

// `next build` prerenders the sitemap and fails a page that takes over 60 s, so
// a stalled API must cost only the API-backed entries, never the build.
const API_TIMEOUT_MS = 5000;

export function siteUrl(): string {
  return (process.env.NEXT_PUBLIC_APP_URL ?? DEFAULT_SITE_URL).replace(/\/+$/, '');
}

export function absoluteUrl(path = ''): string {
  const suffix = path.startsWith('/') ? path : `/${path}`;
  return `${siteUrl()}${suffix}`;
}

/**
 * Where server code reaches the API. QBAZAAR_API_URL (server-only) can point at the
 * local vhost so a fetch skips the public hop; unset, the public URL is used.
 */
export function apiOrigin(): string {
  const origin = process.env.QBAZAAR_API_URL || process.env.NEXT_PUBLIC_API_URL || DEFAULT_API_URL;
  return origin.replace(/\/+$/, '');
}

/** How long a server fetch may be reused: seconds, or `'no-store'` for a request that must not be cached. */
export type ApiCachePolicy = number | 'no-store';

interface ApiFetchOptions {
  /** Sent as `Accept-Language`, for lists the API translates by header rather than by `?lang=`. */
  language?: string;
  /** Overrides the default API_TIMEOUT_MS for a fetch that blocks a page render. */
  timeoutMs?: number;
  /** Marks the call as this server's own record check (see `fetchApiRecord`). */
  asWebServer?: boolean;
}

/**
 * Server-only fetch against the public API. Returns `null` on any failure,
 * including no answer within API_TIMEOUT_MS, so a missing sitemap entry / OG
 * tag / first render degrades gracefully instead of 500-ing or stalling the
 * route.
 */
export async function fetchApiJson<T>(path: string, cachePolicy: ApiCachePolicy, options: ApiFetchOptions = {}): Promise<T | null> {
  return (await fetchApiOutcome<T>(path, cachePolicy, options)).json;
}

/** What a server fetch came back with: the body when it worked, and the status when the API answered. */
interface ApiOutcome<T> {
  json: T | null;
  /** `null` when there was no answer at all (network failure, timeout). */
  status: number | null;
  /** The API's own error code of a 404 (`AD_001`), absent for a 404 from a router or proxy. */
  errorCode?: string;
}

const NO_ANSWER: ApiOutcome<never> = { json: null, status: null };

function fetchApiOutcome<T>(path: string, cachePolicy: ApiCachePolicy, options: ApiFetchOptions): Promise<ApiOutcome<T>> {
  return withDeadline<ApiOutcome<T>>(options.timeoutMs ?? API_TIMEOUT_MS, async (signal) => {
    const res = await fetch(`${apiOrigin()}${path}`, {
      headers: {
        Accept: 'application/json',
        ...(options.language ? { 'Accept-Language': options.language } : {}),
        ...webServerHeaders(options),
      },
      ...(cachePolicy === 'no-store' ? { cache: 'no-store' as const } : { next: { revalidate: cachePolicy } }),
      signal,
    });

    if (!res.ok) return { json: null, status: res.status, errorCode: await readErrorCode(res) };

    return { json: (await res.json()) as T, status: res.status };
  }).catch(() => NO_ANSWER);
}

/**
 * The key both apps share, never a visitor address: Next hashes every request header into
 * the fetch cache key, so a per-visitor header would give each visitor their own cache entry
 * and make an existing record miss the cache. A constant header keeps one entry per URL. The
 * API counts these checks in their own bucket (TrustWebAppClientAddress).
 */
function webServerHeaders(options: ApiFetchOptions): Record<string, string> {
  const key = process.env.QBAZAAR_WEB_PROXY_KEY;
  return options.asWebServer && key ? { 'X-Web-Proxy-Key': key } : {};
}

export class DeadlineError extends Error {
  constructor(timeoutMs: number) {
    super(`No answer within ${timeoutMs}ms`);
    this.name = 'DeadlineError';
  }
}

/**
 * Runs `read`, which rejects with a DeadlineError when it has not finished after `timeoutMs`. The
 * abort signal alone is not enough: Next's patched fetch can wait on its cache lock without
 * looking at it, so the caller must stop waiting on its own clock. A result that arrives after
 * the deadline is dropped quietly instead of surfacing as an unhandled rejection.
 */
export async function withDeadline<T>(timeoutMs: number, read: (signal: AbortSignal) => Promise<T>): Promise<T> {
  const controller = new AbortController();
  let timer: ReturnType<typeof setTimeout> | undefined;
  const deadline = new Promise<never>((_, reject) => {
    timer = setTimeout(() => {
      controller.abort();
      reject(new DeadlineError(timeoutMs));
    }, timeoutMs);
  });

  try {
    const pending = read(controller.signal);
    pending.catch(() => {});
    return await Promise.race([pending, deadline]);
  } finally {
    clearTimeout(timer);
  }
}

async function readErrorCode(res: Response): Promise<string | undefined> {
  if (res.status !== 404) return undefined;
  try {
    const body = (await res.json()) as { error?: { code?: unknown } };
    return typeof body.error?.code === 'string' ? body.error.code : undefined;
  } catch {
    return undefined;
  }
}

/** A record read for a detail page: `missing` is true only when the API answered 404 with its own "no such record" code. */
export interface ApiRecord<T> {
  data: T | null;
  missing: boolean;
}

/**
 * Like `fetchApiData`, but tells "the API says it does not exist" from "the read failed", so a
 * page can answer 404 for the first and keep rendering through the second.
 */
export async function fetchApiRecord<T>(
  path: string,
  notFoundCode: string,
  revalidateSeconds = 3600,
  options: ApiFetchOptions = {},
): Promise<ApiRecord<T>> {
  const { json, status, errorCode } = await fetchApiOutcome<{ data?: T }>(path, revalidateSeconds, {
    ...options,
    asWebServer: true,
  });

  // A bare 404 (unknown route, a proxy during a deploy) says nothing about this record. A 429
  // means the API's bucket for these checks is full, i.e. a flood of made-up slugs: a slug that
  // could not be checked is not served as a page. Other failures stay open so an outage is not a 404.
  const missing = status === 429 || (status === 404 && errorCode === notFoundCode);
  return { data: json?.data ?? null, missing };
}

/** `fetchApiJson` unwrapped from the `{ success, data }` envelope. */
export async function fetchApiData<T>(
  path: string,
  revalidateSeconds = 3600,
  options: ApiFetchOptions = {},
): Promise<T | null> {
  const json = await fetchApiJson<{ success?: boolean; data?: T }>(path, revalidateSeconds, options);

  return json?.data ?? null;
}

/** A paginated list: its rows with the `meta` the pager needs. */
export async function fetchApiPage<T>(
  path: string,
  revalidateSeconds = 3600,
): Promise<PaginatedEnvelope<T> | null> {
  const json = await fetchApiJson<PaginatedEnvelope<T>>(path, revalidateSeconds);

  return json && Array.isArray(json.data) && json.meta ? json : null;
}

/**
 * Build a Schema.org BreadcrumbList from ordered { name, path } crumbs.
 * Paths are resolved to absolute URLs.
 */
export function breadcrumbJsonLd(
  crumbs: Array<{ name: string; path: string }>,
): Record<string, unknown> {
  return {
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: crumbs.map((crumb, index) => ({
      '@type': 'ListItem',
      position: index + 1,
      name: crumb.name,
      item: absoluteUrl(crumb.path),
    })),
  };
}
