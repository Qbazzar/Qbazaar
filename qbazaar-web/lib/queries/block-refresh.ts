import type { QueryClient, QueryKey } from '@tanstack/react-query';

import { adKeys } from './ads-keys';
import { favoritesKeys } from './favorites';
import { followKeys } from './follows';
import { homeKeys } from './home';
import { messagingKeys } from './messaging';
import { recentlyViewedKeys } from './recently-viewed';
import { searchKeys } from './search-keys';
import { userKeys } from './users';

/** Everything on screen that lists, or links to, another user's content. */
const BLOCK_SENSITIVE_KEYS: readonly QueryKey[] = [
  ['account', 'blocked-users'],
  adKeys.all,
  searchKeys.all,
  homeKeys.all,
  userKeys.all,
  followKeys.all,
  favoritesKeys.all,
  recentlyViewedKeys.all,
  messagingKeys.all,
];

/**
 * A block (or unblock) changes what the server shows for that user, so the cached copies are
 * stale. The companies directory and the seller page are rendered on the server: `router.refresh()`
 * makes them fetch again, which the query keys cannot do.
 */
export function refreshAfterBlockChange(queryClient: QueryClient, router?: { refresh: () => void }): void {
  for (const queryKey of BLOCK_SENSITIVE_KEYS) {
    void queryClient.invalidateQueries({ queryKey });
  }
  router?.refresh();
}
