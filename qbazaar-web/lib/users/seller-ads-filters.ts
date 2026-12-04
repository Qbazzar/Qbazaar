/**
 * URL state of a seller's ads on `/u/[id]`: the private seller's "Newest"
 * sort and the company page's "Advanced Filters", and the query they add to
 * `GET /api/v1/users/{id}/ads`. The names are the search page's
 * (`q`, `price_min`, `price_max`, `category_slug`, `location_slug`, `sort`).
 */
import { parseAsInteger, parseAsString, parseAsStringEnum } from 'nuqs';

import type { SortMode } from '@/lib/api/types';

/** In the order of the sort menu, as in the catalog: Newest, Oldest, High Price, Low Price. */
export const SELLER_SORTS: readonly SortMode[] = ['latest', 'oldest', 'price_desc', 'price_asc'];

export const DEFAULT_SELLER_SORT: SortMode = 'latest';

/** The API caps `q` at 200 characters. */
export const SELLER_KEYWORD_MAX_LENGTH = 200;

export const sellerAdsParsers = {
  sort: parseAsStringEnum([...SELLER_SORTS]).withDefault(DEFAULT_SELLER_SORT),
  q: parseAsString.withDefault(''),
  price_min: parseAsInteger,
  price_max: parseAsInteger,
  category_slug: parseAsString,
  location_slug: parseAsString,
};

export interface SellerAdsState {
  sort: SortMode;
  q: string;
  price_min: number | null;
  price_max: number | null;
  category_slug: string | null;
  location_slug: string | null;
}

/** The params the seller ads endpoint takes on top of the page; an unset one is left out. */
export interface SellerAdsQuery {
  sort?: SortMode;
  q?: string;
  price_min?: number;
  price_max?: number;
  category_slug?: string;
  location_slug?: string;
}

export const EMPTY_SELLER_FILTERS = {
  q: '',
  price_min: null,
  price_max: null,
  category_slug: null,
  location_slug: null,
} as const satisfies Omit<SellerAdsState, 'sort'>;

/**
 * The query for the API. The default sort is left out, so the unsorted list
 * shares its cache with the product page's "more from this seller"; a negative
 * or reversed price (a hand-typed URL) is no filter, as the API would answer 422.
 */
export function sellerAdsQuery(state: SellerAdsState): SellerAdsQuery {
  const keyword = state.q.trim().slice(0, SELLER_KEYWORD_MAX_LENGTH);
  const nonNegative = (value: number | null) => (value !== null && value >= 0 ? value : null);
  const min = nonNegative(state.price_min);
  const max = nonNegative(state.price_max);
  const reversed = min !== null && max !== null && max < min;
  const query: SellerAdsQuery = {};

  if (state.sort !== DEFAULT_SELLER_SORT) query.sort = state.sort;
  if (keyword) query.q = keyword;
  if (min !== null && !reversed) query.price_min = min;
  if (max !== null && !reversed) query.price_max = max;
  if (state.category_slug) query.category_slug = state.category_slug;
  if (state.location_slug) query.location_slug = state.location_slug;

  return query;
}

/** True when the query narrows the list (the sort alone does not). */
export function narrowsSellerAds(query: SellerAdsQuery): boolean {
  return Object.keys(query).some((key) => key !== 'sort');
}
