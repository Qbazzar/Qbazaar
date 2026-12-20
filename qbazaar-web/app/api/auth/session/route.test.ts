// @vitest-environment node
import { NextRequest } from 'next/server';
import { describe, expect, it } from 'vitest';

import { DELETE, POST } from './route';

const TOKEN = `rt_${'0'.repeat(26)}${'a'.repeat(16)}`;
const SAME_ORIGIN = { 'sec-fetch-site': 'same-origin' };

function save(body: unknown, headers: Record<string, string> = SAME_ORIGIN, contentType = 'application/json'): Promise<Response> {
  return POST(
    new NextRequest('http://localhost/api/auth/session', {
      method: 'POST',
      headers: { 'content-type': contentType, ...headers },
      body: JSON.stringify(body),
    }),
  );
}

function clear(headers: Record<string, string> = SAME_ORIGIN): Promise<Response> {
  return DELETE(new NextRequest('http://localhost/api/auth/session', { method: 'DELETE', headers }));
}

/** The Set-Cookie line of one cookie. */
function setCookie(res: Response, name: string): string {
  return res.headers.getSetCookie().find((line) => line.startsWith(`${name}=`)) ?? '';
}

describe('/api/auth/session', () => {
  it('keeps a remembered sign-in for 30 days', async () => {
    const res = await save({ refresh_token: TOKEN, remember: true });

    expect(setCookie(res, 'qb_refresh_token')).toMatch(new RegExp(`^qb_refresh_token=${TOKEN};.*Max-Age=2592000`));
    expect(setCookie(res, 'qb_session_only')).toMatch(/Max-Age=0/);
  });

  it('ends a sign-in without "Remember me" when the browser closes', async () => {
    const res = await save({ refresh_token: TOKEN, remember: false });

    expect(setCookie(res, 'qb_refresh_token')).toMatch(new RegExp(`^qb_refresh_token=${TOKEN};`));
    expect(setCookie(res, 'qb_refresh_token')).not.toMatch(/Max-Age|Expires/);
    expect(setCookie(res, 'qb_session_only')).toMatch(/^qb_session_only=1;/);
    expect(setCookie(res, 'qb_session_only')).not.toMatch(/Max-Age|Expires/);
  });

  it('rejects a body without a token', async () => {
    expect((await save({ remember: false })).status).toBe(400);
  });

  it('rejects a value that is not shaped like a refresh token', async () => {
    const res = await save({ refresh_token: 'junk' });

    expect(res.status).toBe(400);
    expect(res.headers.getSetCookie()).toEqual([]);
  });

  it('refuses a request from another site', async () => {
    const res = await save({ refresh_token: TOKEN }, { 'sec-fetch-site': 'cross-site' });

    expect(res.status).toBe(403);
    expect(res.headers.getSetCookie()).toEqual([]);
  });

  it('refuses a body that is not sent as JSON', async () => {
    const res = await save({ refresh_token: TOKEN }, SAME_ORIGIN, 'text/plain');

    expect(res.status).toBe(415);
    expect(res.headers.getSetCookie()).toEqual([]);
  });

  it('falls back to the Origin header when the browser sends no Sec-Fetch-Site', async () => {
    const host = { host: 'qbazaar.test' };

    expect((await save({ refresh_token: TOKEN }, { ...host, origin: 'https://qbazaar.test' })).status).toBe(200);
    expect((await save({ refresh_token: TOKEN }, { ...host, origin: 'https://elsewhere.test' })).status).toBe(403);
    expect((await save({ refresh_token: TOKEN }, host)).status).toBe(403);
  });

  it('clears both cookies on sign-out', async () => {
    const res = await clear();

    expect(setCookie(res, 'qb_refresh_token')).toMatch(/Max-Age=0/);
    expect(setCookie(res, 'qb_session_only')).toMatch(/Max-Age=0/);
  });

  it('keeps the cookies when another site asks to sign out', async () => {
    const res = await clear({ 'sec-fetch-site': 'cross-site' });

    expect(res.status).toBe(403);
    expect(res.headers.getSetCookie()).toEqual([]);
  });

  it('sets the device cookie beside the refresh cookie when the browser has none', async () => {
    const res = await save({ refresh_token: TOKEN, remember: true });

    expect(setCookie(res, 'qb_did')).toMatch(/^qb_did=[A-Za-z0-9._:-]{16,128}(;|$)/i);
    expect(setCookie(res, 'qb_did')).not.toMatch(/HttpOnly/i);
  });

  it('keeps the device cookie on sign-out', async () => {
    const res = await clear();

    expect(setCookie(res, 'qb_did')).toBe('');
  });
});
