'use client';

import { OptionSelect } from '@/components/design-system/OptionSelect';
import type { SortMode } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';
import { DEFAULT_SELLER_SORT, SELLER_SORTS } from '@/lib/users/seller-ads-filters';

interface SellerSortMenuProps {
  value: SortMode;
  onChange: (sort: SortMode) => void;
}

/**
 * The private seller's "Newest" box beside "Active Listings"
 * (seller-individual.html): white, a #EDEDED border, r12, 11 x 16 px, 15 px
 * #4b4b4b with an 18 px chevron. "Newest" heads the list, so choosing it
 * goes back to the default order.
 */
export function SellerSortMenu({ value, onChange }: SellerSortMenuProps) {
  const options = SELLER_SORTS.filter((sort) => sort !== DEFAULT_SELLER_SORT).map((sort) => ({
    value: sort,
    label: t(`catalog.sort.${sort}`),
  }));

  return (
    <OptionSelect
      label={t('search.sort.label')}
      placeholder={t(`catalog.sort.${DEFAULT_SELLER_SORT}`)}
      options={options}
      value={value === DEFAULT_SELLER_SORT ? null : value}
      onChange={(next) => onChange(SELLER_SORTS.find((sort) => sort === next) ?? DEFAULT_SELLER_SORT)}
      triggerClassName="flex shrink-0 cursor-pointer items-center gap-2 rounded-qb-lg border border-qb-line bg-qb-surface px-4 py-[11px] font-qb text-qb-body-sm whitespace-nowrap text-qb-ink-body"
      iconSize={18}
    />
  );
}
