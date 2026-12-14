/**
 * Shared helpers for the HTTP-only refresh-token cookie used by the
 * Next.js Route Handlers under `app/api/auth/*`.
 *
 * Centralising the cookie name and serialise options avoids subtle drift
 * between the routes that read it (`refresh`) and the routes that write it
 * (`session`).
 */
import type { NextRequest } from 'next/server';

export const REFRESH_COOKIE_NAME = 'qb_refresh_token';

/**
 * Set beside the refresh cookie when "Remember me" was left unticked, so the
 * rotation in `/api/auth/refresh` keeps the new token a browser-session
 * cookie too. Both cookies end when the browser closes.
 */
export const SESSION_ONLY_COOKIE_NAME = 'qb_session_only';

// 30 days, matching the contract's refresh-token lifetime.
const REFRESH_COOKIE_MAX_AGE = 60 * 60 * 24 * 30;

/** `maxAge` in seconds; `'session'` leaves it out, so the cookie lasts until the browser closes. */
export function refreshCookieOptions(maxAge: number | 'session' = REFRESH_COOKIE_MAX_AGE) {
  return {
    httpOnly: true,
    secure: process.env.NODE_ENV === 'production',
    sameSite: 'lax' as const,
    path: '/',
    ...(maxAge === 'session' ? {} : { maxAge }),
  };
}

/**
 * A random id for this browser, set beside the refresh cookie and forwarded to
 * the API on refresh only. It gives overlapping refreshes of one browser the
 * same device fingerprint even when they leave from different addresses.
 * It identifies the browser, not the account, so sign-out leaves it alone.
 */
export const DEVICE_COOKIE_NAME = 'qb_device_id';

// The same shape the API accepts in X-Device-Id.
const DEVICE_ID_PATTERN = /^[A-Za-z0-9._:-]{16,128}$/;

// Browsers cap cookie lifetime at 400 days anyway.
const DEVICE_COOKIE_MAX_AGE = 60 * 60 * 24 * 400;

export function deviceCookieOptions() {
  return refreshCookieOptions(DEVICE_COOKIE_MAX_AGE);
}

export function newDeviceId(): string {
  return crypto.randomUUID();
}

/** The browser's device id, or undefined when absent or not shaped like one. */
export function readDeviceId(req: NextRequest): string | undefined {
  const value = req.cookies.get(DEVICE_COOKIE_NAME)?.value;
  return value && DEVICE_ID_PATTERN.test(value) ? value : undefined;
}

export function readRefreshCookie(req: NextRequest): string | undefined {
  return req.cookies.get(REFRESH_COOKIE_NAME)?.value;
}

export function isSessionOnly(req: NextRequest): boolean {
  return req.cookies.has(SESSION_ONLY_COOKIE_NAME);
}

export function getUpstreamApiUrl(): string {
  // Server-side env var with a sensible fallback to the same Prism URL the
  // client is configured for.
  return (
    process.env.QBAZAAR_API_URL ??
    process.env.NEXT_PUBLIC_API_URL ??
    'http://localhost:4010'
  );
}
