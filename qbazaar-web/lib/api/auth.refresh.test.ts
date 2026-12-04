import { afterEach, describe, expect, it, vi } from 'vitest';
import { refresh } from '@/lib/api/auth';

afterEach(() => vi.unstubAllGlobals());

function stubFetch(answer: () => Promise<Response>) {
  const fetchMock = vi.fn((_url: string, _init?: RequestInit) => answer());
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}

describe('refresh()', () => {
  it('posts to the local route with the cookie', async () => {
    const fetchMock = stubFetch(() => Promise.resolve(new Response(null, { status: 204 })));

    await refresh();

    expect(fetchMock).toHaveBeenCalledWith(
      '/api/auth/refresh',
      expect.objectContaining({ method: 'POST', credentials: 'include' }),
    );
  });

  it('returns null on a 204 (anonymous visitor)', async () => {
    stubFetch(() => Promise.resolve(new Response(null, { status: 204 })));
    expect(await refresh()).toBeNull();
  });

  it('returns the token on a 200', async () => {
    const token = { access_token: 'AT', token_type: 'Bearer', expires_in: 900 };
    stubFetch(() => Promise.resolve(Response.json({ success: true, data: { token } })));
    expect(await refresh()).toEqual({ token });
  });

  it('returns null when the route refuses', async () => {
    stubFetch(() => Promise.resolve(Response.json({ success: false }, { status: 401 })));
    expect(await refresh()).toBeNull();
  });

  it('returns null on a body that is not JSON', async () => {
    stubFetch(() => Promise.resolve(new Response('<html>', { status: 200 })));
    expect(await refresh()).toBeNull();
  });

  it('returns null when the request fails', async () => {
    stubFetch(() => Promise.reject(new Error('network')));
    expect(await refresh()).toBeNull();
  });
});
