// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest';

import { DeadlineError, apiOrigin, fetchApiData, fetchApiJson, fetchApiPage, fetchApiRecord, withDeadline } from './seo';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
  vi.restoreAllMocks();
});

describe('apiOrigin', () => {
  it('prefers the server-only origin and falls back to the public one', () => {
    vi.stubEnv('NEXT_PUBLIC_API_URL', 'https://api.example.test/');
    vi.stubEnv('QBAZAAR_API_URL', '');
    expect(apiOrigin()).toBe('https://api.example.test');

    vi.stubEnv('QBAZAAR_API_URL', 'http://127.0.0.1:8000/');
    expect(apiOrigin()).toBe('http://127.0.0.1:8000');
  });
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
});

describe('fetchApiJson deadline', () => {
  afterEach(() => vi.useRealTimers());

  it('returns null on time even when fetch ignores the abort signal', async () => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>(() => {})));

    const pending = fetchApiJson('/api/v1/settings/public', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(999);
    let settled = false;
    void pending.then(() => (settled = true));
    await vi.advanceTimersByTimeAsync(0);
    expect(settled).toBe(false);

    await vi.advanceTimersByTimeAsync(1);
    await expect(pending).resolves.toBeNull();
  });

  it('returns null on time when the body never finishes', async () => {
    vi.useFakeTimers();
    const stuck = { ok: true, json: () => new Promise(() => {}) } as unknown as Response;
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(stuck));

    const pending = fetchApiJson('/api/v1/ads', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(1000);

    await expect(pending).resolves.toBeNull();
  });

  it('returns null when fetch rejects because the request was aborted', async () => {
    vi.useFakeTimers();
    vi.stubGlobal(
      'fetch',
      vi.fn(
        (_url: string, init: RequestInit) =>
          new Promise<Response>((_, reject) => {
            init.signal?.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')));
          }),
      ),
    );

    const pending = fetchApiJson('/api/v1/ads', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(1000);

    await expect(pending).resolves.toBeNull();
  });

  it('aborts the request when the time is up', async () => {
    vi.useFakeTimers();
    const fetchMock = vi.fn(() => new Promise<Response>(() => {}));
    vi.stubGlobal('fetch', fetchMock);

    const pending = fetchApiJson('/api/v1/ads', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(1000);
    await pending;

    const init = (fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1];
    expect(init.signal?.aborted).toBe(true);
  });

  it('clears its timer after an answer and leaves the answer unchanged', async () => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: true, data: [1] })));

    await expect(fetchApiJson('/api/v1/ads', 60)).resolves.toEqual({ success: true, data: [1] });
    expect(vi.getTimerCount()).toBe(0);
  });

  it('clears its timer after a failure and raises nothing unhandled', async () => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('offline')));

    await expect(fetchApiJson('/api/v1/ads', 60)).resolves.toBeNull();
    expect(vi.getTimerCount()).toBe(0);
  });

  it('swallows a late failure after giving up', async () => {
    vi.useFakeTimers();
    let fail!: (e: Error) => void;
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>((_r, reject) => (fail = reject))));

    const pending = fetchApiJson('/api/v1/ads', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(1000);
    await expect(pending).resolves.toBeNull();

    fail(new Error('late'));
    await vi.advanceTimersByTimeAsync(0);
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

  it('is missing when the API throttles the check, so a slug it could not verify is never rendered', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: false }, { status: 429 })));

    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: true });
  });

  it('is not missing when the API fails or does not answer', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({}, { status: 500 })));
    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });

    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({}, { status: 503 })));
    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });

    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('down')));
    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: null, missing: false });
  });

  it('is not missing when the read never settles', async () => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>(() => {})));

    const pending = fetchApiRecord('/api/v1/ads/1', 'AD_001', 60, { timeoutMs: 1000 });
    await vi.advanceTimersByTimeAsync(1000);

    await expect(pending).resolves.toEqual({ data: null, missing: false });
    vi.useRealTimers();
  });

  it('unwraps the record when it exists', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: true, data: { id: 1 } })));

    await expect(fetchApiRecord('/api/v1/ads/1', 'AD_001')).resolves.toEqual({ data: { id: 1 }, missing: false });
  });

  it('sends the shared key, and only a constant one, so the fetch cache key stays per URL', async () => {
    vi.stubEnv('QBAZAAR_WEB_PROXY_KEY', 'shared-key');
    const fetchMock = vi.fn().mockImplementation(async () => Response.json({ data: { id: 1 } }));
    vi.stubGlobal('fetch', fetchMock);

    await fetchApiRecord('/api/v1/ads/1', 'AD_001');
    await fetchApiRecord('/api/v1/ads/1', 'AD_001');

    const sent = fetchMock.mock.calls.map(([, init]) => init.headers);
    expect(sent[0]).toEqual({ Accept: 'application/json', 'X-Web-Proxy-Key': 'shared-key' });
    expect(sent[1]).toEqual(sent[0]);
    expect(Object.keys(sent[0]).some((name) => /ip|forwarded/i.test(name))).toBe(false);
  });

  it('sends no key when none is configured, and other reads never send it', async () => {
    const fetchMock = vi.fn().mockImplementation(async () => Response.json({ data: [] }));
    vi.stubGlobal('fetch', fetchMock);

    await fetchApiRecord('/api/v1/ads/1', 'AD_001');
    vi.stubEnv('QBAZAAR_WEB_PROXY_KEY', 'shared-key');
    await fetchApiData('/api/v1/categories/tree');

    expect(fetchMock.mock.calls[0][1].headers).toEqual({ Accept: 'application/json' });
    expect(fetchMock.mock.calls[1][1].headers).toEqual({ Accept: 'application/json' });
  });
});

describe('withDeadline', () => {
  it('rejects with the error of a read that throws at once, and leaves no timer behind', async () => {
    vi.useFakeTimers();

    await expect(
      withDeadline(1000, () => {
        throw new Error('boom');
      }),
    ).rejects.toThrow('boom');

    expect(vi.getTimerCount()).toBe(0);
  });

  it('rejects with a DeadlineError and drops a late failure quietly', async () => {
    vi.useFakeTimers();
    let fail: (error: Error) => void = () => {};
    const pending = withDeadline(1000, () => new Promise<never>((_, reject) => (fail = reject)));
    const assertion = expect(pending).rejects.toBeInstanceOf(DeadlineError);
    await vi.advanceTimersByTimeAsync(1000);
    await assertion;

    fail(new Error('late'));
    await vi.advanceTimersByTimeAsync(0);
  });
});
