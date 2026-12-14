/**
 * TanStack Query hooks for the ads domain.
 *
 * The public list is short-cached (60s) so newly-published ads show up
 * quickly without thrashing the network on every nav. The owner-scoped
 * `my ads` list is even shorter (15s) because the user expects their actions
 * to take effect immediately. Detail uses a 60s stale window — short enough
 * to keep view counts fresh, long enough that the page doesn't re-fetch on
 * every back/forward navigation.
 *
 * Every mutation invalidates the keys it touches so list ⇄ detail stay
 * consistent without manual cache surgery in callers.
 */
import { adKeys } from './ads-keys';
import { retryUnlessNotFound } from './retry';
import { GUEST_VIEWER, guestCopy, quietUntilConfirmed, useViewerKey } from './viewer';
import {
  useMutation,
  useQuery,
  useQueryClient,
  type QueryClient,
  type UseMutationResult,
  type UseQueryResult,
} from '@tanstack/react-query';
import {
  createAd,
  deleteAd,
  getAd,
  getFeaturedAds,
  getMyAds,
  getSimilarAds,
  listAds,
  markSold,
  publishAd,
  renewAd,
  setAdReserved,
  updateAd,
  type ListAdsParams,
  type MyAdsParams,
} from '@/lib/api/ads';
import type { ApiClientError } from '@/lib/api/auth';
import { getLocale } from '@/lib/i18n/locale';
import { useAuthStore } from '@/store/auth';
import type {
  Ad,
  AdSummary,
  CreateAdRequest,
  PaginatedResponse,
  UpdateAdRequest,
} from '@/lib/api/types';

const MINUTE = 60 * 1000;


// ── Queries ────────────────────────────────────────────────────────────────

/** `enabled: false` holds the request while a filter in the URL is still being resolved to an id. */
export function useAdsListQuery(
  params: ListAdsParams = {},
  { enabled = true }: { enabled?: boolean } = {},
): UseQueryResult<PaginatedResponse<AdSummary>, ApiClientError> {
  const client = useQueryClient();
  const viewer = useViewerKey();
  const query = useQuery<PaginatedResponse<AdSummary>, ApiClientError>({
    queryKey: adKeys.list(params, viewer),
    queryFn: () => listAds(params),
    enabled,
    staleTime: MINUTE,
    // The home feed paginates manually — keep the previous page visible
    // while the next page is in flight to avoid a flash of empty state.
    placeholderData: (prev) => prev,
    ...guestCopy<PaginatedResponse<AdSummary>>(client, adKeys.list(params, GUEST_VIEWER), viewer),
  });
  return quietUntilConfirmed(query);
}

/**
 * `initialData` is the anonymous copy the page fetched on the server: it is
 * shown at once and treated as stale. The refetch waits until the session is
 * restored, so it carries the viewer's token (an owner may be looking at an
 * ad the public can't see), and asks for the page language.
 */
export function useAdQuery(
  id: string | null | undefined,
  initialData?: Ad,
): UseQueryResult<Ad, ApiClientError> {
  const isHydrated = useAuthStore((state) => state.isHydrated);
  const viewer = useViewerKey();

  return useQuery({
    queryKey: adKeys.viewerDetail(id ?? '', viewer),
    queryFn: () => getAd(id as string, getLocale()),
    enabled: Boolean(id) && isHydrated,
    staleTime: MINUTE,
    initialData,
    initialDataUpdatedAt: 0,
    retry: retryUnlessNotFound,
  });
}

export function useMyAdsQuery(
  params: MyAdsParams = {},
): UseQueryResult<PaginatedResponse<AdSummary>, ApiClientError> {
  return useQuery({
    queryKey: adKeys.myList(params),
    queryFn: () => getMyAds(params),
    staleTime: 15 * 1000,
    placeholderData: (prev) => prev,
  });
}

/**
 * Similar ads — same category, close in price/condition. 5min stale is fine:
 * the similarity heuristic doesn't churn for typical traffic.
 */
export function useSimilarAdsQuery(
  id: string | null | undefined,
): UseQueryResult<AdSummary[], ApiClientError> {
  const viewer = useViewerKey();
  const isHydrated = useAuthStore((state) => state.isHydrated);
  return useQuery({
    queryKey: adKeys.similar(id ?? '', viewer),
    queryFn: () => getSimilarAds(id as string, getLocale()),
    // Blocked sellers' ads are left out for the signed-in viewer, so wait for the session.
    enabled: Boolean(id) && isHydrated,
    // Only the viewer changes the key of the same ad; another ad's row is never carried over.
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey[2] === id ? previous : undefined),
    staleTime: 5 * MINUTE,
  });
}

/**
 * Editorially-promoted ads for the homepage strip. Featured cohort changes
 * slowly so a 5min stale window keeps the request budget low.
 */
export function useFeaturedAdsQuery(): UseQueryResult<
  AdSummary[],
  ApiClientError
> {
  const client = useQueryClient();
  const viewer = useViewerKey();
  return useQuery({
    queryKey: adKeys.featured(viewer),
    queryFn: () => getFeaturedAds(),
    staleTime: 5 * MINUTE,
    placeholderData: (previous) => previous,
    ...guestCopy<AdSummary[]>(client, adKeys.featured(GUEST_VIEWER), viewer),
  });
}

// ── Mutations ──────────────────────────────────────────────────────────────

/** Read when a mutation starts, so a sign-out before the answer arrives cannot move the copy under another viewer. */
function currentViewer(): string {
  return useAuthStore.getState().user?.id ?? GUEST_VIEWER;
}

/**
 * Puts the saved ad into the starting viewer's own copy only: the answer is the owner's view, with
 * fields a guest or another account must not see. The other copies are marked stale, not fetched
 * now, so they refresh the next time someone reads them.
 */
function storeAdCopy(qc: QueryClient, ad: Ad, viewer: string): void {
  qc.setQueryData<Ad>(adKeys.viewerDetail(ad.id, viewer), ad);
  qc.invalidateQueries({
    queryKey: adKeys.detail(ad.id),
    predicate: (query) => query.queryKey[3] !== viewer,
    refetchType: 'none',
  });
}

export function useCreateAdMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  { payload: CreateAdRequest; idempotencyKey?: string },
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ payload, idempotencyKey }) => createAd(payload, idempotencyKey),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export function useUpdateAdMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  { id: string; payload: UpdateAdRequest },
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }) => updateAd(id, payload),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.lists() });
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export function useDeleteAdMutation(): UseMutationResult<
  void,
  ApiClientError,
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => deleteAd(id),
    onSuccess: (_void, id) => {
      qc.removeQueries({ queryKey: adKeys.detail(id) });
      qc.invalidateQueries({ queryKey: adKeys.lists() });
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export interface PublishAdVariables {
  id: string;
  /** The seller ticked the listing-terms checkbox; the API requires it. */
  acceptedTerms: true;
  /** Optional `X-Idempotency-Key` so retries dedupe server-side. */
  idempotencyKey?: string;
}

export function usePublishAdMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  PublishAdVariables,
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, acceptedTerms, idempotencyKey }: PublishAdVariables) =>
      publishAd(id, { acceptedTerms, idempotencyKey }),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.lists() });
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export function useMarkSoldMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  string,
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => markSold(id),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.lists() });
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export function useReserveAdMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  { id: string; reserved: boolean },
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, reserved }) => setAdReserved(id, reserved),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export function useRenewAdMutation(): UseMutationResult<
  Ad,
  ApiClientError,
  string,
  string
> {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => renewAd(id),
    onMutate: currentViewer,
    onSuccess: (ad, _variables, viewer) => {
      storeAdCopy(qc, ad, viewer);
      qc.invalidateQueries({ queryKey: adKeys.lists() });
      qc.invalidateQueries({ queryKey: adKeys.myLists() });
    },
  });
}

export { adKeys };
