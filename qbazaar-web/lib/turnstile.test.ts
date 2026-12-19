import { describe, expect, it } from 'vitest';

import { ApiClientError } from '@/lib/api/auth';
import { createTokenQueue, parseTurnstileSiteKey, turnstileFailedError } from './turnstile';

describe('createTokenQueue', () => {
  it('returns a ready token immediately', async () => {
    const queue = createTokenQueue();
    queue.set('tok');
    await expect(queue.next()).resolves.toBe('tok');
  });

  it('waits for the widget when no token is ready yet', async () => {
    const queue = createTokenQueue();
    const pending = queue.next();
    queue.set('late');
    await expect(pending).resolves.toBe('late');
  });

  it('waits for a fresh token after clear (reset or expiry)', async () => {
    const queue = createTokenQueue();
    queue.set('used');
    queue.clear();

    let settled = false;
    const pending = queue.next().then((t) => {
      settled = true;
      return t;
    });
    await Promise.resolve();
    expect(settled).toBe(false);

    queue.set('fresh');
    await expect(pending).resolves.toBe('fresh');
  });

  it('rejects waiting and later callers on failure until a new token arrives', async () => {
    const queue = createTokenQueue();
    const pending = queue.next();
    const err = turnstileFailedError();

    queue.fail(err);

    await expect(pending).rejects.toBe(err);
    await expect(queue.next()).rejects.toBe(err);
    queue.set('recovered');
    await expect(queue.next()).resolves.toBe('recovered');
  });
});

describe('turnstileFailedError', () => {
  it('uses the API error code so forms share one handling path', () => {
    const err = turnstileFailedError();
    expect(err).toBeInstanceOf(ApiClientError);
    expect(err.code).toBe('TURNSTILE_001');
  });
});

describe('parseTurnstileSiteKey', () => {
  const antibot = (enabled: unknown, key: unknown) => ({ antibot: { turnstile_enabled: enabled, turnstile_site_key: key } });

  it('returns the key the admin panel saved while the switch is on', () => {
    expect(parseTurnstileSiteKey(antibot(true, ' 0x4AAAA '), 'build-key')).toBe('0x4AAAA');
  });

  it('is empty when the switch is off, even with a build-time key', () => {
    expect(parseTurnstileSiteKey(antibot(false, '0x4AAAA'), 'build-key')).toBe('');
    expect(parseTurnstileSiteKey(antibot(true, null), 'build-key')).toBe('');
  });

  it('falls back to the build-time key when the answer has no antibot block', () => {
    for (const answer of [null, {}, { antibot: null }]) {
      expect(parseTurnstileSiteKey(answer, 'build-key')).toBe('build-key');
    }
  });
});
