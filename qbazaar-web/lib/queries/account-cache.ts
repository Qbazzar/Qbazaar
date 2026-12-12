import type { QueryClient } from '@tanstack/react-query';

import { useAuthStore } from '@/store/auth';

/**
 * Cached answers belong to the account that asked: after a sign-out or a switch to another account
 * in the same tab they must not show up for the next person. A first sign-in (guest to user) keeps
 * the cache, since nothing in it came from an account. Returns the unsubscribe function.
 */
export function clearCacheWhenAccountEnds(queryClient: QueryClient): () => void {
  return useAuthStore.subscribe((state, previous) => {
    const previousId = previous.user?.id ?? null;
    if (previousId !== null && previousId !== (state.user?.id ?? null)) queryClient.clear();
  });
}
