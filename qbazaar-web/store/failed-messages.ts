/**
 * Chat messages that could not be sent, kept apart from the fetched thread so
 * a refetch cannot make them vanish. Each one keeps the idempotency key of its
 * first attempt: retrying with it cannot send the message twice, even when the
 * first request did reach the server and only its answer was lost.
 */
import { create } from 'zustand';

import type { MessageType } from '@/lib/api/types';

export interface FailedMessage {
  id: string;
  conversationId: string;
  body: string;
  type: MessageType;
  idempotencyKey: string;
  failedAt: string;
  /** Set when the server refused the message for good: why, in words, and no Retry. */
  refusedReason?: string;
}

interface FailedMessagesState {
  items: FailedMessage[];
  add: (message: Omit<FailedMessage, 'id' | 'failedAt'>) => void;
  remove: (id: string) => void;
  clear: () => void;
}

export const useFailedMessagesStore = create<FailedMessagesState>((set) => ({
  items: [],
  add: (message) =>
    set((state) => {
      // A retry that fails again keeps one entry, not one per attempt.
      const others = state.items.filter((item) => item.idempotencyKey !== message.idempotencyKey);
      const entry = { ...message, id: `failed-${message.idempotencyKey}`, failedAt: new Date().toISOString() };
      return { items: [...others, entry] };
    }),
  remove: (id) => set((state) => ({ items: state.items.filter((item) => item.id !== id) })),
  clear: () => set({ items: [] }),
}));
