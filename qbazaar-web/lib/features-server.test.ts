import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.hoisted(() => vi.fn());
const notFound = vi.hoisted(() =>
  vi.fn(() => {
    throw new Error('NEXT_NOT_FOUND');
  }),
);
vi.mock('@/lib/seo', () => ({ fetchApiData }));
vi.mock('next/navigation', () => ({ notFound }));

import { getDemoAccounts, getPaymentsEnabled, notFoundUnlessPayments } from './features-server';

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

describe('getDemoAccounts', () => {
  it('lists the accounts the public settings carry and nothing when they are absent', async () => {
    fetchApiData.mockResolvedValue({
      demo_accounts: [{ role: 'buyer_1', identifier: 'b@demo.example', password: 'pw', sign_in: 'site', admin_url: null }],
    });
    expect(await getDemoAccounts()).toHaveLength(1);

    fetchApiData.mockResolvedValue({ features: { payments: false } });
    expect(await getDemoAccounts()).toEqual([]);
  });
});
