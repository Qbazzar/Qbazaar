import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const push = vi.fn();
const mutateAsync = vi.fn();
let sellerAds: Array<Record<string, unknown>> = [];

vi.mock('next/navigation', () => ({ useRouter: () => ({ push }) }));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), info: vi.fn(), success: vi.fn() } }));
vi.mock('@/lib/echo/client', () => ({ disconnectEcho: vi.fn() }));
vi.mock('@/lib/push/fcm', () => ({ disablePush: vi.fn() }));
vi.mock('@/lib/queries/messaging', () => ({
  useStartConversationMutation: () => ({ mutateAsync, isPending: false }),
}));
vi.mock('@/lib/queries/users', () => ({
  useUserAdsQuery: () => ({ data: { pages: [{ data: sellerAds }] } }),
}));
vi.mock('./SellerListings', () => ({ SellerListings: () => null }));
vi.mock('./SellerAdFilters', () => ({ SellerFiltersCard: () => null, SellerFiltersSheet: () => null }));
vi.mock('./SellerSortMenu', () => ({ SellerSortMenu: () => null }));
vi.mock('./SellerTabs', () => ({ SellerTabs: () => null }));
vi.mock('./CompanyTabs', () => ({ CompanyTabs: () => null }));
vi.mock('./FollowButton', () => ({ FollowButton: () => null }));
vi.mock('./BlockUserButton', () => ({
  BlockUserButton: ({ onBlocked }: { onBlocked?: () => void }) => (
    <button type="button" onClick={onBlocked}>
      Block seller
    </button>
  ),
}));
vi.mock('./use-seller-ads-state', () => ({
  useSellerAdsState: () => ({ filters: {}, applyFilters: vi.fn(), resetFilters: vi.fn(), sort: 'newest', setSort: vi.fn(), sortQuery: {}, query: {}, filtered: false }),
}));
vi.mock('@/components/reports/ReportButton', () => ({ ReportButton: () => null }));
vi.mock('@/components/reviews/SellerReviews', () => ({ SellerReviews: () => null }));

import type { PublicUserProfile, User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useAuthStore } from '@/store/auth';

import { SellerProfileView } from './SellerProfileView';

function profile(accountType: 'private' | 'business'): PublicUserProfile {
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

const oldAd = { id: 'ad-old', status: 'active', published_at: '2026-01-01T00:00:00Z', created_at: '2026-01-01T00:00:00Z' };
const newAd = { id: 'ad-new', status: 'active', published_at: '2026-03-01T00:00:00Z', created_at: '2026-03-01T00:00:00Z' };
const soldAd = { id: 'ad-sold', status: 'sold', published_at: '2026-05-01T00:00:00Z', created_at: '2026-05-01T00:00:00Z' };

function signIn(id = 'viewer') {
  useAuthStore.setState({ user: { id, phone_verified: true } as User, accessToken: 'AT', isHydrated: true });
}

function renderView(type: 'private' | 'business' = 'private') {
  return render(<SellerProfileView profile={profile(type)} locale="en" viewerStateKnown defaultTab="ads" />);
}

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  sellerAds = [];
  signIn();
});

describe('the message button on a seller page', () => {
  it('opens the messages page when the seller has no active ad', () => {
    sellerAds = [soldAd];
    renderView();

    expect(screen.getByRole('link', { name: 'Send Message' })).toHaveAttribute('href', '/account/messages');
  });

  it('starts the chat about the seller\'s newest active ad and opens that thread', async () => {
    sellerAds = [oldAd, soldAd, newAd];
    mutateAsync.mockResolvedValue({ id: 'conv-9' });
    renderView();

    await userEvent.click(screen.getByRole('button', { name: 'Send Message' }));

    await waitFor(() => expect(push).toHaveBeenCalledWith('/account/messages?c=conv-9'));
    expect(mutateAsync).toHaveBeenCalledWith('ad-new');
  });

  it('does the same on a company page', async () => {
    sellerAds = [newAd];
    mutateAsync.mockResolvedValue({ id: 'conv-3' });
    renderView('business');

    await userEvent.click(screen.getByRole('button', { name: 'Message' }));

    await waitFor(() => expect(push).toHaveBeenCalledWith('/account/messages?c=conv-3'));
  });

  it('sends a guest to login and back to the seller page', async () => {
    useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
    sellerAds = [newAd];
    renderView();

    await userEvent.click(screen.getByRole('button', { name: 'Send Message' }));

    expect(push).toHaveBeenCalledWith(`/login?from=${encodeURIComponent('/u/seller-1')}`);
    expect(mutateAsync).not.toHaveBeenCalled();
  });

  it('is not offered on your own profile', () => {
    signIn('seller-1');
    sellerAds = [newAd];
    renderView();

    expect(screen.queryByRole('button', { name: 'Send Message' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Send Message' })).not.toBeInTheDocument();
  });

  it('disappears once the viewer has blocked the seller', async () => {
    sellerAds = [newAd];
    renderView();

    await userEvent.click(screen.getByRole('button', { name: 'Block seller' }));

    expect(screen.queryByRole('button', { name: 'Send Message' })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Send Message' })).not.toBeInTheDocument();
  });
});
