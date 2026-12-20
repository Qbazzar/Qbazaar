import type { InternalAxiosRequestConfig } from 'axios';

/**
 * The browser's device id: a random value kept in a cookie the page can read,
 * so the sign-in calls can send it as X-Device-Id and the API recognises this
 * browser again whatever network it is on. It is not a secret of the account:
 * the API trusts a device per account, and only after an SMS code.
 *
 * It is readable (not HttpOnly) because the sign-in calls go from the browser
 * to the API directly; the refresh route reads the same cookie on the server.
 */
export const DEVICE_COOKIE_NAME = 'qb_did';

// The same shape the API accepts in X-Device-Id.
export const DEVICE_ID_PATTERN = /^[A-Za-z0-9._:-]{16,128}$/;

// Matches the API's trusted_device_days: an id that outlives the trust only lingers.
export const DEVICE_COOKIE_MAX_AGE = 60 * 60 * 24 * 180;

let expiryExtended = false;

function readCookie(): string | undefined {
  const match = document.cookie.split('; ').find((part) => part.startsWith(`${DEVICE_COOKIE_NAME}=`));
  const value = match?.slice(DEVICE_COOKIE_NAME.length + 1);
  return value && DEVICE_ID_PATTERN.test(value) ? value : undefined;
}

function writeCookie(id: string): void {
  const secure = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie = `${DEVICE_COOKIE_NAME}=${id}; Max-Age=${DEVICE_COOKIE_MAX_AGE}; Path=/; SameSite=Lax${secure}`;
}

/**
 * This browser's device id, made on first use. Undefined when it cannot be
 * kept (cookies blocked): sending a new id every time would only make every
 * sign-in look like a new device, so the API's own fallback is used instead.
 */
export function getDeviceId(): string | undefined {
  if (typeof document === 'undefined' || typeof crypto?.randomUUID !== 'function') return undefined;
  const existing = readCookie();
  if (existing) {
    // Slides the expiry forward, once per page load, while the browser keeps signing in.
    if (!expiryExtended) {
      writeCookie(existing);
      expiryExtended = true;
    }
    return existing;
  }
  writeCookie(crypto.randomUUID());
  expiryExtended = true;
  return readCookie();
}

/** Adds X-Device-Id to the calls to the auth endpoints, where the API decides what a device is. */
export function addDeviceId(config: InternalAxiosRequestConfig): InternalAxiosRequestConfig {
  if (!config.url?.includes('/api/v1/auth/')) return config;
  const id = getDeviceId();
  if (id) config.headers.set('X-Device-Id', id);
  return config;
}
