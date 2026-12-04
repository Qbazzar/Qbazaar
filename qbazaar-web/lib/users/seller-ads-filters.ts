/**
 * URL state of a seller's ads on `/u/[id]`: the private seller's "Newest"
 * sort and the company page's "Advanced Filters", and the query they add to
 * `GET /api/v1/users/{id}/ads`. The names are the search page's
 * (`q`, `price_min`, `price_max`, `category_slug`, `location_slug`, `sort`).
 */
import { createParser, parseAsString, parseAsStringEnum } from 'nuqs';

import type { SortMode } from '@/lib/api/types';
import { toAsciiDigits } from '@/lib/orders/money';

/** In the order of the sort menu, as in the catalog: Newest, Oldest, High Price, Low Price. */
export const SELLER_SORTS: readonly SortMode[] = ['latest', 'oldest', 'price_desc', 'price_asc'];

export const DEFAULT_SELLER_SORT: SortMode = 'latest';

/** The API caps `q` at 200 characters. */
export const SELLER_KEYWORD_MAX_LENGTH = 200;

/** Prices are riyals and dirhams, so a price filter keeps two decimals at most. */
const PRICE_DECIMALS = 2;
const PRICE_PATTERN = /^(\d*)(?:\.(\d*))?$/;

/**
 * The API's ad price cap (`qbazaar.ads.price_max`): no ad costs more, so no
 * filter asks for more, and the API answers 422 to a bound above it.
 */
export const SELLER_PRICE_MAX = 9_999_999;
const PRICE_MAX_DIGITS = String(SELLER_PRICE_MAX).length;

/**
 * A price filter from the URL or a price field: a non-negative number, cut to
 * two decimals as the field cuts what is typed ("12.", ".5" and "12.345" are
 * 12, 0.5 and 12.34) and capped at the ad price cap, so a long run of digits
 * never reaches the URL as "1e+22". Anything else ("-5", "1e3", "") is no filter.
 */
export function parseSellerPrice(value: string): number | null {
  const [, whole = '', decimals = ''] = PRICE_PATTERN.exec(value.trim()) ?? [];
  if (whole === '' && decimals === '') return null;
  const price = Number(`${whole || '0'}.${decimals.slice(0, PRICE_DECIMALS) || '0'}`);
  return Math.min(price, SELLER_PRICE_MAX);
}

/** A price as the URL and the price field show it: "12.5" and "1000", never "12.50" or "1000.0". */
export function serializeSellerPrice(price: number): string {
  return String(Number(price.toFixed(PRICE_DECIMALS)));
}

/**
 * What a price field keeps of what is typed: digits (Arabic-Indic ones as
 * ASCII), one decimal point ("." or the Arabic "٫", the first one counts) and
 * two decimals at most. Anything else, a grouping comma included, is dropped.
 * The whole part keeps as many digits as the ad price cap has at most, leading
 * zeros left out, so a held-down key cannot grow it without end.
 */
export function sellerPriceText(typed: string): string {
  const [digits = '', ...decimals] = toAsciiDigits(typed).replace(/[^\d.]/g, '').split('.');
  const whole = digits.replace(/^0+(?=\d)/, '').slice(0, PRICE_MAX_DIGITS);
  return decimals.length === 0 ? whole : `${whole}.${decimals.join('').slice(0, PRICE_DECIMALS)}`;
}

const parseAsSellerPrice = createParser({ parse: parseSellerPrice, serialize: serializeSellerPrice });

export const sellerAdsParsers = {
  sort: parseAsStringEnum([...SELLER_SORTS]).withDefault(DEFAULT_SELLER_SORT),
  q: parseAsString.withDefault(''),
  price_min: parseAsSellerPrice,
  price_max: parseAsSellerPrice,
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
