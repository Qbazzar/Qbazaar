import type { QueryClient, QueryKey, UseQueryResult } from '@tanstack/react-query';

import { useAuthStore } from '@/store/auth';

export const GUEST_VIEWER = 'guest';

/** Who the lists are fetched for; part of their keys so one viewer never reads another's copy. */
export function useViewerKey(): string {
  return useAuthStore((state) => state.user?.id ?? GUEST_VIEWER);
}

/**
 * What a signed-in viewer's list starts from: the anonymous copy of the same request (the server's
 * seed), marked as never fetched. It stays on screen while the viewer's own request runs.
 */
export function guestCopy<T>(client: QueryClient, guestKey: QueryKey, viewer: string): { initialData?: () => T | undefined; initialDataUpdatedAt?: number } {
  if (viewer === GUEST_VIEWER) return {};
  return { initialData: () => client.getQueryData<T>(guestKey), initialDataUpdatedAt: 0 };
}

/** The swap from the anonymous copy to the viewer's own is no loading state: nothing dims or jumps. */
export function quietUntilConfirmed<TData, TError>(query: UseQueryResult<TData, TError>): UseQueryResult<TData, TError> {
  const unconfirmed = query.dataUpdatedAt === 0 && query.data !== undefined && query.isFetching;
  return unconfirmed ? ({ ...query, isFetching: false } as UseQueryResult<TData, TError>) : query;
}
