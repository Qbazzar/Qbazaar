import { QueryClient, type InfiniteData } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/messaging', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/messaging')>()),
  getMessages: vi.fn(),
}));

import { getMessages, type GetMessagesResponse } from '@/lib/api/messaging';
import type { Message } from '@/lib/api/types';

import { messagingKeys, refreshPhotoLinks } from './messaging';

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
