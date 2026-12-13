// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';

import { fetchApiData, fetchApiJson, fetchApiPage, fetchApiRecord } from './seo';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe('fetchApiData', () => {
  it('unwraps the data envelope', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(Response.json({ success: true, data: [{ slug: 'vehicles' }] })),
    );

    await expect(fetchApiData('/api/v1/categories/tree')).resolves.toEqual([{ slug: 'vehicles' }]);
  });

  it('returns null for an error response', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: false }, { status: 404 })));

    await expect(fetchApiData('/api/v1/ads')).resolves.toBeNull();
  });

  it('gives up on an API that never answers', async () => {
    const timeout = new AbortController();
    vi.spyOn(AbortSignal, 'timeout').mockReturnValue(timeout.signal);
    vi.stubGlobal(
      'fetch',
      vi.fn(
        (_url: string, init?: RequestInit) =>
          new Promise<Response>((_resolve, reject) => {
            init?.signal?.addEventListener('abort', () => reject(init.signal?.reason));
          }),
      ),
    );

    const pending = fetchApiData('/api/v1/ads');
    timeout.abort(new DOMException('The operation timed out.', 'TimeoutError'));

    await expect(pending).resolves.toBeNull();
  });
});

describe('fetchApiJson', () => {
  it('keeps a timed copy in the Next data cache, so the same URL is fetched once per period', async () => {
    const fetchMock = vi.fn().mockResolvedValue(Response.json({ success: true, data: [] }));
    vi.stubGlobal('fetch', fetchMock);

    await fetchApiJson('/api/v1/sitemap/ads?page=1', 3600);

    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toMatch(/\/api\/v1\/sitemap\/ads\?page=1$/);
    expect(init).toMatchObject({ next: { revalidate: 3600 } });
    expect(init).not.toHaveProperty('cache');
  });

  it('skips the data cache only when asked to', async () => {
    const fetchMock = vi.fn().mockResolvedValue(Response.json({ success: true, data: [] }));
    vi.stubGlobal('fetch', fetchMock);

    await fetchApiJson('/api/v1/ads', 'no-store');

    expect(fetchMock.mock.calls[0][1]).toMatchObject({ cache: 'no-store' });
    expect(fetchMock.mock.calls[0][1]).not.toHaveProperty('next');
  });
});

describe('fetchApiPage', () => {
  it('keeps the rows together with their meta', async () => {
    const meta = { current_page: 2, per_page: 20, total: 41, last_page: 3 };
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: true, data: [{ id: 'a' }], meta })));

    await expect(fetchApiPage('/api/v1/companies?page=2')).resolves.toEqual({ success: true, data: [{ id: 'a' }], meta });
  });

  it('returns null for a body that is not a page', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: true, data: { id: 'a' } })));

    await expect(fetchApiPage('/api/v1/companies')).resolves.toBeNull();
  });
});

describe('fetchApiRecord', () => {
  const notFound = (code: string) => Response.json({ success: false, error: { code } }, { status: 404 });

  it('is missing when the API answers 404 with its own code for that record', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(notFound('AD_001')));

    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: true });
  });

  it('is not missing for a 404 that is not about the record: a route or proxy 404, or another code', async () => {
    for (const response of [new Response('Not Found', { status: 404 }), notFound('NOT_FOUND')]) {
      vi.stubGlobal('fetch', vi.fn().mockResolvedValue(response));
      await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });
    }
  });

  it('is not missing when the API fails or does not answer', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({}, { status: 500 })));
    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });

    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('down')));
    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });
  });

  it('unwraps the record when it exists', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: true, data: { id: 1 } })));

    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: { id: 1 }, missing: false });
  });
});
