import { type ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const echoMock = vi.hoisted(() => {
  const channel = { listen: vi.fn(), stopListening: vi.fn() };
  let reconnect: (() => void) | null = null;
  return {
    channel,
    echo: { private: vi.fn(() => channel), leave: vi.fn() },
    fire: () => reconnect?.(),
    setReconnect: (cb: () => void) => {
      reconnect = cb;
    },
  };
});

vi.mock('./client', () => ({
  getEcho: () => Promise.resolve(echoMock.echo),
  onEchoReconnect: (_echo: unknown, cb: () => void) => {
    echoMock.setReconnect(cb);
    return () => {};
  },
}));

import { messagingKeys } from '@/lib/queries/messaging';
import { useConversationChannel } from './useConversationChannel';

describe('useConversationChannel', () => {
  it('refetches the thread, the lists and the unread count after a reconnect', async () => {
    const qc = new QueryClient();
    const invalidate = vi.spyOn(qc, 'invalidateQueries');
    const wrapper = ({ children }: { children: ReactNode }) => (
      <QueryClientProvider client={qc}>{children}</QueryClientProvider>
    );

    renderHook(() => useConversationChannel('c1', { onMessage: vi.fn() }), { wrapper });
    await waitFor(() => expect(echoMock.echo.private).toHaveBeenCalledWith('conversation.c1'));
    echoMock.fire();

    const keys = invalidate.mock.calls.map(([filters]) => filters?.queryKey);
    expect(keys).toContainEqual(messagingKeys.messages('c1'));
    expect(keys).toContainEqual(messagingKeys.lists());
    expect(keys).toContainEqual(messagingKeys.unread());
  });
});
