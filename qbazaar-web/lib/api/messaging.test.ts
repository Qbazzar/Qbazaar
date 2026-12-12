import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/client', () => ({ api: { post: vi.fn() } }));

import { api } from '@/lib/api/client';
import { sendMessage } from '@/lib/api/messaging';

describe('sendMessage', () => {
  it('sends the idempotency key so a retried message is not delivered twice', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { success: true, data: { id: 'm1' } } } as never);

    await sendMessage('c1', 'Hello', 'text', 'key-for-this-message-0001');

    expect(api.post).toHaveBeenCalledWith(
      '/api/v1/conversations/c1/messages',
      { body: 'Hello', type: 'text' },
      { headers: { 'X-Idempotency-Key': 'key-for-this-message-0001' } },
    );
  });

  it('sends no key header when the caller has none', async () => {
    vi.mocked(api.post).mockResolvedValue({ data: { success: true, data: { id: 'm1' } } } as never);

    await sendMessage('c1', 'Hello');

    expect(api.post).toHaveBeenLastCalledWith('/api/v1/conversations/c1/messages', { body: 'Hello', type: 'text' }, {});
  });
});
