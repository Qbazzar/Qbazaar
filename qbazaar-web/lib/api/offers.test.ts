import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/client', () => ({ api: { post: vi.fn() } }));

import { api } from '@/lib/api/client';
import { acceptOffer, counterOffer, rejectOffer, withdrawOffer } from '@/lib/api/offers';

const KEY = { headers: { 'X-Idempotency-Key': 'key-1' } };

describe('answering an offer', () => {
  it.each([
    ['accepting', acceptOffer, 'accept'],
    ['rejecting', rejectOffer, 'reject'],
    ['withdrawing', withdrawOffer, 'withdraw'],
  ] as const)('sends the idempotency key when %s an offer, so a retried click runs once', async (_label, call, path) => {
    vi.mocked(api.post).mockResolvedValue({ data: { success: true, data: { id: 'offer-1', amount: '900.00' } } } as never);

    await call('offer-1', 'key-1');

    expect(api.post).toHaveBeenCalledWith(`/api/v1/offers/offer-1/${path}`, undefined, KEY);
  });

  it('sends the idempotency key with a counter-offer', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { success: true, data: { id: 'offer-2' } } } as never);

    await counterOffer('offer-1', { amount: 1250, note: null }, 'key-1');

    expect(api.post).toHaveBeenCalledWith('/api/v1/offers/offer-1/counter', { amount: 1250, note: null }, KEY);
  });
});
