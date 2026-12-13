/**
 * TanStack Query hook for the home feed. Every home section reads the same
 * cached query, so the page sends one request for all of them. The API
 * refreshes the feed every two minutes, so a fresher client copy buys nothing.
 *
 * `initialFeed` is the anonymous copy the page fetched on the server: the
 * sections show it at once and treat it as stale, so the browser fetches the
 * feed again, with the viewer's favourites on the cards.
 */
import { useQuery, type UseQueryResult } from '@tanstack/react-query';

import type { ApiClientError } from '@/lib/api/auth';
import { getHomeFeed, type HomeFeed } from '@/lib/api/home';
import { getLocale, type Locale } from '@/lib/i18n/locale';
import { useAuthStore } from '@/store/auth';

import { useViewerKey } from './viewer';

const FEED_STALE_MS = 2 * 60 * 1000;

export const homeKeys = {
  all: ['home'] as const,
  feed: (locale: Locale, viewer: string) => [...homeKeys.all, 'feed', locale, viewer] as const,
};

export function useHomeFeedQuery(initialFeed?: HomeFeed): UseQueryResult<HomeFeed, ApiClientError> {
  const locale = getLocale();
  const viewer = useViewerKey();
  const isHydrated = useAuthStore((state) => state.isHydrated);
  return useQuery({
    queryKey: homeKeys.feed(locale, viewer),
    queryFn: () => getHomeFeed(locale),
    // Blocked sellers are left out of the feed, so wait for the session; the copy at hand shows meanwhile.
    enabled: isHydrated || initialFeed === undefined,
    staleTime: FEED_STALE_MS,
    initialData: initialFeed,
    initialDataUpdatedAt: 0,
  });
}
