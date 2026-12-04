import type { PaginatedEnvelope } from '@/lib/api/types';
import { fetchApiJson, siteUrl } from '@/lib/seo';

/**
 * The public pages too many for one sitemap file: each feed is a sitemap
 * index (`/sitemaps/{feed}.xml`) over chunk files (`/sitemaps/{feed}/{n}.xml`).
 * One chunk is one page of the API's sitemap endpoint (5000 entries), far
 * under the 50,000 URLs and 50 MB a sitemap file may hold.
 */
const FEEDS = {
  ads: { api: '/api/v1/sitemap/ads', path: (id: string) => `/ads/${id}` },
  companies: { api: '/api/v1/sitemap/companies', path: (id: string) => `/u/${id}` },
} as const;

export type SitemapFeed = keyof typeof FEEDS;

export const SITEMAP_FEEDS = Object.keys(FEEDS) as SitemapFeed[];

/** The API caches each chunk for an hour; the web's copy lives as long, so crawlers never reach the database. */
const REVALIDATE_SECONDS = 3600;
/** The API's `qbazaar.sitemap.max_page`. */
const MAX_CHUNK = 1000;

const XML_HEADER = '<?xml version="1.0" encoding="UTF-8"?>';
const SITEMAP_NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

interface SitemapEntry {
  id: string;
  updated_at?: string | null;
}

export function isSitemapFeed(value: string): value is SitemapFeed {
  return Object.prototype.hasOwnProperty.call(FEEDS, value);
}

/** The chunk number of a `{n}.xml` file name, or null when it is not one. */
export function parseChunkFile(file: string): number | null {
  const match = /^([1-9]\d{0,3})\.xml$/.exec(file);
  const chunk = match ? Number(match[1]) : null;
  return chunk !== null && chunk <= MAX_CHUNK ? chunk : null;
}

/** The URL of a feed's sitemap index, as robots.txt lists it. */
export function sitemapIndexUrl(feed: SitemapFeed): string {
  return `${siteUrl()}/sitemaps/${feed}.xml`;
}

function escapeXml(value: string): string {
  return value.replace(/[<>&'"]/g, (char) => `&#${char.charCodeAt(0)};`);
}

function fetchChunk(feed: SitemapFeed, chunk: number): Promise<PaginatedEnvelope<SitemapEntry> | null> {
  return fetchApiJson<PaginatedEnvelope<SitemapEntry>>(`${FEEDS[feed].api}?page=${chunk}`, REVALIDATE_SECONDS);
}

function isChunk(body: PaginatedEnvelope<SitemapEntry> | null): body is PaginatedEnvelope<SitemapEntry> {
  return body !== null && Array.isArray(body.data) && typeof body.meta?.last_page === 'number';
}

/** A `<lastmod>` in W3C date-time form, or nothing for a missing or broken stamp. */
function lastModified(stamp: string | null | undefined): string {
  const time = stamp ? Date.parse(stamp) : Number.NaN;
  return Number.isFinite(time) ? `<lastmod>${new Date(time).toISOString()}</lastmod>` : '';
}

/**
 * What a sitemap route answers: the XML, a chunk past the last one, or no
 * answer from the API, when the route says "try later" rather than hand
 * crawlers an empty list.
 */
export type SitemapResult = { status: 'ok'; xml: string } | { status: 'missing' } | { status: 'unavailable' };

/** The sitemap index of a feed: one entry per chunk file. */
export async function sitemapIndexXml(feed: SitemapFeed): Promise<SitemapResult> {
  const first = await fetchChunk(feed, 1);
  if (!isChunk(first)) return { status: 'unavailable' };

  const chunks = Math.min(Math.max(first.meta.last_page, 1), MAX_CHUNK);
  const base = siteUrl();
  const entries = Array.from({ length: chunks }, (_, index) => `<sitemap><loc>${escapeXml(`${base}/sitemaps/${feed}/${index + 1}.xml`)}</loc></sitemap>`);

  return { status: 'ok', xml: `${XML_HEADER}<sitemapindex xmlns="${SITEMAP_NS}">${entries.join('')}</sitemapindex>` };
}

/** One chunk file of a feed: its URLs with their last change. */
export async function sitemapChunkXml(feed: SitemapFeed, chunk: number): Promise<SitemapResult> {
  const body = await fetchChunk(feed, chunk);
  if (!isChunk(body)) return { status: 'unavailable' };
  if (chunk > 1 && body.data.length === 0) return { status: 'missing' };

  const base = siteUrl();
  const urls = body.data
    .filter((entry) => typeof entry?.id === 'string' && entry.id !== '')
    .map((entry) => `<url><loc>${escapeXml(`${base}${FEEDS[feed].path(encodeURIComponent(entry.id))}`)}</loc>${lastModified(entry.updated_at)}</url>`);

  return { status: 'ok', xml: `${XML_HEADER}<urlset xmlns="${SITEMAP_NS}">${urls.join('')}</urlset>` };
}

/** The HTTP answer of a sitemap route: cached at the edge as long as the data behind it. */
export function sitemapResponse(result: SitemapResult): Response {
  switch (result.status) {
    case 'ok':
      return new Response(result.xml, {
        headers: {
          'Content-Type': 'application/xml; charset=utf-8',
          'Cache-Control': `public, max-age=0, s-maxage=${REVALIDATE_SECONDS}, stale-while-revalidate=${REVALIDATE_SECONDS}`,
        },
      });
    case 'missing':
      return new Response('Not Found', { status: 404 });
    default:
      // The API is down or slow: crawlers retry a 503 later and keep what they already know.
      return new Response('Service Unavailable', { status: 503, headers: { 'Retry-After': '3600' } });
  }
}
