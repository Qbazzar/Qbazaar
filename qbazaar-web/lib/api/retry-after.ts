import type { ApiClientError } from './auth';

/** When the API names no wait, a minute: the resend cooldown of every code it sends. */
export const DEFAULT_RETRY_SECONDS = 60;

/** Seconds the API asks to wait before trying again (`details.retry_after`), else `fallback`. */
export function retryAfterSeconds(err: ApiClientError, fallback = DEFAULT_RETRY_SECONDS): number {
  const raw = (err.details as Record<string, unknown> | null | undefined)?.retry_after;
  const value = Number(Array.isArray(raw) ? raw[0] : raw);
  return Number.isFinite(value) && value > 0 ? Math.ceil(value) : fallback;
}
