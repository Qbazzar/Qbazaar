import { useEffect, useState } from 'react';

// Past this the code loads even on a busy page; Safari, without requestIdleCallback, waits the same.
const IDLE_TIMEOUT_MS = 2000;

/**
 * Loads a dialog's code once the page is idle and says when it is there. The
 * code stays out of the page load, and a dialog mounted (closed) once it has
 * loaded opens on the first click as quickly as before: one first mounted by
 * that click would wait for React to reveal a suspended component.
 */
export function useLoadWhenIdle(load: () => Promise<unknown>, enabled = true): boolean {
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    if (!enabled) return;
    let active = true;
    const run = () => {
      load().then(
        () => {
          if (active) setLoaded(true);
        },
        () => undefined,
      );
    };
    if (typeof window.requestIdleCallback === 'function') {
      const handle = window.requestIdleCallback(run, { timeout: IDLE_TIMEOUT_MS });
      return () => {
        active = false;
        window.cancelIdleCallback(handle);
      };
    }
    const handle = window.setTimeout(run, IDLE_TIMEOUT_MS);
    return () => {
      active = false;
      window.clearTimeout(handle);
    };
  }, [load, enabled]);

  return loaded;
}
