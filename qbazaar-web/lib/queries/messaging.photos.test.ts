import { QueryClient, type InfiniteData } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/messaging')>()),
  getMessages: vi.fn(),
}));

import { getMessages, type GetMessagesResponse } from '@/lib/api/messaging';
import type { Message } from '@/lib/api/types';

import { appendIncomingMessageToCache, messagingKeys, refreshPhotoLinks } from './messaging';

const photo = (id: string, url: string, isReady: boolean) =>
  ({ id, type: 'image', body: id, media: { id, url, original_url: null, is_ready: isReady, mime_type: 'image/jpeg', size_bytes: 1 } }) as Message;

beforeEach(() => vi.clearAllMocks());

describe('refreshPhotoLinks', () => {
  it('replaces only the media of messages we already hold', async () => {
    const qc = new QueryClient();
    const key = messagingKeys.messages('c1');
    const older = { id: 'old', type: 'text', body: 'hello' } as Message;
    qc.setQueryData<InfiniteData<GetMessagesResponse>>(key, {
      pages: [
        { data: [{ ...photo('p1', 'old-url', false), body: 'caption' }, { id: 'temp-1', type: 'text', body: 'sending' } as Message], meta: { has_more: true } },
        { data: [older], meta: { has_more: false } },
      ],
      pageParams: [undefined, 'x'],
    } as never);
    vi.mocked(getMessages).mockResolvedValue({ data: [photo('p1', 'new-url', true), photo('other', 'z', true)], meta: { has_more: false } } as never);

    await refreshPhotoLinks(qc, 'c1');

    const data = qc.getQueryData<InfiniteData<GetMessagesResponse>>(key)!;
    expect(data.pages[0].data).toHaveLength(2);
    expect(data.pages[0].data[0]).toMatchObject({ body: 'caption', media: { url: 'new-url', is_ready: true } });
    expect(data.pages[0].data[1].id).toBe('temp-1');
    expect(data.pages[1].data).toEqual([older]);
  });
});

describe('a chat line pushed live', () => {
  const held = (qc: QueryClient) =>
    qc.setQueryData(messagingKeys.messages('c1'), { pages: [{ data: [], meta: { has_more: false } }], pageParams: [undefined] } as never);

  it('is read again from the API when the server worded it itself, so it follows the page language', () => {
    const qc = new QueryClient();
    held(qc);
    const refetch = vi.spyOn(qc, 'invalidateQueries');

    appendIncomingMessageToCache(qc, { id: 'm1', conversation_id: 'c1', body: 'Buy request declined', message_key: 'chat.buy_request.rejected' } as Message);

    expect(refetch).toHaveBeenCalledWith({ queryKey: messagingKeys.messages('c1') });
  });

  it('is not read again when it is an ordinary written message', () => {
    const qc = new QueryClient();
    held(qc);
    const refetch = vi.spyOn(qc, 'invalidateQueries');

    appendIncomingMessageToCache(qc, { id: 'm2', conversation_id: 'c1', body: 'hello', message_key: null } as Message);

    expect(refetch).not.toHaveBeenCalled();
  });
});
