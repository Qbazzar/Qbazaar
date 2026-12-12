'use client';

/**
 * "Send Message" / "Message" on a seller's page. Conversations belong to an ad, so with an active ad
 * on the page the button starts (or reopens) the chat about the newest one, the same way the ad page
 * does, and opens it. Without one it is the design's plain link to the messages page.
 *
 * It reads the ads list the page already shows (same query key), so it adds no request.
 */
import Link from 'next/link';
import type { ReactNode } from 'react';

import { buttonVariants } from '@/components/design-system/Button';
import type { IconGlyph } from '@/components/design-system/icons';
import { StartConversationButton } from '@/components/messaging/StartConversationButton';
import type { AdSummary } from '@/lib/api/types';
import { useUserAdsQuery } from '@/lib/queries/users';
import type { SellerAdsQuery } from '@/lib/users/seller-ads-filters';
import { cn } from '@/lib/utils';

interface MessageSellerButtonProps {
  sellerId: string;
  /** The query of the ads list on the page, so both share one cache entry. */
  query: SellerAdsQuery;
  icon?: IconGlyph;
  className?: string;
  children: ReactNode;
}

export function newestActiveAd(ads: readonly AdSummary[]): AdSummary | null {
  const stamp = (ad: AdSummary) => Date.parse(ad.published_at ?? ad.created_at) || 0;
  return ads.filter((ad) => ad.status === 'active').reduce<AdSummary | null>((newest, ad) => (!newest || stamp(ad) > stamp(newest) ? ad : newest), null);
}

const look = { variant: 'secondary', size: 'sm' } as const;

export function MessageSellerButton({ sellerId, query, icon: Glyph, className, children }: MessageSellerButtonProps) {
  const { data } = useUserAdsQuery(sellerId, query);
  const ad = newestActiveAd(data?.pages.flatMap((page) => page.data) ?? []);

  if (!ad) {
    return (
      <Link href="/account/messages" className={cn(buttonVariants(look), className)}>
        {Glyph ? <Glyph aria-hidden /> : null}
        {children}
      </Link>
    );
  }

  return (
    <StartConversationButton ad={ad} {...look} icon={Glyph ?? null} returnTo={`/u/${sellerId}`} className={className}>
      {children}
    </StartConversationButton>
  );
}
