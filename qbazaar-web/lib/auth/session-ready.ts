import { useAuthStore } from '@/store/auth';

/** Longest a press waits for the session to be restored before it gives up. */
export const SESSION_WAIT_MS = 10_000;

export function isSessionKnown(): boolean {
  return useAuthStore.getState().isHydrated;
}

/** A member holds both the user and the token; read when the press runs, not when it was made. */
export function isSignedInNow(): boolean {
  const { user, accessToken } = useAuthStore.getState();
  return Boolean(user && accessToken);
}

/**
 * Calls `onSettled(true)` when the bootstrap has finished (a member, a guest
 * or a failed restore all count), or `onSettled(false)` once `timeoutMs` is up.
 * Never calls it before returning; the cancel it returns leaves nothing behind.
 */
export function onSessionSettled(onSettled: (known: boolean) => void, timeoutMs = SESSION_WAIT_MS): () => void {
  let unsubscribe = () => {};
  const finish = (known: boolean) => {
    unsubscribe();
    clearTimeout(timer);
    try {
      onSettled(known);
    } catch (error) {
      // This runs inside the bootstrap's own store update: report the error
      // as an uncaught one instead of breaking the session restore.
      setTimeout(() => {
        throw error;
      });
    }
  };
  unsubscribe = useAuthStore.subscribe((state) => {
    if (state.isHydrated) finish(true);
  });
  const timer = setTimeout(() => finish(false), timeoutMs);
  return () => {
    unsubscribe();
    clearTimeout(timer);
  };
}
