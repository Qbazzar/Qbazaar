import 'server-only';

import { cookies } from 'next/headers';
import { notFound } from 'next/navigation';

import { REFRESH_COOKIE_NAME } from '@/lib/api/refresh-cookie';
import type { ApiRecord } from '@/lib/seo';

/**
 * Answers a real 404 for a record the API says is gone, so search engines drop the page.
 *
 * The server asks the API without a session, so a 404 can also mean "only its owner may see this"
 * (a draft, an ad in review). A visitor who holds a session cookie is let through, and the client
 * island asks again as that person. Reading the cookie adds no cost: these routes already read
 * the locale cookie, so they render per request anyway.
 *
 * Returns true when the record is missing for the server but the page is still shown, so the
 * caller can keep it out of search results.
 */
export async function rejectMissing(record: ApiRecord<unknown>): Promise<boolean> {
  if (!record.missing) return false;
  if (!(await cookies()).has(REFRESH_COOKIE_NAME)) notFound();
  return true;
}
