import { useEffect } from 'react';

// Past this the code loads even on a busy page; Safari, without requestIdleCallback, waits the same.
const IDLE_TIMEOUT_MS = 2000;

/**
 * Loads a dialog's code once the page is idle: it stays out of the page load,
 * yet the first opening is as quick as the later ones.
 */
export function usePrefetchWhenIdle(load: () => Promise<unknown>, enabled = true): void {
  useEffect(() => {
    if (!enabled) return;
    const run = () => void load().catch(() => undefined);
    if (typeof window.requestIdleCallback === 'function') {
      const handle = window.requestIdleCallback(run, { timeout: IDLE_TIMEOUT_MS });
      return () => window.cancelIdleCallback(handle);
    }
    const handle = window.setTimeout(run, IDLE_TIMEOUT_MS);
    return () => window.clearTimeout(handle);
  }, [load, enabled]);
}
