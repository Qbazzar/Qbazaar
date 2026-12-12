/**
 * The payments master switch (owner 2026-12-12): `data.features.payments` of
 * `GET /api/v1/settings/public`. Only a literal `true` turns it on, so a missing
 * field, an error or an old API all mean OFF.
 */
export function parsePaymentsFlag(data: unknown): boolean {
  if (typeof data !== 'object' || data === null) return false;
  const features = (data as { features?: unknown }).features;
  if (typeof features !== 'object' || features === null) return false;
  return (features as { payments?: unknown }).payments === true;
}

/** Pages that exist only while payments are on: the wallet, paid promotion and its list. */
const PAYMENT_PATH = /^\/account\/(wallet(\/|$)|promotions(\/|$)|ads\/[^/]+\/promote(\/|$))/;

export function isPaymentsPath(pathname: string): boolean {
  return PAYMENT_PATH.test(pathname);
}

/**
 * Where a notification opens. With payments off a link into a hidden page falls
 * back to the ad it is about, or to nothing, so it never ends on a 404.
 */
export function notificationTarget(ctaUrl: string | null, paymentsEnabled: boolean): string | null {
  if (!ctaUrl || paymentsEnabled) return ctaUrl;
  const path = ctaUrl.split(/[?#]/)[0].replace(/^https?:\/\/[^/]+/, '');
  if (!isPaymentsPath(path)) return ctaUrl;
  const ad = /^\/account\/ads\/([^/]+)\/promote/.exec(path);
  return ad ? `/ads/${ad[1]}` : null;
}

/** Where the notifications page sends someone whose link points into a hidden page. */
export const NOTIFICATIONS_PATH = '/account/notifications';

/** Where a delivered push opens: like a notification, but never nowhere. */
export function pushTarget(ctaUrl: string | null, paymentsEnabled: boolean): string {
  return notificationTarget(ctaUrl, paymentsEnabled) ?? NOTIFICATIONS_PATH;
}

/** A same-origin path only, so the redirect page cannot be used to send anyone elsewhere. */
export function safeLocalPath(value: unknown): string {
  if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.includes('\\')) return '/';
  return value;
}
