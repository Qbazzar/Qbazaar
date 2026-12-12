'use client';

/**
 * Public seller page. Private sellers get the profile card beside their ads
 * as rows (seller-individual.html), with their reviews behind seller.html's
 * underline "Ads / Reviews" tabs and their "Newest" sort; business accounts
 * the company layout: grey band, cover, company card, the sidebar with the
 * Info and Advanced Filters cards and the Ads / About us / Legal Info tabs
 * (seller-organization.html), the reviews under them. The sort and the
 * filters live in the URL.
 */
import { useState, type ReactNode } from 'react';
import Link from 'next/link';

import { ChatRoundIcon, StarFollowIcon } from '@/components/design-system/icons';
import { TextBreadcrumb } from '@/components/design-system/TextBreadcrumb';
import { Badge } from '@/components/design-system/Badge';
import { buttonVariants } from '@/components/design-system/Button';
import { ReportButton } from '@/components/reports/ReportButton';
import { SellerReviews } from '@/components/reviews/SellerReviews';
import { useAuth } from '@/hooks/useAuth';
import type { Locale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { tPlural } from '@/lib/i18n/plural';
import { cn } from '@/lib/utils';
import type { PublicUserProfile } from '@/lib/api/types';

import { BlockUserButton } from './BlockUserButton';
import { CompanyHeader } from './CompanyHeader';
import { CompanyInfoCard, hasCompanyContacts } from './CompanyInfoCard';
import { CompanyTabs, type CompanyTab } from './CompanyTabs';
import { FollowButton } from './FollowButton';
import { SellerFiltersCard, SellerFiltersSheet } from './SellerAdFilters';
import { SellerListings } from './SellerListings';
import { SellerProfileCard } from './SellerProfileCard';
import { SellerSortMenu } from './SellerSortMenu';
import { SellerTabs } from './SellerTabs';
import { sellerDisplayName } from './SellerBadges';
import { useSellerAdsState } from './use-seller-ads-state';

interface SellerProfileViewProps {
  profile: PublicUserProfile;
  locale: Locale;
  /** False until the profile was fetched with the viewer's session (follow state). */
  viewerStateKnown: boolean;
  defaultTab: CompanyTab;
}

/** The outlined message button keeps its look under the pointer; only orange buttons react. */
const messageButton = 'border-qb-brand bg-qb-surface text-qb-brand hover:bg-qb-surface hover:text-qb-brand';

export function SellerProfileView({ profile, locale, viewerStateKnown, defaultTab }: SellerProfileViewProps) {
  const { user } = useAuth();
  const [blocked, setBlocked] = useState(false);
  const adsState = useSellerAdsState();
  const name = sellerDisplayName(profile);
  const isSelf = user?.id === profile.id;
  const isBusiness = profile.account_type === 'business';
  // As the design's goMessages: the button opens the messages page (a seller-level thread isn't in the API yet).
  const messageLink = (className: string, children: ReactNode) => (
    <Link href="/account/messages" className={cn(buttonVariants({ variant: 'secondary', size: 'sm' }), className)}>
      {children}
    </Link>
  );

  const followButton = (className: string, label?: string) => (
    <FollowButton
      userId={profile.id}
      name={name}
      isFollowing={profile.is_following}
      stateKnown={viewerStateKnown}
      label={label}
      icon={label ? undefined : StarFollowIcon}
      size="sm"
      className={className}
    />
  );

  const secondaryActions = isSelf ? null : (
    <>
      <ReportButton target_type="user" target_id={profile.id} />
      {blocked ? (
        <Badge tone="danger" size="sm">
          {t('users.block.success')}
        </Badge>
      ) : (
        <BlockUserButton userId={profile.id} userName={name} onBlocked={() => setBlocked(true)} />
      )}
    </>
  );

  if (isBusiness) {
    const business = profile.business_profile;
    // 124 x 43 / 147 x 43: 15 px / 500 with 17 px icons and 26 px side padding.
    const companyButton = 'h-[43px] gap-2 rounded-qb-md px-[26px] text-qb-body-sm font-medium [&_svg]:size-[17px]';
    const actions = isSelf ? null : (
      <>
        {followButton(companyButton)}
        {messageLink(
          cn(companyButton, messageButton),
          <>
            <ChatRoundIcon aria-hidden />
            {t('users.profile.message')}
          </>,
        )}
      </>
    );

    return (
      <main className="bg-qb-page pb-10 font-qb text-qb-ink">
        <CompanyHeader profile={profile} locale={locale} actions={actions} secondaryActions={secondaryActions} />
        <div className="mx-auto mt-6 flex max-w-[1440px] items-start gap-6 px-qb-gutter">
          <aside className="hidden w-[340px] shrink-0 flex-col gap-6 qb-desktop:flex">
            {hasCompanyContacts(business) ? <CompanyInfoCard business={business} locale={locale} /> : null}
            <SellerFiltersCard values={adsState.filters} onApply={adsState.applyFilters} onReset={adsState.resetFilters} />
          </aside>
          <div className="min-w-0 flex-1">
            <CompanyTabs
              business={business}
              adsCount={profile.ads_count}
              locale={locale}
              defaultTab={defaultTab}
              filters={<SellerFiltersSheet values={adsState.filters} onApply={adsState.applyFilters} onReset={adsState.resetFilters} />}
              ads={<SellerListings userId={profile.id} sellerName={name} layout="grid" query={adsState.query} filtered={adsState.filtered} />}
            />
            <SellerReviews userId={profile.id} ratingAvg={profile.rating_avg} ratingCount={profile.rating_count} className="mt-10" />
          </div>
        </div>
      </main>
    );
  }

  // 11 px padding all round on the .qb-btn line height (1.15), at least 40 px tall.
  const sellerButton = 'h-auto min-h-10 w-full rounded-qb-md p-[11px]';
  const actions = isSelf ? null : (
    <>
      {followButton(cn(sellerButton, 'text-qb-body-sm leading-[1.15] font-semibold'), t('users.follow.follow_seller'))}
      {messageLink(cn(sellerButton, messageButton, 'text-qb-caption leading-[1.15] font-medium'), t('ads.actions.send_message'))}
    </>
  );

  return (
    <main className="bg-qb-page pb-16 font-qb text-qb-ink">
      <div className="mx-auto max-w-[1440px] px-qb-gutter pt-[clamp(20px,4vw,40px)]">
        <TextBreadcrumb items={[{ label: t('home.breadcrumb'), href: '/' }, { label: name }]} className="mb-[22px]" />
        <div className="flex flex-col gap-6 qb-desktop:flex-row qb-desktop:items-start">
          <SellerProfileCard
            profile={profile}
            locale={locale}
            actions={actions}
            secondaryActions={secondaryActions}
            className="qb-desktop:w-[356px] qb-desktop:shrink-0"
          />
          {/* Stacked under the card, the bar keeps seller.html's 26 px to the block above it. */}
          <div className="min-w-0 flex-1 max-qb-desktop:mt-0.5">
            <SellerTabs
              ads={
                <div className="flex flex-col gap-[18px]">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                      <h2 className="text-qb-h4 font-medium tracking-normal text-qb-ink-title">{t('users.profile.active_listings')}</h2>
                      <p className="mt-1 text-qb-body text-qb-ink-label">{tPlural('users.profile.ads_available', profile.ads_count, locale)}</p>
                    </div>
                    <SellerSortMenu value={adsState.sort} onChange={adsState.setSort} />
                  </div>
                  <SellerListings userId={profile.id} sellerName={name} layout="rows" query={adsState.sortQuery} />
                </div>
              }
              reviews={
                <SellerReviews userId={profile.id} ratingAvg={profile.rating_avg} ratingCount={profile.rating_count} titleHidden />
              }
            />
          </div>
        </div>
      </div>
    </main>
  );
}
