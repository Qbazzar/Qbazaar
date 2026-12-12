import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('./SellerListings', () => ({ SellerListings: () => null }));
vi.mock('./SellerAdFilters', () => ({ SellerFiltersCard: () => null, SellerFiltersSheet: () => null }));
vi.mock('./SellerSortMenu', () => ({ SellerSortMenu: () => null }));
vi.mock('./SellerTabs', () => ({ SellerTabs: () => null }));
vi.mock('./CompanyTabs', () => ({ CompanyTabs: () => null }));
vi.mock('./FollowButton', () => ({ FollowButton: () => null }));
vi.mock('./BlockUserButton', () => ({ BlockUserButton: () => null }));
vi.mock('./use-seller-ads-state', () => ({
  useSellerAdsState: () => ({ filters: {}, applyFilters: vi.fn(), resetFilters: vi.fn(), sort: 'newest', setSort: vi.fn(), sortQuery: {}, query: {}, filtered: false }),
}));
vi.mock('@/components/reports/ReportButton', () => ({ ReportButton: () => null }));
vi.mock('@/components/reviews/SellerReviews', () => ({ SellerReviews: () => null }));

import type { PublicUserProfile, User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useAuthStore } from '@/store/auth';

import { SellerProfileView } from './SellerProfileView';

function profile(accountType: 'individual' | 'business'): PublicUserProfile {
  return {
    id: 'seller-1',
    full_name: 'Mark Toro',
    account_type: accountType,
    avatar_url: null,
    ads_count: 3,
    followers_count: 2,
    rating_avg: 0,
    rating_count: 0,
    joined_at: '2020-01-08T00:00:00Z',
    is_following: false,
    business_profile: null,
  } as unknown as PublicUserProfile;
}

beforeEach(() => {
  setClientLocale('en');
  useAuthStore.setState({ user: { id: 'viewer' } as User, accessToken: 'AT', isHydrated: true });
});

describe('SellerProfileView message button', () => {
  it('takes a private seller page visitor to the messages page like the design', () => {
    render(<SellerProfileView profile={profile('individual')} locale="en" viewerStateKnown defaultTab="ads" />);

    expect(screen.getByRole('link', { name: 'Send Message' })).toHaveAttribute('href', '/account/messages');
  });

  it('takes a company page visitor to the messages page like the design', () => {
    render(<SellerProfileView profile={profile('business')} locale="en" viewerStateKnown defaultTab="ads" />);

    expect(screen.getByRole('link', { name: 'Message' })).toHaveAttribute('href', '/account/messages');
  });
});
