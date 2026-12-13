/**
 * Session cookie management for the refresh token.
 *
 *   POST   /api/auth/session  { refresh_token, remember? }   → set the HTTP-only cookie
 *          (`remember: false` makes it a browser-session cookie)
 *          and, when the browser has none yet, the device-id cookie beside it
 *   DELETE /api/auth/session                       → clear the cookie
 *
 * Called by `lib/api/auth.ts` right after a successful register/login (POST)
 * and after a logout (DELETE). The refresh token itself is sourced from the
 * direct call to the upstream auth endpoint, which is why the client briefly
 * holds it before handing it over — that one-shot is unavoidable. From that
 * moment on, no JS code ever touches the refresh token again.
 *
 * Both verbs answer only the site's own pages (403 otherwise), and POST takes
 * only a JSON body (415) holding a token shaped like a refresh token (400), so
 * another site cannot plant its own session cookie or end the visitor's.
 */
import { NextResponse, type NextRequest } from 'next/server';
import { hasJsonBody, isRefreshTokenShape, isSameOriginRequest } from '@/lib/api/auth-route-guards';
import {
  DEVICE_COOKIE_NAME,
  REFRESH_COOKIE_NAME,
  SESSION_ONLY_COOKIE_NAME,
  deviceCookieOptions,
  newDeviceId,
  readDeviceId,
  refreshCookieOptions,
} from '@/lib/api/refresh-cookie';

export async function POST(req: NextRequest): Promise<NextResponse> {
  if (!isSameOriginRequest(req)) {
    return NextResponse.json({ success: false }, { status: 403 });
  }
  if (!hasJsonBody(req)) {
    return NextResponse.json({ success: false }, { status: 415 });
  }

  let body: { refresh_token?: unknown; remember?: unknown } | null = null;
  try {
    body = await req.json();
  } catch {
    return NextResponse.json({ success: false }, { status: 400 });
  }
  const refreshToken = body?.refresh_token;
  if (!isRefreshTokenShape(refreshToken)) {
    return NextResponse.json({ success: false }, { status: 400 });
  }
  const sessionOnly = body?.remember === false;
  const res = NextResponse.json({ success: true, data: { saved: true } });
  res.cookies.set(REFRESH_COOKIE_NAME, refreshToken, refreshCookieOptions(sessionOnly ? 'session' : undefined));
  res.cookies.set(SESSION_ONLY_COOKIE_NAME, sessionOnly ? '1' : '', refreshCookieOptions(sessionOnly ? 'session' : 0));
  if (!readDeviceId(req)) res.cookies.set(DEVICE_COOKIE_NAME, newDeviceId(), deviceCookieOptions());
  return res;
}

export async function DELETE(req: NextRequest): Promise<NextResponse> {
  if (!isSameOriginRequest(req)) {
    return NextResponse.json({ success: false }, { status: 403 });
  }

  const res = NextResponse.json({ success: true, data: { cleared: true } });
  res.cookies.set(REFRESH_COOKIE_NAME, '', refreshCookieOptions(0));
  res.cookies.set(SESSION_ONLY_COOKIE_NAME, '', refreshCookieOptions(0));
  return res;
}
