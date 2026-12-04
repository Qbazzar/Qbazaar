'use client';

import { useQueryStates } from 'nuqs';
import { useMemo } from 'react';

import type { SortMode } from '@/lib/api/types';
import {
  EMPTY_SELLER_FILTERS,
  narrowsSellerAds,
  sellerAdsParsers,
  sellerAdsQuery,
  type SellerAdsQuery,
  type SellerAdsState,
} from '@/lib/users/seller-ads-filters';

export type SellerFilterValues = Omit<SellerAdsState, 'sort'>;

export interface SellerAdsUrlState {
  sort: SortMode;
  /** The applied filters, as the form shows them. */
  filters: SellerFilterValues;
  /** What the ads request adds to the page: only what is set. */
  query: SellerAdsQuery;
  /** The same for a list that offers no filters (the private seller's), so a hand-typed filter cannot hide ads. */
  sortQuery: SellerAdsQuery;
  /** True when a filter (not just the sort) narrows the list. */
  filtered: boolean;
  setSort: (sort: SortMode) => void;
  applyFilters: (filters: SellerFilterValues) => void;
  resetFilters: () => void;
}

/**
 * The seller page's sort and filters, kept in the URL so a filtered list can
 * be shared and the back button undoes a change. The ads load in the
 * browser, so the URL changes without a server round trip.
 */
export function useSellerAdsState(): SellerAdsUrlState {
  const [state, setState] = useQueryStates(sellerAdsParsers, { history: 'push', shallow: true });
  const query = useMemo(() => sellerAdsQuery(state), [state]);
  const sortQuery = useMemo(() => sellerAdsQuery({ ...state, ...EMPTY_SELLER_FILTERS }), [state]);
  const { sort, ...filters } = state;

  return {
    sort,
    filters,
    query,
    sortQuery,
    filtered: narrowsSellerAds(query),
    setSort: (next) => void setState({ sort: next }),
    applyFilters: (next) => void setState(next),
    resetFilters: () => void setState(EMPTY_SELLER_FILTERS),
  };
}
