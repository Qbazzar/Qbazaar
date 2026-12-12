import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/client', () => ({ api: { get: vi.fn(), post: vi.fn() } }));

import { api } from '@/lib/api/client';
import { buildOrder } from '@/lib/orders/test-fixtures';
import { confirmReceipt, getOrderHistory } from '@/lib/api/orders';

describe('order history', () => {
  it('reads the history entries from the success envelope', async () => {
    const entries = [{ id: 'h-1', subject: 'order', from_status: null, to_status: 'created', actor_role: 'system', reason: null, created_at: '2026-10-04T10:00:00Z' }];
    vi.mocked(api.get).mockResolvedValue({ data: { success: true, data: entries } } as never);

    await expect(getOrderHistory('order 1')).resolves.toEqual(entries);
    expect(api.get).toHaveBeenCalledWith('/api/v1/orders/order%201/history');
  });
});

describe('confirming receipt', () => {
  it('posts to confirm-receipt with the idempotency key and returns the updated order', async () => {
    const order = buildOrder({ status: 'completed', buyer_received_at: '2026-10-06T08:00:00Z' });
    vi.mocked(api.post).mockResolvedValue({ data: { success: true, data: order } } as never);

    await expect(confirmReceipt(order.id, 'key-1')).resolves.toEqual(order);
    expect(api.post).toHaveBeenCalledWith(`/api/v1/orders/${order.id}/confirm-receipt`, undefined, {
      headers: { 'X-Idempotency-Key': 'key-1' },
    });
  });
});
