/**
 * Typed client for the favorites endpoints (Sprint 7).
 *
 * Mirrors `qbazaar-contracts/openapi/v1.yaml` (BE-7.x) and routes everything
 * through the shared axios instance so the toggle endpoint inherits the
 * bearer-token + 401-refresh dance. Errors are normalised into
 * `ApiClientError` so the UI can switch on stable codes.
 */
import { isAxiosError } from './is-axios-error';
import { api } from './client';
import { ApiClientError } from './auth';
import type {
  ErrorEnvelope,
  FavoriteCategory,
  FavoriteCategoryState,
  FavoriteToggleResponse,
  FavoritedAdSummary,
  PaginatedResponse,
  SuccessEnvelope,
} from './types';

const ADS_BASE = '/api/v1/ads';
const ACCOUNT_BASE = '/api/v1/account/favorites';
const CATEGORIES_BASE = '/api/v1/account/favorite-categories';

function toApiClientError(err: unknown): ApiClientError {
  if (isAxiosError<ErrorEnvelope>(err) && err.response?.data?.error) {
    const e = err.response.data.error;
    return new ApiClientError({
      status: err.response.status,
      code: e.code,
      messageKey: e.message_key,
      message: e.message,
      details: e.details,
      requestId: e.request_id,
    });
  }
  if (err instanceof Error) {
    return new ApiClientError({
      status: 0,
      code: 'NETWORK_ERROR',
      messageKey: 'errors.network',
      message: err.message,
    });
  }
  return new ApiClientError({
    status: 0,
    code: 'UNKNOWN_ERROR',
    messageKey: 'errors.unknown',
    message: 'Unknown error',
  });
}

function cleanParams<T extends Record<string, unknown>>(params: T): Partial<T> {
  const out: Partial<T> = {};
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue;
    (out as Record<string, unknown>)[k] = v;
  }
  return out;
}

export interface ListFavoritesParams extends Record<string, unknown> {
  page?: number;
  per_page?: number;
}

/**
 * Toggle the current user's favorite state for an ad. The backend is the
 * source of truth — we surface its `favorited` flag back so optimistic UIs
 * can reconcile after a flip-flop.
 */
export async function toggleFavorite(
  adId: string,
): Promise<FavoriteToggleResponse> {
  try {
    const { data } = await api.post<SuccessEnvelope<FavoriteToggleResponse>>(
      `${ADS_BASE}/${encodeURIComponent(adId)}/favorite`,
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

export async function listFavorites(
  params: ListFavoritesParams = {},
): Promise<PaginatedResponse<FavoritedAdSummary>> {
  try {
    const { data } = await api.get<PaginatedResponse<FavoritedAdSummary>>(
      ACCOUNT_BASE,
      { params: cleanParams(params) },
    );
    return data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** Every favourited ad id of the caller, newest first (the API caps the list). */
export async function listFavoriteIds(): Promise<string[]> {
  try {
    const { data } = await api.get<SuccessEnvelope<{ ids: string[] }>>(`${ACCOUNT_BASE}/ids`);
    return data.data.ids;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** Idempotent remove: an ad that is not saved stays not saved. */
export async function removeFavorite(adId: string): Promise<void> {
  try {
    await api.delete(`${ADS_BASE}/${encodeURIComponent(adId)}/favorite`);
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** The caller's favourite categories, newest first (not paginated). */
export async function listFavoriteCategories(): Promise<FavoriteCategory[]> {
  try {
    const { data } = await api.get<SuccessEnvelope<FavoriteCategory[]>>(CATEGORIES_BASE);
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Favourites a category (`PUT`) or removes it (`DELETE`); both are idempotent.
 * Errors: `FAV_002` at the cap, `CAT_001` for an unknown category.
 */
export async function setFavoriteCategory(slug: string, favorited: boolean): Promise<FavoriteCategoryState> {
  const url = `${CATEGORIES_BASE}/${encodeURIComponent(slug)}`;
  try {
    const { data } = await (favorited
      ? api.put<SuccessEnvelope<FavoriteCategoryState>>(url)
      : api.delete<SuccessEnvelope<FavoriteCategoryState>>(url));
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}
