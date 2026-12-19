import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.hoisted(() => vi.fn());
const notFound = vi.hoisted(() =>
  vi.fn(() => {
    throw new Error('NEXT_NOT_FOUND');
  }),
);
vi.mock('@/lib/seo', () => ({ fetchApiData }));
vi.mock('next/navigation', () => ({ notFound }));

import { getPaymentsEnabled, getSocialSignInConfig, getTurnstileSiteKey, notFoundUnlessPayments } from './features-server';

// Each test starts well after the failure memory of the one before.
let now = Date.parse('2026-12-12T10:00:00Z');
beforeEach(() => {
  vi.clearAllMocks();
  vi.useFakeTimers();
  now += 60_000;
  vi.setSystemTime(now);
});
afterEach(() => vi.useRealTimers());

describe('getPaymentsEnabled', () => {
  it('reads the public settings of the API', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: true } });

    expect(await getPaymentsEnabled()).toBe(true);
    expect(fetchApiData).toHaveBeenCalledWith('/api/v1/settings/public', expect.any(Number), expect.any(Object));
  });

  it('is off when the API answers without the field, with an error, or not at all', async () => {
    for (const answer of [{}, { features: {} }, { features: { payments: false } }, null]) {
      fetchApiData.mockResolvedValue(answer);
      expect(await getPaymentsEnabled()).toBe(false);
    }
  });
});

describe('a failed answer', () => {
  it('is remembered for a few seconds, so an outage does not slow every page', async () => {
    fetchApiData.mockResolvedValue(null);

    expect(await getPaymentsEnabled()).toBe(false);
    expect(await getPaymentsEnabled()).toBe(false);
    expect(fetchApiData).toHaveBeenCalledTimes(1);

    vi.setSystemTime(now + 6000);
    fetchApiData.mockResolvedValue({ features: { payments: true } });
    expect(await getPaymentsEnabled()).toBe(true);
    expect(fetchApiData).toHaveBeenCalledTimes(2);
  });
});

describe('notFoundUnlessPayments', () => {
  it('answers the normal 404 page while payments are off', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: false } });

    await expect(notFoundUnlessPayments()).rejects.toThrow('NEXT_NOT_FOUND');
  });

  it('lets the page render while payments are on', async () => {
    fetchApiData.mockResolvedValue({ features: { payments: true } });

    await expect(notFoundUnlessPayments()).resolves.toBeUndefined();
    expect(notFound).not.toHaveBeenCalled();
  });
});

describe('getTurnstileSiteKey', () => {
  it('reads the key from the same public settings, so the admin panel controls it', async () => {
    fetchApiData.mockResolvedValue({ antibot: { turnstile_enabled: true, turnstile_site_key: '0x4AAAA' } });

    expect(await getTurnstileSiteKey()).toBe('0x4AAAA');
    expect(fetchApiData).toHaveBeenCalledWith('/api/v1/settings/public', 60, expect.any(Object));
  });

  it('is empty while the switch is off or the API cannot be reached', async () => {
    fetchApiData.mockResolvedValue({ antibot: { turnstile_enabled: false, turnstile_site_key: '0x4AAAA' } });
    expect(await getTurnstileSiteKey()).toBe('');

    fetchApiData.mockResolvedValue(null);
    expect(await getTurnstileSiteKey()).toBe('');
  });
});

describe('getSocialSignInConfig', () => {
  it('reads data.auth of the public settings', async () => {
    fetchApiData.mockResolvedValue({
      auth: { google: true, facebook: false, apple: false },
      auth_ids: { google_client_id: 'g-web', apple_service_id: null, facebook_app_id: null },
    });

    const config = await getSocialSignInConfig();
    expect(config.flags).toEqual({ google: true, facebook: false, apple: false });
    expect(config.ids.google).toBe('g-web');
  });

  it('shows nothing when the fetch fails or the answer has no auth block', async () => {
    for (const answer of [null, {}, { auth: null }, { auth: { google: 'yes', apple: 1 } }]) {
      fetchApiData.mockResolvedValue(answer);
      expect((await getSocialSignInConfig()).flags).toEqual({ google: false, facebook: false, apple: false });
      vi.setSystemTime((now += 60_000));
    }
  });
});
