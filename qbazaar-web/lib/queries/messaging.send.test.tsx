import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/messaging')>()),
  sendMessage: vi.fn(),
}));

import { sendMessage } from '@/lib/api/messaging';
import { useFailedMessagesStore } from '@/store/failed-messages';

import { useSendMessageMutation } from './messaging';

function wrapper({ children }: { children: ReactNode }) {
  const client = new QueryClient({ defaultOptions: { mutations: { retry: false } } });
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

const vars = { conversationId: 'c1', body: 'Is it still available?', idempotencyKey: 'send-key-0000000000001' };

beforeEach(() => {
  vi.clearAllMocks();
  useFailedMessagesStore.setState({ items: [] });
});

describe('sending a chat message', () => {
  it('sends the key of the message to the server', async () => {
    vi.mocked(sendMessage).mockResolvedValue({ id: 'm1', conversation_id: 'c1' } as never);
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(() => result.current.mutateAsync(vars));

    expect(sendMessage).toHaveBeenCalledWith('c1', 'Is it still available?', undefined, 'send-key-0000000000001');
  });

  it('keeps a message that failed to send, with its key, so it can be retried', async () => {
    vi.mocked(sendMessage).mockRejectedValue(new Error('network down'));
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items).toEqual([
      expect.objectContaining({ conversationId: 'c1', body: 'Is it still available?', idempotencyKey: 'send-key-0000000000001' }),
    ]);
  });

  it('sends the retry with the same key and keeps one failed entry when it fails again', async () => {
    vi.mocked(sendMessage).mockRejectedValue(new Error('network down'));
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    for (let attempt = 0; attempt < 2; attempt += 1) {
      await act(async () => {
        await result.current.mutateAsync(vars).catch(() => undefined);
      });
    }

    const keys = vi.mocked(sendMessage).mock.calls.map((call) => call[3]);
    expect(keys).toEqual(['send-key-0000000000001', 'send-key-0000000000001']);
    await waitFor(() => expect(useFailedMessagesStore.getState().items).toHaveLength(1));
  });
});
