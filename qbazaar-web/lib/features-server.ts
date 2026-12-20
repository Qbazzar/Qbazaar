import 'server-only';

import { notFound } from 'next/navigation';
import { cache } from 'react';

import { parsePaymentsFlag } from '@/lib/features';
import { fetchApiData } from '@/lib/seo';
import { parseSocialSignInConfig, type SocialSignInConfig } from '@/lib/social-sign-in';
import { TURNSTILE_SITE_KEY, parseTurnstileSiteKey } from '@/lib/turnstile';

/** The switch changes rarely; a minute keeps the layout off the API on every request. */
const REVALIDATE_SECONDS = 60;
/** Every page waits for this answer, so a slow API must cost two seconds, not the default five. */
const TIMEOUT_MS = 2000;
/** After a failed answer the next renders do not ask again for this long, so an outage does not slow every page. */
const FAILURE_MEMORY_MS = 5000;

let failedAt = 0;

/**
 * The one read of the public settings behind the layout's flags. After a failed
 * answer the next renders get null without asking again, so every caller falls
 * back the same way. Wrapped in cache() because the abort signal opts fetch out of
 * Next's dedupe: one render makes one read, however many flags it asks for.
 */
const fetchPublicSettings = cache(async (): Promise<unknown> => {
  if (Date.now() - failedAt < FAILURE_MEMORY_MS) return null;
  const data = await fetchApiData<unknown>('/api/v1/settings/public', REVALIDATE_SECONDS, { timeoutMs: TIMEOUT_MS });
  if (data === null) failedAt = Date.now();
  return data;
});

/** Whether payments are on. An unreachable or older API answers false. */
export async function getPaymentsEnabled(): Promise<boolean> {
  const data = await fetchPublicSettings();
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
  const data = await fetchPublicSettings();
  return parseTurnstileSiteKey(data, TURNSTILE_SITE_KEY);
}

/**
 * Which social sign-in buttons the login card shows, with the public ids their
 * SDKs need. Each one needs its provider configured in the API; an unreachable or older API answers "none".
 */
export async function getSocialSignInConfig(): Promise<SocialSignInConfig> {
  const data = await fetchPublicSettings();
  return parseSocialSignInConfig(data);
}
