import 'server-only';

import { notFound } from 'next/navigation';

import { parsePaymentsFlag } from '@/lib/features';
import { fetchApiData } from '@/lib/seo';
import { NO_SOCIAL_SIGN_IN, parseSocialSignInFlags, type SocialSignInFlags } from '@/lib/social-sign-in';
import { TURNSTILE_SITE_KEY, parseTurnstileSiteKey } from '@/lib/turnstile';

/** The switch changes rarely; a minute keeps the layout off the API on every request. */
const REVALIDATE_SECONDS = 60;
/** Every page waits for this answer, so a slow API must cost a second, not the default five. */
const TIMEOUT_MS = 1000;
/** After a failed answer the next renders do not ask again for this long, so an outage does not slow every page. */
const FAILURE_MEMORY_MS = 5000;

let failedAt = 0;

/** Whether payments are on. An unreachable or older API answers false. */
export async function getPaymentsEnabled(): Promise<boolean> {
  if (Date.now() - failedAt < FAILURE_MEMORY_MS) return false;
  const data = await fetchApiData<unknown>('/api/v1/settings/public', REVALIDATE_SECONDS, { timeoutMs: TIMEOUT_MS });
  if (data === null) failedAt = Date.now();
  return parsePaymentsFlag(data);
}

/** For the pages that exist only while payments are on: anything else gets the normal 404 page. */
export async function notFoundUnlessPayments(): Promise<void> {
  if (!(await getPaymentsEnabled())) notFound();
}

/**
 * The Turnstile site key the forms render with. It comes from the admin panel
 * through the same cached public settings, so saving it there needs no rebuild;
 * the build-time key only covers an API that cannot be reached.
 */
export async function getTurnstileSiteKey(): Promise<string> {
  if (Date.now() - failedAt < FAILURE_MEMORY_MS) return TURNSTILE_SITE_KEY;
  const data = await fetchApiData<unknown>('/api/v1/settings/public', REVALIDATE_SECONDS, { timeoutMs: TIMEOUT_MS });
  if (data === null) failedAt = Date.now();
  return parseTurnstileSiteKey(data, TURNSTILE_SITE_KEY);
}

/**
 * Which social sign-in buttons the login card shows. Each one needs its provider
 * configured in the API; an unreachable or older API answers "none".
 */
export async function getSocialSignInFlags(): Promise<SocialSignInFlags> {
  if (Date.now() - failedAt < FAILURE_MEMORY_MS) return NO_SOCIAL_SIGN_IN;
  const data = await fetchApiData<unknown>('/api/v1/settings/public', REVALIDATE_SECONDS, { timeoutMs: TIMEOUT_MS });
  if (data === null) failedAt = Date.now();
  return parseSocialSignInFlags(data);
}
