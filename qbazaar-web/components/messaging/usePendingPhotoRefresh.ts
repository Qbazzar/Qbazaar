import { useEffect } from 'react';
import type { Message } from '@/lib/api/types';
import { isPhotoReady } from './ChatPhoto';

const BACKOFF_MS = [1000, 2000, 4000, 8000];
const STEADY_MS = 15000;
const GIVE_UP_MS = 120000;

export function nextDelay(attempt: number): number {
  return BACKOFF_MS[attempt] ?? STEADY_MS;
}

/** Stable text naming the photos still being prepared; it changes when a new one joins or one finishes. */
export function pendingPhotoKey(messages: readonly Message[]): string {
  return messages
    .filter((m) => m.type === 'image' && m.media && !isPhotoReady(m.media))
    .map((m) => m.id)
    .join(',');
}

/**
 * One timer for the whole thread. While `pendingKey` names photos not ready
 * it calls `refresh` with a growing pause, gives up after two minutes, and
 * waits while the tab is hidden. A new key starts the backoff over.
 */
export function usePendingPhotoRefresh(pendingKey: string, refresh: () => Promise<unknown>): void {
  useEffect(() => {
    if (pendingKey === '') return;
    const startedAt = Date.now();
    let attempt = 0;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let stopped = false;

    const schedule = () => {
      if (stopped || timer !== null || document.hidden) return;
      if (Date.now() - startedAt >= GIVE_UP_MS) return;
      timer = setTimeout(async () => {
        timer = null;
        try {
          await refresh();
        } catch {
          // The next round tries again.
        }
        attempt += 1;
        schedule();
      }, nextDelay(attempt));
    };
    const onVisibility = () => schedule();

    document.addEventListener('visibilitychange', onVisibility);
    schedule();
    return () => {
      stopped = true;
      if (timer !== null) clearTimeout(timer);
      document.removeEventListener('visibilitychange', onVisibility);
    };
  }, [pendingKey, refresh]);
}
