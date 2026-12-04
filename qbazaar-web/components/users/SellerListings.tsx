'use client';

/**
 * A seller's active ads, newest first unless sorted, 20 at a time with the
 * peach "Loading More Ads" button while more are left. Private sellers list
 * them as rows (seller-individual.html), companies as a grid of 230 px cards,
 * three across on desktop (seller-organization.html, polish.css).
 */
import { useEffect, useRef } from 'react';

import { ListingCard } from '@/components/ads/ListingCard';
import { cardVariants } from '@/components/design-system/Card';
import { EmptyState } from '@/components/design-system/EmptyState';
import { Icon } from '@/components/design-system/Icon';
import { LoaderCircleIcon, PackageOpenIcon } from '@/components/design-system/icons';
import { t } from '@/lib/i18n/messages';
import { useQatarLocationsQuery } from '@/lib/queries/locations';
import { useUserAdsQuery } from '@/lib/queries/users';
import type { SellerAdsQuery } from '@/lib/users/seller-ads-filters';
import { cn } from '@/lib/utils';

import { loadMoreButton } from './load-more';
import { SellerAdRow } from './SellerAdRow';

interface SellerListingsProps {
  userId: string;
  sellerName: string;
  layout: 'rows' | 'grid';
  /** The sort and filters of the page's URL. */
  query?: SellerAdsQuery;
  /** True when the filters narrow the list, so an empty one says so rather than "no active ads". */
  filtered?: boolean;
}

const listClassName = {
  rows: 'flex flex-col gap-[18px]',
  grid: '[display:grid] grid-cols-[repeat(auto-fill,minmax(230px,1fr))] gap-5 qb-desktop:grid-cols-3',
};

/** The cards' own size, so nothing jumps when they arrive. */
const placeholderClassName = {
  rows: 'h-[168px] rounded-qb-xl',
  grid: 'h-[296px] rounded-qb-xl',
};

// Rows sit under the "Active Listings" heading; the company grid has none above it.
const headingLevel = { rows: 'h3', grid: 'h2' } as const;

// The design capitalises the button differently on the two pages: "Loading more Ads" / "Loading More Ads".
const loadMoreLabel = { rows: 'users.profile.load_more_rows', grid: 'users.profile.load_more' } as const;

export function SellerListings({ userId, sellerName, layout, query, filtered = false }: SellerListingsProps) {
  const { data, isPending, isError, fetchNextPage, hasNextPage, isFetchingNextPage } = useUserAdsQuery(userId, query);
  const listRef = useRef<HTMLUListElement>(null);
  const focusIndex = useRef<number | null>(null);
  // Cards name their place from the locations tree in the store.
  useQatarLocationsQuery();
  const ads = data?.pages.flatMap((page) => page.data) ?? [];

  // "Load more" may be gone after the last page, so the first new ad takes the focus.
  useEffect(() => {
    if (focusIndex.current === null || isFetchingNextPage) return;
    const index = focusIndex.current;
    focusIndex.current = null;
    listRef.current?.children[index]?.querySelector<HTMLElement>('a[href]')?.focus();
  }, [ads.length, isFetchingNextPage]);

  const loadMore = () => {
    if (isFetchingNextPage) return;
    focusIndex.current = ads.length;
    void fetchNextPage();
  };

  if (isPending) {
    return (
      <div aria-busy="true" className={listClassName[layout]}>
        <span className="sr-only">{t('common.loading')}</span>
        {Array.from({ length: 3 }, (_, index) => (
          <div
            key={index}
            aria-hidden="true"
            className={cn('animate-pulse bg-qb-fill motion-reduce:animate-none', placeholderClassName[layout])}
          />
        ))}
      </div>
    );
  }

  if (isError) {
    return (
      <p role="alert" className="text-qb-caption text-qb-danger">
        {t('common.error')}
      </p>
    );
  }

  if (ads.length === 0) {
    return (
      <EmptyState
        headingLevel={headingLevel[layout]}
        icon={<Icon icon={PackageOpenIcon} size="lg" />}
        title={filtered ? t('users.profile.filters.empty_title') : t('users.profile.ads_empty_title')}
        description={filtered ? t('users.profile.filters.empty_body') : t('users.profile.ads_empty_body', { name: sellerName })}
        className={cn(cardVariants({ large: true, padding: 'none' }))}
      />
    );
  }

  return (
    <>
      <ul ref={listRef} className={listClassName[layout]}>
        {ads.map((ad) => (
          <li key={ad.id}>
            {layout === 'rows' ? (
              <SellerAdRow ad={ad} headingLevel={headingLevel.rows} />
            ) : (
              <ListingCard ad={ad} variant="company" headingLevel={headingLevel.grid} />
            )}
          </li>
        ))}
      </ul>
      {hasNextPage ? (
        <div className="mt-6 flex justify-center">
          <button
            type="button"
            onClick={loadMore}
            aria-disabled={isFetchingNextPage || undefined}
            aria-busy={isFetchingNextPage || undefined}
            className={loadMoreButton}
          >
            {isFetchingNextPage ? <LoaderCircleIcon className="size-4 animate-spin" aria-hidden /> : null}
            {t(loadMoreLabel[layout])}
          </button>
        </div>
      ) : null}
    </>
  );
}
