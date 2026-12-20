/**
 * POST /api/auth/refresh
 *
 * Reads the HTTP-only refresh-token cookie, calls the upstream
 * `POST /api/v1/auth/refresh` on Laravel (or Prism in dev), rotates the cookie
 * with the new refresh token, and returns ONLY the new access token to the
 * client. The refresh token itself never crosses the JS boundary.
 * Responds 204 when the visitor has no refresh cookie.
 *
 * Only the site's own pages may call it, and a cookie that is not shaped like
 * a refresh token is dropped without reaching the API. The upstream call
 * carries the visitor's browser and address (auth-route-guards), so the
 * API's per-IP limit and the sessions list see the visitor, not this server.
 */
import { NextResponse, type NextRequest } from 'next/server';
import { isTerminalRefreshBody } from '@/lib/api/refresh-errors';
import { forwardedClientHeaders, isRefreshTokenShape, isSameOriginRequest } from '@/lib/api/auth-route-guards';
import {
  DEVICE_COOKIE_NAME,
  REFRESH_COOKIE_NAME,
  deviceCookieOptions,
  getUpstreamApiUrl,
  isSessionOnly,
  newDeviceId,
  readDeviceId,
  readRefreshCookie,
  refreshCookieOptions,
} from '@/lib/api/refresh-cookie';

interface UpstreamAuthResponse {
  success: true;
  data: {
    user: unknown;
    tokens: {
      access_token: string;
      refresh_token: string;
      token_type: 'Bearer';
      expires_in: number;
    };
  };
}

// Shorter than the browser's own limit for the same call, so the route answers first.
const UPSTREAM_TIMEOUT_MS = 8000;

export async function POST(req: NextRequest): Promise<NextResponse> {
  if (!isSameOriginRequest(req)) {
    return errorResponse(403, 'FORBIDDEN', 'errors.forbidden', 'Cross-site request refused');
  }

  const refreshToken = readRefreshCookie(req);
  if (!refreshToken) {
    // Anonymous visitor: nothing to restore. 204 (not 401) keeps the
    // browser console clean on every first page load.
    return new NextResponse(null, { status: 204 });
  }

  if (!isRefreshTokenShape(refreshToken)) {
    const res = errorResponse(401, 'AUTH_010', 'errors.auth.token_invalid', 'Malformed refresh token');
    res.cookies.set(REFRESH_COOKIE_NAME, '', refreshCookieOptions(0));
    return res;
  }

  // Without the cookie none is sent (and none invented): two overlapping first
  // requests must both use the fallback fingerprint, which is the same for both.
  const deviceId = readDeviceId(req);
  const upstream = await fetch(`${getUpstreamApiUrl()}/api/v1/auth/refresh`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...forwardedClientHeaders(req),
      ...(deviceId ? { 'X-Device-Id': deviceId } : {}),
    },
    body: JSON.stringify({ refresh_token: refreshToken }),
    cache: 'no-store',
    // Given up on, it counts as a passing problem: the client tries again.
    signal: AbortSignal.timeout(UPSTREAM_TIMEOUT_MS),
  }).catch(() => null);

  if (!upstream || !upstream.ok) {
    const body = upstream
      ? await upstream.json().catch(() => null)
      : {
          success: false,
          error: {
            code: 'NETWORK_ERROR',
            message_key: 'errors.network',
            message: 'Upstream unreachable',
            details: null,
          },
        };
    const status = upstream?.status ?? 502;
    const res = NextResponse.json(body, { status });
    // Wipe the cookie on a hard failure so the client doesn't keep retrying.
    if (status === 401 || isTerminalRefreshBody(body)) {
      res.cookies.set(REFRESH_COOKIE_NAME, '', { ...refreshCookieOptions(0) });
    }
    return res;
  }

  // A body that times out mid-read is a passing problem like the rest: 502, cookie untouched.
  const json = (await upstream.json().catch(() => null)) as UpstreamAuthResponse | null;
  const tokens = json?.data?.tokens;
  if (!tokens?.access_token || !tokens.refresh_token) {
    return errorResponse(502, 'AUTH_010', 'errors.auth.token_invalid', 'Malformed refresh response');
  }

  const res = NextResponse.json({
    success: true,
    data: {
      token: {
        access_token: tokens.access_token,
        token_type: tokens.token_type,
        expires_in: tokens.expires_in,
      },
    },
  });

  res.cookies.set(
    REFRESH_COOKIE_NAME,
    tokens.refresh_token,
    refreshCookieOptions(isSessionOnly(req) ? 'session' : undefined),
  );
  // Next to the refresh cookie, in the same response, so they travel together.
  if (!deviceId) res.cookies.set(DEVICE_COOKIE_NAME, newDeviceId(), deviceCookieOptions());
  return res;
}

function errorResponse(status: number, code: string, messageKey: string, message: string): NextResponse {
  return NextResponse.json(
    { success: false, error: { code, message_key: messageKey, message, details: null } },
    { status },
  );
}
