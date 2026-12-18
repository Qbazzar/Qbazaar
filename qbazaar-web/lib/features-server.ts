import 'server-only';

import { notFound } from 'next/navigation';

import { parseDemoAccounts, type DemoAccount } from '@/lib/auth/demo-accounts';
import { parsePaymentsFlag } from '@/lib/features';
import { fetchApiData } from '@/lib/seo';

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

/** The sign-in box of demo accounts. Empty while it is switched off or the API cannot be reached. */
export async function getDemoAccounts(): Promise<DemoAccount[]> {
  if (Date.now() - failedAt < FAILURE_MEMORY_MS) return [];
  const data = await fetchApiData<unknown>('/api/v1/settings/public', REVALIDATE_SECONDS, { timeoutMs: TIMEOUT_MS });
  if (data === null) failedAt = Date.now();
  return parseDemoAccounts(data);
}
