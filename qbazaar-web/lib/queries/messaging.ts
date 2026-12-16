/**
 * TanStack Query hooks for the messaging domain.
 *
 * Caching strategy:
 * - Conversations list: staleTime 30s; the WebSocket pushes invalidations
 *   when a new message arrives, so polling isn't needed.
 * - Single conversation: staleTime 30s — only fetched when the right pane
 *   opens.
 * - Messages: infinite query keyed by conversation id, paginated backwards
 *   via a `before` cursor (the oldest message's `created_at`).
 * - Unread count: 60s polling fallback so the badge still updates when the
 *   socket isn't connected.
 *
 * Mutations:
 * - `useStartConversationMutation` invalidates the list (a new row may have
 *   appeared) and seeds the conversation cache with the returned envelope.
 * - `useSendMessageMutation` is optimistic: it inserts a temporary message
 *   into the infinite cache and rolls back on error. On success the temp
 *   row is replaced with the real one so the timestamp/id reconcile.
 * - `useMarkReadMutation` invalidates the unread count + list previews.
 */
import { useEffect } from 'react';
import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type UseInfiniteQueryResult,
  type UseMutationResult,
  type UseQueryResult,
} from '@tanstack/react-query';
import {
  getConversation,
  getMessages,
  getUnreadCount,
  hideConversations,
  listConversations,
  markRead,
  sendImageMessage,
  sendMessage,
  startConversation,
  type GetMessagesResponse,
  type ListConversationsParams,
} from '@/lib/api/messaging';
import type { ApiClientError } from '@/lib/api/auth';
import type {
  Conversation,
  ConversationListItem,
  Message,
  MessageType,
  PaginatedResponse,
  UnreadCountResponse,
} from '@/lib/api/types';
import { isPhoneNotVerifiedError } from '@/lib/auth/phone-gate';
import { useAuthStore } from '@/store/auth';
import { useFailedMessagesStore, type FailedMessage } from '@/store/failed-messages';
import { useMessagingStore } from '@/store/messaging';

const SECOND = 1000;

const MESSAGES_PAGE_SIZE = 50;

export const messagingKeys = {
  all: ['messaging'] as const,
  lists: () => [...messagingKeys.all, 'list'] as const,
  list: (params: ListConversationsParams) =>
    [...messagingKeys.lists(), params] as const,
  details: () => [...messagingKeys.all, 'detail'] as const,
  detail: (id: string) => [...messagingKeys.details(), id] as const,
  messages: (conversationId: string) =>
    [...messagingKeys.all, 'messages', conversationId] as const,
  unread: () => [...messagingKeys.all, 'unread'] as const,
};

// ── Queries ────────────────────────────────────────────────────────────────

export function useConversationsQuery(
  params: ListConversationsParams = {},
): UseQueryResult<PaginatedResponse<ConversationListItem>, ApiClientError> {
  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));
  return useQuery({
    queryKey: messagingKeys.list(params),
    queryFn: () => listConversations(params),
    enabled: isAuthenticated,
    staleTime: 30 * SECOND,
    placeholderData: (prev) => prev,
  });
}

export function useConversationQuery(
  id: string | null | undefined,
): UseQueryResult<Conversation, ApiClientError> {
  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));
  return useQuery({
    queryKey: messagingKeys.detail(id ?? ''),
    queryFn: () => getConversation(id as string),
    enabled: isAuthenticated && Boolean(id),
    staleTime: 30 * SECOND,
  });
}

export function useMessagesQuery(
  conversationId: string | null | undefined,
): UseInfiniteQueryResult<InfiniteData<GetMessagesResponse>, ApiClientError> {
  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));

  return useInfiniteQuery<
    GetMessagesResponse,
    ApiClientError,
    InfiniteData<GetMessagesResponse>,
    readonly unknown[],
    string | undefined
  >({
    queryKey: messagingKeys.messages(conversationId ?? ''),
    queryFn: ({ pageParam }) =>
      getMessages(conversationId as string, {
        before: pageParam,
        limit: MESSAGES_PAGE_SIZE,
      }),
    enabled: isAuthenticated && Boolean(conversationId),
    initialPageParam: undefined,
    getNextPageParam: (lastPage) => {
      if (!lastPage.meta.has_more) return undefined;
      const oldest = lastPage.data[lastPage.data.length - 1];
      return oldest?.created_at;
    },
    staleTime: 10 * SECOND,
  });
}

export function useUnreadCountQuery(): UseQueryResult<
  UnreadCountResponse,
  ApiClientError
> {
  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));
  const setUnreadCount = useMessagingStore((s) => s.setUnreadCount);

  const result = useQuery<UnreadCountResponse, ApiClientError>({
    queryKey: messagingKeys.unread(),
    queryFn: getUnreadCount,
    enabled: isAuthenticated,
    staleTime: 30 * SECOND,
    // Polling is a fallback for when Reverb/WebSocket isn't connected.
    refetchInterval: 60 * SECOND,
    refetchIntervalInBackground: false,
  });

  // Mirror the server-side total into the Zustand store so cheap badge
  // consumers can read it without subscribing to the query cache.
  useEffect(() => {
    if (typeof result.data?.total === 'number') {
      setUnreadCount(result.data.total);
    }
  }, [result.data, setUnreadCount]);

  return result;
}

// ── Mutations ──────────────────────────────────────────────────────────────

export function useStartConversationMutation(): UseMutationResult<
  Conversation,
  ApiClientError,
  string
> {
  const qc = useQueryClient();
  return useMutation<Conversation, ApiClientError, string>({
    mutationFn: (adId) => startConversation(adId),
    onSuccess: (conversation) => {
      qc.setQueryData(messagingKeys.detail(conversation.id), conversation);
      qc.invalidateQueries({ queryKey: messagingKeys.lists() });
    },
  });
}

interface SendContext {
  tempId: string;
  conversationId: string;
}

interface SendVars {
  conversationId: string;
  body: string;
  type?: MessageType;
  /** One per message, reused when the same message is sent again after a failure. */
  idempotencyKey: string;
}

/**
 * A 4xx answer other than "not signed in", "timed out" or "too many requests" will not change on a
 * second try (a blocked pair, a chat the seller closed), so the message keeps the refusal and gets no
 * Retry. A 401 is excluded: the token refresh may still succeed, or the session has ended.
 */
function refusalOf(err: unknown): Pick<FailedMessage, 'refusedCode' | 'refusedDetail'> {
  const { status, code, details, message } = (err ?? {}) as {
    status?: unknown;
    code?: unknown;
    details?: Record<string, string[]> | null;
    message?: unknown;
  };
  const permanent =
    typeof status === 'number' && status >= 400 && status < 500 && ![401, 408, 429].includes(status);
  if (!permanent) return {};
  if (status !== 422) return { refusedCode: String(code) };
  const fieldMessage = Object.values(details ?? {}).flat()[0];
  const detail = fieldMessage ?? (typeof message === 'string' ? message : '');
  return { refusedCode: 'invalid', refusedDetail: detail.trim() || undefined };
}

/**
 * Optimistically appends a temporary message into the infinite cache so the
 * UI feels instant. On success the real server payload replaces the temp
 * row; on error we roll back to the previous snapshot.
 */
export function useSendMessageMutation(): UseMutationResult<
  Message,
  ApiClientError,
  SendVars,
  SendContext
> {
  const qc = useQueryClient();
  const currentUser = useAuthStore((s) => s.user);

  return useMutation<Message, ApiClientError, SendVars, SendContext>({
    mutationFn: ({ conversationId, body, type, idempotencyKey }) =>
      sendMessage(conversationId, body, type, idempotencyKey),
    onMutate: async ({ conversationId, body, type = 'text' }) => {
      const queryKey = messagingKeys.messages(conversationId);
      await qc.cancelQueries({ queryKey });
      const tempId = `temp-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
      const tempMessage: Message = {
        id: tempId,
        conversation_id: conversationId,
        sender_id: currentUser?.id ?? '',
        body,
        type,
        read_at: null,
        created_at: new Date().toISOString(),
        sender: {
          id: currentUser?.id ?? '',
          full_name: currentUser?.full_name ?? '',
          avatar_thumb_url: currentUser?.avatar_thumb_url ?? null,
        },
      };

      qc.setQueryData<InfiniteData<GetMessagesResponse>>(queryKey, (prev) => {
        if (!prev) {
          return {
            pages: [{ data: [tempMessage], meta: { has_more: false } }],
            pageParams: [undefined],
          };
        }
        // The first page is the newest batch; prepend the temp message so
        // it appears at the bottom of the chat (we reverse for display).
        const pages = [...prev.pages];
        pages[0] = {
          ...pages[0],
          data: [tempMessage, ...pages[0].data],
        };
        return { ...prev, pages };
      });

      return { tempId, conversationId };
    },
    onError: (err, vars, context) => {
      // A message the server refused for the phone gate is not lost: the composer keeps the draft.
      // After a failed token refresh the session is gone (clearAuth emptied the store): keep it empty.
      const signedIn = useAuthStore.getState().user !== null;
      if (signedIn && !isPhoneNotVerifiedError(err)) {
        useFailedMessagesStore.getState().add({
          conversationId: vars.conversationId,
          body: vars.body,
          type: vars.type ?? 'text',
          idempotencyKey: vars.idempotencyKey,
          ...refusalOf(err),
        });
      }
      if (!context) return;
      const queryKey = messagingKeys.messages(context.conversationId);
      qc.setQueryData<InfiniteData<GetMessagesResponse>>(queryKey, (prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          pages: prev.pages.map((p) => ({
            ...p,
            data: p.data.filter((m) => m.id !== context.tempId),
          })),
        };
      });
    },
    onSuccess: (realMessage, _vars, context) => {
      if (!context) return;
      const queryKey = messagingKeys.messages(context.conversationId);
      qc.setQueryData<InfiniteData<GetMessagesResponse>>(queryKey, (prev) => {
        if (!prev) return prev;
        return {
          ...prev,
          pages: prev.pages.map((p) => ({
            ...p,
            // The socket echo may have delivered the real message already (a replayed retry): keep one copy.
            data: prev.pages.some((page) => page.data.some((m) => m.id === realMessage.id))
              ? p.data.filter((m) => m.id !== context.tempId)
              : p.data.map((m) => (m.id === context.tempId ? realMessage : m)),
          })),
        };
      });
      // Refresh list previews + unread counts.
      qc.invalidateQueries({ queryKey: messagingKeys.lists() });
    },
  });
}

export function useMarkReadMutation(): UseMutationResult<
  { marked: number },
  ApiClientError,
  string
> {
  const qc = useQueryClient();
  return useMutation<{ marked: number }, ApiClientError, string>({
    mutationFn: (conversationId) => markRead(conversationId),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: messagingKeys.unread() });
      qc.invalidateQueries({ queryKey: messagingKeys.lists() });
    },
  });
}

/**
 * Helper used by Echo callbacks to append an incoming real-time message
 * into the infinite cache. Idempotent: a message with the same id is left
 * untouched so we don't duplicate when both the WebSocket push AND the
 * optimistic mutation try to write the same row.
 */
export function appendIncomingMessageToCache(
  qc: ReturnType<typeof useQueryClient>,
  message: Message,
): void {
  const queryKey = messagingKeys.messages(message.conversation_id);
  qc.setQueryData<InfiniteData<GetMessagesResponse>>(queryKey, (prev) => {
    if (!prev) return prev;
    // If we already have it (either from optimistic send or a duplicate
    // push), skip the insert.
    const exists = prev.pages.some((p) =>
      p.data.some((m) => m.id === message.id),
    );
    if (exists) return prev;
    const pages = [...prev.pages];
    pages[0] = {
      ...pages[0],
      data: [message, ...pages[0].data],
    };
    return { ...prev, pages };
  });
  // A system line arrives worded in the recipient's saved language, which may not be the page's.
  if (message.message_key) qc.invalidateQueries({ queryKey });
}

/**
 * Fetches the newest page again and swaps in the fresh `media` of messages we
 * already hold. Nothing else is replaced, so optimistic rows and older pages
 * stay as they are; a photo's signed link and `is_ready` are all that move.
 */
export async function refreshPhotoLinks(
  qc: ReturnType<typeof useQueryClient>,
  conversationId: string,
): Promise<void> {
  const latest = await getMessages(conversationId, { limit: MESSAGES_PAGE_SIZE });
  const fresh = new Map(latest.data.flatMap((m) => (m.media ? [[m.id, m.media] as const] : [])));
  if (fresh.size === 0) return;
  qc.setQueryData<InfiniteData<GetMessagesResponse>>(messagingKeys.messages(conversationId), (prev) => {
    if (!prev) return prev;
    const pages = prev.pages.map((page) => ({
      ...page,
      data: page.data.map((m) => {
        const media = fresh.get(m.id);
        return media ? { ...m, media } : m;
      }),
    }));
    return { ...prev, pages };
  });
}

/** Hides the selected conversations, then refetches the inbox. */
export function useHideConversationsMutation(): UseMutationResult<void, ApiClientError, readonly string[]> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (ids) => hideConversations(ids),
    onSettled: () => {
      qc.invalidateQueries({ queryKey: messagingKeys.lists() });
      qc.invalidateQueries({ queryKey: messagingKeys.unread() });
    },
  });
}

/** Sends a photo to the open conversation and refetches its messages. */
export function useSendImageMessageMutation(): UseMutationResult<
  Message,
  ApiClientError,
  { conversationId: string; image: File }
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ conversationId, image }) => sendImageMessage(conversationId, image),
    onSuccess: (message) => {
      appendIncomingMessageToCache(qc, message);
      qc.invalidateQueries({ queryKey: messagingKeys.lists() });
    },
  });
}
