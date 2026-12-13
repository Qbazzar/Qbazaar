import 'server-only';

import { apiOrigin, withDeadline } from '@/lib/seo';

import type { SuccessEnvelope } from './types';

// Longer than the SEO reads' budget: those degrade to nothing, this one fails the page.
const API_TIMEOUT_MS = 10_000;

/**
 * Read of a public API record for a server component that answers 404 itself.
 * Resolves to `null` only when the API says the record does not exist; any
 * other failure, including no answer within API_TIMEOUT_MS, throws, so the
 * error boundary offers a retry instead of a false "not found". Responses
 * are cached for `revalidateSeconds`; the abort signal opts the call out of
 * Next's per-request dedupe, so callers wrap it in React `cache()`.
 */
export async function fetchPublicResource<T>(path: string, revalidateSeconds = 3600): Promise<T | null> {
  // The deadline covers the body too: a stalled stream would otherwise outlive the header timeout.
  return withDeadline(API_TIMEOUT_MS, async (signal) => {
    const res = await fetch(`${apiOrigin()}${path}`, {
      headers: { Accept: 'application/json' },
      next: { revalidate: revalidateSeconds },
      signal,
    });
    if (res.status === 404) return null;
    if (!res.ok) throw new Error(`GET ${path} failed with status ${res.status}`);

    const envelope = (await res.json()) as SuccessEnvelope<T>;
    return envelope.data ?? null;
  });
}
