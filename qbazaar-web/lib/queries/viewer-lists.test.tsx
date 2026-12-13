import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider, dehydrate, hydrate } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/ads', () => ({ listAds: vi.fn(), getFeaturedAds: vi.fn(), getSimilarAds: vi.fn() }));
vi.mock('@/lib/api/search', () => ({ runSearch: vi.fn() }));

import { listAds } from '@/lib/api/ads';
import { runSearch } from '@/lib/api/search';
import type { AdSummary, PaginatedResponse, SearchResponse, User } from '@/lib/api/types';
import { useAuthStore } from '@/store/auth';

import { adKeys } from './ads-keys';
import { useAdsListQuery } from './ads';
import { searchKeys } from './search-keys';
import { useSearchQuery } from './search';

const guestList = { data: [{ id: 'a' }, { id: 'blocked' }], meta: { total: 2 } } as unknown as PaginatedResponse<AdSummary>;
const viewerList = { data: [{ id: 'a' }], meta: { total: 1 } } as unknown as PaginatedResponse<AdSummary>;

/** A client that holds what the server seeded under the guest key, as the page hydrates it. */
function seededClient(setup: (seed: QueryClient) => void): QueryClient {
  const seed = new QueryClient();
  setup(seed);
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  hydrate(client, dehydrate(seed));
  return client;
}

function wrap(client: QueryClient) {
  return function Wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  };
}

beforeEach(() => {
  vi.clearAllMocks();
  useAuthStore.setState({ user: null, accessToken: null });
});

describe('the ads list', () => {
  const params = { category_id: 'c1', page: 1 };

  it('makes no request for a guest while the seeded copy is fresh', () => {
    const client = seededClient((seed) => seed.setQueryData(adKeys.list(params, 'guest'), guestList));
    const { result } = renderHook(() => useAdsListQuery(params), { wrapper: wrap(client) });

    expect(result.current.data).toBe(guestList);
    expect(listAds).not.toHaveBeenCalled();
  });

  it('asks again for a signed-in viewer, keeping the copy on screen without a loading state', async () => {
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' });
    const client = seededClient((seed) => seed.setQueryData(adKeys.list(params, 'guest'), guestList));
    vi.mocked(listAds).mockResolvedValue(viewerList);
    const { result } = renderHook(() => useAdsListQuery(params), { wrapper: wrap(client) });

    expect(result.current.data).toEqual(guestList);
    expect(result.current.isPending).toBe(false);
    expect(result.current.isFetching).toBe(false);
    await waitFor(() => expect(result.current.data).toEqual(viewerList));
    expect(listAds).toHaveBeenCalledTimes(1);
  });

  it('swaps to the viewer key when the session is restored after the first render', async () => {
    const client = seededClient((seed) => seed.setQueryData(adKeys.list(params, 'guest'), guestList));
    vi.mocked(listAds).mockResolvedValue(viewerList);
    const { result } = renderHook(() => useAdsListQuery(params), { wrapper: wrap(client) });
    expect(listAds).not.toHaveBeenCalled();

    act(() => useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' }));

    expect(result.current.data).toEqual(guestList);
    await waitFor(() => expect(result.current.data).toEqual(viewerList));
    expect(listAds).toHaveBeenCalledTimes(1);
  });
});

describe('the search results', () => {
  const params = { sort: 'latest' as const, page: 1, per_page: 24 };
  const guestResults = { data: [{ id: 'blocked' }], meta: { total: 1 } } as unknown as SearchResponse;
  const viewerResults = { data: [], meta: { total: 0 } } as unknown as SearchResponse;

  it('asks again for a signed-in viewer instead of trusting the seeded copy', async () => {
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 't' });
    const client = seededClient((seed) => seed.setQueryData(searchKeys.result(params, 'guest'), guestResults));
    vi.mocked(runSearch).mockResolvedValue(viewerResults);
    const { result } = renderHook(() => useSearchQuery(params), { wrapper: wrap(client) });

    await waitFor(() => expect(result.current.data).toEqual(viewerResults));
    expect(runSearch).toHaveBeenCalledTimes(1);
  });

  it('makes no request for a guest', () => {
    const client = seededClient((seed) => seed.setQueryData(searchKeys.result(params, 'guest'), guestResults));
    renderHook(() => useSearchQuery(params), { wrapper: wrap(client) });

    expect(runSearch).not.toHaveBeenCalled();
  });
});
