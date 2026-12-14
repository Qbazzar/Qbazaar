import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mutate } = vi.hoisted(() => ({ mutate: vi.fn() }));

vi.mock('@tanstack/react-query', () => ({ useQueryClient: () => ({}) }));
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ user: { id: 'u1', full_name: 'Sara', avatar_thumb_url: null } }) }));
vi.mock('@/lib/queries/messaging', () => ({
  useMessagesQuery: () => ({
    data: { pages: [{ data: [], meta: { has_more: false } }], pageParams: [undefined] },
    isLoading: false,
    isError: false,
    hasNextPage: false,
    isFetchingNextPage: false,
    fetchNextPage: vi.fn(),
  }),
  useSendMessageMutation: () => ({ mutate }),
  refreshPhotoLinks: vi.fn(),
}));
vi.mock('@/components/orders/DealCardForMessage', () => ({ DealCardForMessage: () => null, isDealMessage: () => false }));

import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { useFailedMessagesStore } from '@/store/failed-messages';

import { MessageList } from './MessageList';

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  useFailedMessagesStore.setState({ items: [] });
  useFailedMessagesStore.getState().add({ conversationId: 'c1', body: 'Is it still available?', type: 'text', idempotencyKey: 'send-key-0000000000001' });
});

describe('a chat message that could not be sent', () => {
  it('stays in the thread marked as not sent, with Retry and Delete', () => {
    render(<MessageList conversationId="c1" />);

    expect(screen.getByText('Is it still available?')).toBeInTheDocument();
    expect(screen.getByText(t('messaging.not_sent'))).toBeInTheDocument();
    expect(screen.getByRole('button', { name: t('messaging.retry_send') })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: t('messaging.discard_unsent') })).toBeInTheDocument();
  });

  it('shows the reason and Delete but no Retry when the server refused it for good', () => {
    useFailedMessagesStore.setState({ items: [] });
    useFailedMessagesStore.getState().add({
      conversationId: 'c1',
      body: 'Is it still available?',
      type: 'text',
      idempotencyKey: 'send-key-0000000000002',
      refusedCode: 'MSG_001',
    });
    render(<MessageList conversationId="c1" />);

    expect(screen.getByText(t('messaging.refused.MSG_001'))).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: t('messaging.retry_send') })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: t('messaging.discard_unsent') })).toBeInTheDocument();
  });

  it('is not shown in another conversation', () => {
    render(<MessageList conversationId="c2" />);

    expect(screen.queryByText('Is it still available?')).not.toBeInTheDocument();
  });

  it('is sent again with the same key when the user taps Retry', () => {
    render(<MessageList conversationId="c1" />);

    fireEvent.click(screen.getByRole('button', { name: t('messaging.retry_send') }));

    expect(mutate).toHaveBeenCalledWith({
      conversationId: 'c1',
      body: 'Is it still available?',
      type: 'text',
      idempotencyKey: 'send-key-0000000000001',
    });
    expect(useFailedMessagesStore.getState().items).toHaveLength(0);
  });

  it('is removed without sending when the user taps Delete', () => {
    render(<MessageList conversationId="c1" />);

    fireEvent.click(screen.getByRole('button', { name: t('messaging.discard_unsent') }));

    expect(mutate).not.toHaveBeenCalled();
    expect(screen.queryByText('Is it still available?')).not.toBeInTheDocument();
  });

  it('translates the refusal when it is shown, so a language switch changes it', () => {
    useFailedMessagesStore.setState({ items: [] });
    useFailedMessagesStore.getState().add({
      conversationId: 'c1', body: 'Hi', type: 'text', idempotencyKey: 'send-key-0000000000003', refusedCode: 'MSG_001',
    });
    setClientLocale('ar');
    render(<MessageList conversationId="c1" />);

    expect(screen.getByText(t('messaging.refused.MSG_001'))).toBeInTheDocument();
  });

  it('shows the server validation message of a 422, else a clear invalid text', () => {
    useFailedMessagesStore.setState({ items: [] });
    const { add } = useFailedMessagesStore.getState();
    add({ conversationId: 'c1', body: 'a', type: 'text', idempotencyKey: 'send-key-0000000000004', refusedCode: 'invalid', refusedDetail: 'The message is too long.' });
    add({ conversationId: 'c1', body: 'b', type: 'text', idempotencyKey: 'send-key-0000000000005', refusedCode: 'invalid' });
    render(<MessageList conversationId="c1" />);

    expect(screen.getByText('The message is too long.')).toBeInTheDocument();
    expect(screen.getByText(t('messaging.refused.invalid'))).toBeInTheDocument();
  });
});
