/**
 * Checks shared by the session route handlers under `app/api/auth/*`, which
 * read and write the HTTP-only refresh-token cookie.
 *
 * Next.js checks the origin of Server Actions only, not of route handlers, and
 * a SameSite=Lax cookie can still be set by the answer to a cross-site
 * top-level POST. So these handlers accept only calls the site's own pages
 * make, and only cookie values shaped like a refresh token.
 */
import { isIP } from 'node:net';
import type { NextRequest } from 'next/server';

// `rt_` + the row's ULID + random characters (RefreshTokenService on the API).
const REFRESH_TOKEN_SHAPE = /^rt_[A-Za-z0-9]{20,200}$/;

export function isRefreshTokenShape(value: unknown): value is string {
  return typeof value === 'string' && REFRESH_TOKEN_SHAPE.test(value);
}

/**
 * True for a request made by a page of this site. Browsers send
 * Sec-Fetch-Site on every request; older ones still send Origin on a POST
 * or DELETE, which then has to name this host.
 */
export function isSameOriginRequest(req: NextRequest): boolean {
  const site = req.headers.get('sec-fetch-site');
  if (site !== null) return site === 'same-origin';

  const origin = req.headers.get('origin');
  const host = req.headers.get('host');
  if (!origin || !host) return false;
  try {
    return new URL(origin).host === host;
  } catch {
    return false;
  }
}

export function hasJsonBody(req: NextRequest): boolean {
  const type = req.headers.get('content-type') ?? '';
  return type.split(';')[0].trim().toLowerCase() === 'application/json';
}

/**
 * Headers that describe the browser to the API, for a call this server makes
 * on its behalf. The visitor's address goes along only with the key both
 * apps share (QBAZAAR_WEB_PROXY_KEY): without it the API ignores the address.
 */
export function forwardedClientHeaders(req: NextRequest): Record<string, string> {
  const headers: Record<string, string> = { 'X-Client-Platform': 'web' };

  const userAgent = req.headers.get('user-agent');
  if (userAgent) headers['User-Agent'] = userAgent.slice(0, 512);

  const key = process.env.QBAZAAR_WEB_PROXY_KEY;
  const visitorIp = lastForwardedHop(req);
  if (key && visitorIp) {
    headers['X-Web-Proxy-Key'] = key;
    headers['X-Web-Client-IP'] = visitorIp;
  }

  return headers;
}

/**
 * Apache, the only thing in front of this server, appends the visitor's
 * address (Cloudflare's, resolved by mod_remoteip) as the last hop; earlier
 * hops come from the client and cannot be trusted.
 */
function lastForwardedHop(req: NextRequest): string | null {
  const hops = (req.headers.get('x-forwarded-for') ?? '').split(',');
  const last = hops[hops.length - 1].trim();
  return isIP(last) ? last : null;
}
