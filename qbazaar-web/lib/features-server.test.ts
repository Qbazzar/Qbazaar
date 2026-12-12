import { beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.hoisted(() => vi.fn());
const notFound = vi.hoisted(() =>
  vi.fn(() => {
    throw new Error('NEXT_NOT_FOUND');
  }),
);
vi.mock('@/lib/seo', () => ({ fetchApiData }));
vi.mock('next/navigation', () => ({ notFound }));

import { getPaymentsEnabled, notFoundUnlessPayments } from './features-server';

beforeEach(() => vi.clearAllMocks());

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
