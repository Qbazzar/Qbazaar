import { describe, expect, it } from 'vitest';

import { ApiClientError } from './auth';
import { DEFAULT_RETRY_SECONDS, retryAfterSeconds } from './retry-after';

const refusal = (details?: unknown) =>
  new ApiClientError({ status: 429, code: 'AUTH_006', messageKey: 'x', message: 'Slow down', details: details as never });

describe('retryAfterSeconds', () => {
  it('reads the seconds the API names, rounded up', () => {
    expect(retryAfterSeconds(refusal({ retry_after: 42 }))).toBe(42);
    expect(retryAfterSeconds(refusal({ retry_after: '7.2' }))).toBe(8);
    expect(retryAfterSeconds(refusal({ retry_after: [30] }))).toBe(30);
  });

  it('falls back to a minute, or the given wait, without a usable value', () => {
    expect(DEFAULT_RETRY_SECONDS).toBe(60);
    expect(retryAfterSeconds(refusal())).toBe(60);
    expect(retryAfterSeconds(refusal({ retry_after: 0 }))).toBe(60);
    expect(retryAfterSeconds(refusal({ retry_after: 'soon' }))).toBe(60);
    expect(retryAfterSeconds(refusal(), 90)).toBe(90);
  });
});
