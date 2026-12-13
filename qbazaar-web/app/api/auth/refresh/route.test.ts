// @vitest-environment node
import { NextRequest } from 'next/server';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { POST } from './route';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

const RT1 = `rt_${'1'.repeat(26)}${'a'.repeat(16)}`;

function requestWith(cookie?: string, headers: Record<string, string> = { 'sec-fetch-site': 'same-origin' }): NextRequest {
  return new NextRequest('http://localhost/api/auth/refresh', {
    method: 'POST',
    headers: cookie ? { ...headers, cookie } : headers,
  });
}

/** A fetch stub answering every call with a fresh successful rotation. */
function upstreamOk() {
  return vi.fn<typeof fetch>(
    async () =>
      new Response(
        JSON.stringify({
          success: true,
          data: { user: {}, tokens: { access_token: 'AT', refresh_token: 'RT2', token_type: 'Bearer', expires_in: 900 } },
        }),
        { status: 200 },
      ),
  );
}

describe('POST /api/auth/refresh', () => {
  it('answers 204 without calling upstream when there is no refresh cookie', async () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal('fetch', fetchSpy);

    const res = await POST(requestWith());

    expect(res.status).toBe(204);
    expect(fetchSpy).not.toHaveBeenCalled();
  });

  it('rotates the cookie and returns only the access token when signed in', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(
          JSON.stringify({
            success: true,
            data: {
              user: {},
              tokens: {
                access_token: 'AT',
                refresh_token: 'RT2',
                token_type: 'Bearer',
                expires_in: 900,
              },
            },
          }),
          { status: 200 },
        ),
      ),
    );

    const res = await POST(requestWith(`qb_refresh_token=${RT1}`));
    const body = await res.json();

    expect(res.status).toBe(200);
    expect(body.data.token.access_token).toBe('AT');
    expect(JSON.stringify(body)).not.toContain('RT2');
    expect(res.cookies.get('qb_refresh_token')?.value).toBe('RT2');
    expect(res.cookies.get('qb_refresh_token')?.maxAge).toBe(60 * 60 * 24 * 30);
  });

  it('keeps a sign-in without "Remember me" a browser-session cookie', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(
          JSON.stringify({
            success: true,
            data: {
              user: {},
              tokens: { access_token: 'AT', refresh_token: 'RT2', token_type: 'Bearer', expires_in: 900 },
            },
          }),
          { status: 200 },
        ),
      ),
    );

    const res = await POST(requestWith(`qb_refresh_token=${RT1}; qb_session_only=1`));

    expect(res.cookies.get('qb_refresh_token')?.value).toBe('RT2');
    expect(res.cookies.get('qb_refresh_token')?.maxAge).toBeUndefined();
  });

  it('refuses a request from another site without calling upstream', async () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal('fetch', fetchSpy);

    const res = await POST(requestWith(`qb_refresh_token=${RT1}`, { 'sec-fetch-site': 'cross-site' }));

    expect(res.status).toBe(403);
    expect(fetchSpy).not.toHaveBeenCalled();
    expect(res.headers.getSetCookie()).toEqual([]);
  });

  it('drops a cookie that is not a refresh token without calling upstream', async () => {
    const fetchSpy = vi.fn();
    vi.stubGlobal('fetch', fetchSpy);

    const res = await POST(requestWith('qb_refresh_token=x'));

    expect(res.status).toBe(401);
    expect(fetchSpy).not.toHaveBeenCalled();
    expect(res.cookies.get('qb_refresh_token')?.maxAge).toBe(0);
  });

  it('describes the visitor to the API, with the address only under the shared key', async () => {
    const fetchSpy = upstreamOk();
    vi.stubGlobal('fetch', fetchSpy);
    const visitor = {
      'sec-fetch-site': 'same-origin',
      'user-agent': 'Mozilla/5.0 Chrome/131.0',
      'x-forwarded-for': '10.0.0.1, 203.0.113.7',
    };

    await POST(requestWith(`qb_refresh_token=${RT1}`, visitor));
    const anonymous = fetchSpy.mock.calls[0][1]?.headers as Record<string, string>;
    expect(anonymous['User-Agent']).toBe('Mozilla/5.0 Chrome/131.0');
    expect(anonymous['X-Client-Platform']).toBe('web');
    expect(anonymous['X-Web-Client-IP']).toBeUndefined();
    expect(anonymous['X-Web-Proxy-Key']).toBeUndefined();

    vi.stubEnv('QBAZAAR_WEB_PROXY_KEY', 'shared-key');
    await POST(requestWith(`qb_refresh_token=${RT1}`, visitor));
    const keyed = fetchSpy.mock.calls[1][1]?.headers as Record<string, string>;
    expect(keyed['X-Web-Proxy-Key']).toBe('shared-key');
    expect(keyed['X-Web-Client-IP']).toBe('203.0.113.7');
  });

  it.each([429, 500, 502, 503])('keeps the cookie when the API answers %i', async (status) => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status })));

    const res = await POST(requestWith(`qb_refresh_token=${RT1}`));

    expect(res.status).toBe(status);
    expect(res.headers.get('set-cookie')).toBeNull();
  });

  it('keeps the cookie when the API cannot be reached', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('down')));

    const res = await POST(requestWith(`qb_refresh_token=${RT1}`));

    expect(res.status).toBe(502);
    expect(res.headers.get('set-cookie')).toBeNull();
  });

  it('wipes the cookie on a definitive 401', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ success: false }, { status: 401 })));

    const res = await POST(requestWith(`qb_refresh_token=${RT1}`));

    expect(res.status).toBe(401);
    expect(res.headers.get('set-cookie')).toContain('Max-Age=0');
  });
});
