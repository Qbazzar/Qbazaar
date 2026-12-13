/**
 * TanStack Query hooks for public user profiles: the profile itself, the
 * seller's active ads, their reviews and the follow toggle.
 *
 * The keys stay under `['users', id, ...]` so invalidating `['users', id]`
 * (as a new review on an order does) refreshes everything about that user.
 */
import {
  keepPreviousData,
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type UseInfiniteQueryResult,
  type UseMutationResult,
  type UseQueryResult,
} from '@tanstack/react-query';

import { ApiClientError } from '@/lib/api/auth';
import {
  followUser,
  getPublicProfile,
  getUserAds,
  getUserReviews,
  unfollowUser,
  type GetUserAdsParams,
} from '@/lib/api/users';
import type {
  AdSummary,
  FollowState,
  PaginatedEnvelope,
  PublicUserProfile,
  Review,
} from '@/lib/api/types';
import { getLocale } from '@/lib/i18n/locale';
import type { SellerAdsQuery } from '@/lib/users/seller-ads-filters';
import { useAuthStore } from '@/store/auth';

import { useViewerKey } from './viewer';

const MINUTE = 60 * 1000;
const ADS_PER_PAGE = 20;

export const userKeys = {
  all: ['users'] as const,
  detail: (id: string) => [...userKeys.all, id] as const,
  profiles: (id: string) => [...userKeys.detail(id), 'public-profile'] as const,
  /** The profile depends on who is asking (`is_following`), so the viewer is part of the key. */
  profile: (id: string, viewerId: string | null) => [...userKeys.profiles(id), viewerId ?? 'guest'] as const,
  ads: (id: string) => [...userKeys.detail(id), 'ads'] as const,
  reviews: (id: string) => [...userKeys.detail(id), 'reviews'] as const,
};

/**
 * Public profile. `initialData` is the anonymous copy the page fetched on the
 * server: it renders at once, and the hook refetches on mount (with the
 * viewer's token, once the session is known) so counts and `is_following`
 * are fresh.
 */
export function usePublicProfileQuery(
  id: string,
  initialData?: PublicUserProfile,
  options?: { staleTime?: number },
): UseQueryResult<PublicUserProfile, ApiClientError> {
  const viewerId = useAuthStore((s) => (s.user && s.accessToken ? s.user.id : null));
  const isHydrated = useAuthStore((s) => s.isHydrated);

  return useQuery({
    queryKey: userKeys.profile(id, viewerId),
    queryFn: () => getPublicProfile(id),
    enabled: isHydrated && id !== '',
    initialData,
    initialDataUpdatedAt: 0,
    staleTime: options?.staleTime ?? MINUTE,
    retry: (failureCount, err) => {
      // A 404 means the user doesn't exist; retrying won't change that.
      if (err instanceof ApiClientError && err.status === 404) return false;
      return failureCount < 2;
    },
  });
}

/**
 * The seller's active ads, newest first unless `query` sorts them, one page of
 * 20 at a time ("load more"). While a new sort or filter loads, the previous
 * list stays on screen.
 */
export function useUserAdsQuery(
  id: string,
  query: SellerAdsQuery = {},
): UseInfiniteQueryResult<InfiniteData<PaginatedEnvelope<AdSummary>, number>, ApiClientError> {
  const viewer = useViewerKey();
  return useInfiniteQuery({
    // A blocked seller's ads are hidden from the viewer, so the list is theirs, not the anonymous one.
    queryKey: [...userKeys.ads(id), viewer, query],
    queryFn: ({ pageParam }) => {
      // getUserAds sends every param it is given, so the sort and the filters ride along with the page.
      const params: GetUserAdsParams & SellerAdsQuery = { ...query, page: pageParam, per_page: ADS_PER_PAGE, lang: getLocale() };
      return getUserAds(id, params);
    },
    initialPageParam: 1,
    getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    placeholderData: keepPreviousData,
    staleTime: MINUTE,
  });
}

/** The seller's reviews, newest first, one page of 15 at a time ("Show more"); skipped while they have none. */
export function useUserReviewsQuery(
  id: string,
  enabled: boolean,
): UseInfiniteQueryResult<InfiniteData<PaginatedEnvelope<Review>, number>, ApiClientError> {
  const viewer = useViewerKey();
  return useInfiniteQuery({
    queryKey: [...userKeys.reviews(id), viewer],
    queryFn: ({ pageParam }) => getUserReviews(id, pageParam),
    initialPageParam: 1,
    getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    enabled,
    // Only the viewer changes the key of the same seller; another seller's reviews are never carried over.
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey[1] === id ? previous : undefined),
    staleTime: 5 * MINUTE,
  });
}

/**
 * Follow (`true`) or unfollow (`false`). The server is idempotent and returns
 * the new state, which is written into every cached copy of the profile.
 */
export function useFollowMutation(
  userId: string,
): UseMutationResult<FollowState, ApiClientError, boolean> {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (follow: boolean) => (follow ? followUser(userId) : unfollowUser(userId)),
    onSuccess: (state) => {
      queryClient.setQueriesData<PublicUserProfile>({ queryKey: userKeys.profiles(userId) }, (profile) =>
        profile
          ? { ...profile, is_following: state.following, followers_count: state.followers_count }
          : profile,
      );
    },
  });
}
