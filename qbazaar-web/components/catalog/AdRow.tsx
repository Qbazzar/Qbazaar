'use client';

import type { Ref } from 'react';

import { cn } from '@/lib/utils';
import type { AdSummary } from '@/lib/api/types';

import { CatalogAdCard } from './CatalogAdCard';
import { catalogBleed } from './layout';

interface AdRowProps {
  ads: AdSummary[];
  /** Accessible name of the list. */
  label: string;
  /**
   * `grid`: parent-category.html's rows, a swipeable row of 72 % cards on phones and auto-filled
   * 220 px columns from 601 px. `list`: a swipeable row that becomes a column of list cards from 1001 px.
   */
  desktop: 'grid' | 'list';
  /** Ads shown from 601 px (`grid`) or 1001 px (`list`); the swipeable row always holds all of them. */
  desktopLimit?: number;
  /** The first row of the page: its first cards load at once, the first one with high priority (the LCP image). */
  leading?: boolean;
  ref?: Ref<HTMLUListElement>;
}

/** Only the first card's photo is preloaded with the page; the next one is in view and loads right after. */
const PRELOADED_CARDS = 1;

const LAYOUTS = {
  grid: {
    list: 'flex snap-x snap-mandatory gap-3 overflow-x-auto pb-1.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden qb-tablet:[display:grid] qb-tablet:grid-cols-[repeat(auto-fill,minmax(220px,1fr))] qb-tablet:gap-[18px] qb-tablet:overflow-visible qb-tablet:pb-0',
    item: 'w-[72%] shrink-0 snap-start qb-tablet:w-auto',
    hidden: 'qb-tablet:hidden',
  },
  list: {
    list: cn(
      catalogBleed,
      'flex snap-x snap-mandatory gap-3 overflow-x-auto pb-2 [scrollbar-width:none] qb-tablet:gap-3.5 [&::-webkit-scrollbar]:hidden',
      'qb-desktop:mx-0 qb-desktop:flex-col qb-desktop:gap-6 qb-desktop:overflow-visible qb-desktop:px-0 qb-desktop:pb-0',
    ),
    item: 'w-[260px] shrink-0 snap-start qb-tablet:w-[310px] qb-desktop:w-auto',
    hidden: 'qb-desktop:hidden',
  },
} as const;

/** A row of listing cards that scrolls sideways on small screens (parent-category.html, the search's "Recommended for you"). */
export function AdRow({ ads, label, desktop, desktopLimit = ads.length, leading = false, ref }: AdRowProps) {
  const layout = LAYOUTS[desktop];
  return (
    <ul ref={ref} aria-label={label} className={layout.list}>
      {ads.map((ad, index) => (
        <li key={ad.id} className={cn(layout.item, index >= desktopLimit && layout.hidden)}>
          {desktop === 'grid' ? (
            <CatalogAdCard ad={ad} layout="tile" eager={leading && index < PRELOADED_CARDS} priority={leading && index === 0} />
          ) : (
            // The row becomes a column of list cards on desktop (655:55973); CSS shows one of the two.
            // The LCP hints go to the phone and tablet tile only: hinting both copies would fetch every leading photo
            // twice at high priority.
            <>
              <CatalogAdCard
                ad={ad}
                layout="tile"
                className="qb-desktop:hidden"
                eager={leading && index < PRELOADED_CARDS}
                priority={leading && index === 0}
              />
              <CatalogAdCard ad={ad} layout="row" className="hidden qb-desktop:flex" />
            </>
          )}
        </li>
      ))}
    </ul>
  );
}
