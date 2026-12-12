import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/messaging')>()),
  sendMessage: vi.fn(),
}));

import { sendMessage } from '@/lib/api/messaging';
import { ApiClientError } from '@/lib/api/auth';
import { useAuthStore } from '@/store/auth';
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
  useAuthStore.setState({ user: { id: 'u1', full_name: 'Me' } as never, accessToken: 'token' });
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

  function refusal(status: number, code: string): ApiClientError {
    return new ApiClientError({ status, code, messageKey: `errors.${code}`, message: 'refused' });
  }

  it.each([
    ['a chat between users who blocked each other', 403, 'MSG_001'],
    ['a chat the seller does not take', 403, 'MSG_008'],
  ])('keeps the refusal code of %s and no Retry', async (_name, status, code) => {
    vi.mocked(sendMessage).mockRejectedValue(refusal(status, code));
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items[0]).toMatchObject({ refusedCode: code });
  });

  it('keeps the first validation message of a 422 for the bubble', async () => {
    vi.mocked(sendMessage).mockRejectedValue(
      new ApiClientError({
        status: 422,
        code: 'VALIDATION_FAILED',
        messageKey: 'errors.VALIDATION_FAILED',
        message: 'invalid',
        details: { body: ['The message is too long.'] },
      }),
    );
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items[0]).toMatchObject({
      refusedCode: 'invalid',
      refusedDetail: 'The message is too long.',
    });
  });

  it('does not treat a 401 as a permanent refusal', async () => {
    vi.mocked(sendMessage).mockRejectedValue(refusal(401, 'AUTH_001'));
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items[0].refusedCode).toBeUndefined();
  });

  it('leaves the store empty when the session ended during the send (401, refresh failed, clearAuth)', async () => {
    vi.mocked(sendMessage).mockImplementation(async () => {
      useAuthStore.getState().clearAuth();
      throw refusal(401, 'AUTH_001');
    });
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items).toEqual([]);
  });

  it.each([
    ['timed out', 408],
    ['too many requests', 429],
    ['a server fault', 500],
  ])('still offers Retry when the answer was %s', async (_name, status) => {
    vi.mocked(sendMessage).mockRejectedValue(refusal(status, 'WHATEVER'));
    const { result } = renderHook(() => useSendMessageMutation(), { wrapper });

    await act(async () => {
      await result.current.mutateAsync(vars).catch(() => undefined);
    });

    expect(useFailedMessagesStore.getState().items[0].refusedCode).toBeUndefined();
  });
});
