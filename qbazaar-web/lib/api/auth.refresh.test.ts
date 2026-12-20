import { afterEach, describe, expect, it, vi } from 'vitest';
import { refresh } from '@/lib/api/auth';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

function stubFetch(answer: () => Promise<Response>) {
  const fetchMock = vi.fn((_url: string, _init?: RequestInit) => answer());
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}

/** Settles the retry waits of a refresh that hit a passing problem. */
async function settle<T>(pending: Promise<T>): Promise<T> {
  await vi.runAllTimersAsync();
  return pending;
}

const token = { access_token: 'AT', token_type: 'Bearer', expires_in: 900 };

describe('refresh()', () => {
  it('posts to the local route with the cookie', async () => {
    const fetchMock = stubFetch(() => Promise.resolve(new Response(null, { status: 204 })));

    await refresh();

    expect(fetchMock).toHaveBeenCalledWith(
      '/api/auth/refresh',
      expect.objectContaining({ method: 'POST', credentials: 'include' }),
    );
  });

  it('reports an anonymous visitor on a 204', async () => {
    stubFetch(() => Promise.resolve(new Response(null, { status: 204 })));
    expect(await refresh()).toEqual({ status: 'anonymous' });
  });

  it('returns the token on a 200', async () => {
    stubFetch(() => Promise.resolve(Response.json({ success: true, data: { token } })));
    expect(await refresh()).toEqual({ status: 'ok', token });
  });

  it('reports no session on a 401 without retrying', async () => {
    const fetchMock = stubFetch(() => Promise.resolve(Response.json({ success: false }, { status: 401 })));

    expect(await refresh()).toEqual({ status: 'anonymous' });
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it.each([400, 403, 404, 408])('does not sign anyone out on a %i from the edge', async (status) => {
    vi.useFakeTimers();
    stubFetch(() => Promise.resolve(new Response(null, { status })));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
  });

  it('signs out on a 403 the API answers with a terminal auth code', async () => {
    vi.useFakeTimers();
    const body = { success: false, error: { code: 'AUTH_002' } };
    const fetchMock = stubFetch(() => Promise.resolve(Response.json(body, { status: 403 })));

    expect(await settle(refresh())).toEqual({ status: 'anonymous' });
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it('does not sign out on an HTML 403 from the edge', async () => {
    vi.useFakeTimers();
    stubFetch(() => Promise.resolve(new Response('<html>blocked</html>', { status: 403 })));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
  });

  it('runs one request for callers that overlap', async () => {
    const fetchMock = stubFetch(() => Promise.resolve(Response.json({ success: true, data: { token } })));

    const results = await Promise.all([refresh(), refresh(), refresh()]);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(results.every((r) => r.status === 'ok')).toBe(true);
  });

  it('retries a 503 and recovers on the next answer', async () => {
    vi.useFakeTimers();
    const answers = [new Response(null, { status: 503 }), Response.json({ success: true, data: { token } })];
    const fetchMock = stubFetch(() => Promise.resolve(answers.shift() as Response));

    expect(await settle(refresh())).toEqual({ status: 'ok', token });
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });

  it('does not retry a 429 after a moment: the limit is per minute', async () => {
    vi.useFakeTimers();
    const fetchMock = stubFetch(() => Promise.resolve(new Response(null, { status: 429 })));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });

  it.each([500, 502, 503])('reports a passing problem after retrying a %i', async (status) => {
    vi.useFakeTimers();
    const fetchMock = stubFetch(() => Promise.resolve(new Response(null, { status })));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
    expect(fetchMock).toHaveBeenCalledTimes(3);
  });

  it('reports a passing problem when the request fails', async () => {
    vi.useFakeTimers();
    stubFetch(() => Promise.reject(new Error('network')));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
  });

  it('reports a passing problem on a body that is not JSON', async () => {
    vi.useFakeTimers();
    stubFetch(() => Promise.resolve(new Response('<html>', { status: 200 })));

    expect(await settle(refresh())).toEqual({ status: 'unavailable' });
  });
});
