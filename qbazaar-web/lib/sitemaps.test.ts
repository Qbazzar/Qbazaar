// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiJson = vi.fn();

vi.mock('@/lib/seo', () => ({
  siteUrl: () => 'https://qbazaar.qa',
  fetchApiJson: (path: string, cachePolicy: unknown) => fetchApiJson(path, cachePolicy),
}));

import { isSitemapFeed, parseChunkFile, sitemapChunkXml, sitemapIndexXml, sitemapResponse } from './sitemaps';

function chunk(data: unknown[], lastPage = 1) {
  return { success: true, data, meta: { current_page: 1, per_page: 5000, total: data.length, last_page: lastPage } };
}

describe('sitemaps', () => {
  beforeEach(() => fetchApiJson.mockReset());

  it('indexes one chunk file per page of the API, cached for an hour', async () => {
    fetchApiJson.mockResolvedValue(chunk([{ id: 'a' }], 3));

    const result = await sitemapIndexXml('ads');

    expect(fetchApiJson).toHaveBeenCalledWith('/api/v1/sitemap/ads?page=1', 3600);
    expect(result.status).toBe('ok');
    const xml = result.status === 'ok' ? result.xml : '';
    expect(xml).toContain('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">');
    expect(xml.match(/<sitemap>/g)).toHaveLength(3);
    expect(xml).toContain('<loc>https://qbazaar.qa/sitemaps/ads/3.xml</loc>');
  });

  it('reads chunk 1 for the index with the same cached call as the chunk file, so Next fetches it once', async () => {
    fetchApiJson.mockResolvedValue(chunk([{ id: 'a' }], 2));

    await sitemapIndexXml('ads');
    await sitemapChunkXml('ads', 1);

    expect(fetchApiJson).toHaveBeenCalledTimes(2);
    expect(fetchApiJson.mock.calls[0]).toEqual(fetchApiJson.mock.calls[1]);
  });

  it('lists the ads of a chunk with their last change', async () => {
    fetchApiJson.mockResolvedValue(chunk([
      { id: '01ad', updated_at: '2026-11-30T10:00:00+00:00' },
      { id: '01ae', updated_at: null },
    ]));

    const result = await sitemapChunkXml('ads', 1);
    const xml = result.status === 'ok' ? result.xml : '';

    expect(xml).toContain('<url><loc>https://qbazaar.qa/ads/01ad</loc><lastmod>2026-11-30T10:00:00.000Z</lastmod></url>');
    expect(xml).toContain('<url><loc>https://qbazaar.qa/ads/01ae</loc></url>');
  });

  it('points company entries at their public profile', async () => {
    fetchApiJson.mockResolvedValue(chunk([{ id: '01co', updated_at: '2026-11-30T10:00:00Z' }]));

    const result = await sitemapChunkXml('companies', 1);

    expect(fetchApiJson).toHaveBeenCalledWith('/api/v1/sitemap/companies?page=1', 3600);
    expect(result.status === 'ok' && result.xml).toContain('<loc>https://qbazaar.qa/u/01co</loc>');
  });

  it('escapes what it writes into the XML', async () => {
    fetchApiJson.mockResolvedValue(chunk([{ id: 'a&b<c>' }]));

    const result = await sitemapChunkXml('ads', 1);
    const xml = result.status === 'ok' ? result.xml : '';

    expect(xml).toContain('<loc>https://qbazaar.qa/ads/a%26b%3Cc%3E</loc>');
    expect(xml).not.toContain('a&b');
  });

  it('answers 404 past the last chunk and 503 while the API is down', async () => {
    fetchApiJson.mockResolvedValue(chunk([], 1));
    const past = sitemapResponse(await sitemapChunkXml('ads', 2));

    fetchApiJson.mockResolvedValue(null);
    const down = sitemapResponse(await sitemapIndexXml('ads'));

    expect(past.status).toBe(404);
    expect(down.status).toBe(503);
    expect(down.headers.get('Retry-After')).toBe('3600');
  });

  it('serves XML that the edge may keep for an hour', async () => {
    const response = sitemapResponse({ status: 'ok', xml: '<urlset/>' });

    expect(response.headers.get('Content-Type')).toBe('application/xml; charset=utf-8');
    expect(response.headers.get('Cache-Control')).toContain('s-maxage=3600');
    await expect(response.text()).resolves.toBe('<urlset/>');
  });

  it('accepts only known feeds and chunk files', () => {
    expect(isSitemapFeed('ads')).toBe(true);
    expect(isSitemapFeed('companies')).toBe(true);
    expect(isSitemapFeed('constructor')).toBe(false);
    expect(parseChunkFile('1.xml')).toBe(1);
    expect(parseChunkFile('1000.xml')).toBe(1000);
    expect(parseChunkFile('0.xml')).toBeNull();
    expect(parseChunkFile('1001.xml')).toBeNull();
    expect(parseChunkFile('01.xml')).toBeNull();
    expect(parseChunkFile('1.json')).toBeNull();
  });
});
