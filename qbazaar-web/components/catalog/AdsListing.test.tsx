import type { ImgHTMLAttributes, ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const navigation = vi.hoisted(() => ({ search: '' }));

vi.mock('next/navigation', () => ({
  useRouter: () => ({ push: vi.fn(), replace: vi.fn() }),
  usePathname: () => '/ads',
  useSearchParams: () => new URLSearchParams(navigation.search),
}));
vi.mock('next/image', () => ({
  default: ({ fill, ...props }: ImgHTMLAttributes<HTMLImageElement> & { fill?: boolean }) => <img data-fill={fill} {...props} />,
}));
vi.mock('@/components/ads/FavoriteButton', () => ({ FavoriteButton: () => <button type="button">Save</button> }));
vi.mock('@/components/search/SaveSearchButton', () => ({ SaveSearchButton: () => null }));
vi.mock('./CategoryActions', () => ({ CategoryActions: () => null }));
vi.mock('@/lib/api/ads', () => ({ listAds: vi.fn() }));
vi.mock('@/lib/queries/categories', () => ({ useCategoryTreeQuery: vi.fn(), useCategoryStatsQuery: vi.fn() }));
vi.mock('@/lib/queries/locations', () => ({ useQatarLocationsQuery: vi.fn() }));

import { listAds } from '@/lib/api/ads';
import { setClientLocale } from '@/lib/i18n/locale';
import { useCategoryStatsQuery, useCategoryTreeQuery } from '@/lib/queries/categories';
import { useQatarLocationsQuery } from '@/lib/queries/locations';
import type { AdSummary, CategoryNode, PaginatedResponse } from '@/lib/api/types';

import { AdsListing } from './AdsListing';

const cars = { id: 'cat-cars', slug: 'cars', name: { en: 'Cars', ar: 'سيارات' }, children: [] } as unknown as CategoryNode;

function lookup<T>(data: T | undefined, state: { isPending?: boolean; isError?: boolean } = {}) {
  return { data, isPending: state.isPending ?? data === undefined, isError: state.isError ?? false, refetch: vi.fn() } as never;
}

function page(total: number, lastPage = 1): PaginatedResponse<AdSummary> {
  return { data: [], meta: { current_page: 1, last_page: lastPage, per_page: 20, total } } as unknown as PaginatedResponse<AdSummary>;
}

function renderListing() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  return render(<AdsListing heading={(selected) => ({ title: selected ? 'Cars' : 'All ads', breadcrumb: [] })} />, { wrapper });
}

describe('AdsListing', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.clearAllMocks();
    navigation.search = '';
    vi.mocked(useCategoryTreeQuery).mockReturnValue(lookup([cars]));
    vi.mocked(useQatarLocationsQuery).mockReturnValue(lookup([]));
    vi.mocked(useCategoryStatsQuery).mockReturnValue(lookup(undefined));
    vi.mocked(listAds).mockResolvedValue(page(3));
  });

  it('holds the feed until a category slug of the URL resolves, then filters by its id', async () => {
    navigation.search = 'category=cars';
    vi.mocked(useCategoryTreeQuery).mockReturnValue(lookup(undefined, { isPending: true }));
    const { rerender } = renderListing();

    expect(listAds).not.toHaveBeenCalled();

    vi.mocked(useCategoryTreeQuery).mockReturnValue(lookup([cars]));
    rerender(<AdsListing heading={(selected) => ({ title: selected ? 'Cars' : 'All ads', breadcrumb: [] })} />);

    await waitFor(() => expect(listAds).toHaveBeenCalledWith(expect.objectContaining({ category_id: 'cat-cars' })));
    expect(listAds).toHaveBeenCalledTimes(1);
    expect(listAds).not.toHaveBeenCalledWith(expect.objectContaining({ per_page: expect.anything() }));
  });

  it('shows the empty state with a reset, not the unfiltered feed, for an unknown slug', () => {
    navigation.search = 'category=boats';
    renderListing();

    expect(screen.getByText('No ads here yet.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Reset filters' })).toBeInTheDocument();
    expect(listAds).not.toHaveBeenCalled();
  });

  it('offers a retry instead of the feed when the category tree fails', () => {
    navigation.search = 'category=cars';
    vi.mocked(useCategoryTreeQuery).mockReturnValue(lookup(undefined, { isPending: false, isError: true }));
    renderListing();

    expect(screen.getByText('We couldn’t load the ads. Please try again.').closest('[role="alert"]')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Retry' })).toBeInTheDocument();
    expect(listAds).not.toHaveBeenCalled();
  });

  it('announces how many ads matched once the feed settles', async () => {
    renderListing();

    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('3 results'));
  });

  it('never links past the last page the feed serves', async () => {
    vi.mocked(listAds).mockResolvedValue(page(20_000, 1_000));
    renderListing();

    expect(await screen.findByRole('link', { name: 'Last page' })).toHaveAttribute('href', '/ads?page=250');
  });

  it('sends the catalog filters of the URL, and only those that are set', async () => {
    navigation.search = 'category=cars&q=sedan&ad_type=wanted&seller_type=business&shipping=delivery&condition=used&buy_now=true&cf=%7B%22year%22%3A%7B%22min%22%3A2015%7D%7D';
    const withYear = { ...cars, custom_fields: [{ key: 'year', type: 'number', label: { en: 'Year', ar: 'السنة' } }] } as unknown as CategoryNode;
    vi.mocked(useCategoryTreeQuery).mockReturnValue(lookup([withYear]));
    renderListing();

    await waitFor(() =>
      expect(listAds).toHaveBeenCalledWith({
        category_id: 'cat-cars',
        q: 'sedan',
        ad_type: 'wanted',
        seller_type: 'business',
        shipping: 'delivery',
        condition: 'used',
        buy_now: true,
        custom_fields: { year: { min: 2015 } },
        page: 1,
      }),
    );
  });

  it('counts the filter options from meta.facets of the response', async () => {
    vi.mocked(listAds).mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 9,
        facets: { ad_type: { offering: 8, wanted: 1 }, shipping: {}, seller_type: { private: 5, business: 4 }, buy_now: { true: 2 }, condition: {} },
      },
    } as unknown as PaginatedResponse<AdSummary>);
    renderListing();

    expect((await screen.findAllByRole('radio', { name: 'Dealer (4)' })).length).toBeGreaterThan(0);
    expect(screen.getAllByRole('checkbox', { name: 'Buy Now (2)' }).length).toBeGreaterThan(0);
    // A timed-out count arrives as {}: no number, never 0.
    expect(screen.getAllByRole('radio', { name: 'Shipping Available' }).length).toBeGreaterThan(0);
  });

  it('offers the search words on a category page as a filter that "Clear Filters" clears', async () => {
    navigation.search = 'q=sedan';
    renderListing();

    expect((await screen.findAllByRole('button', { name: 'Remove “sedan”' })).length).toBeGreaterThan(0);
  });

  it('keeps the counts of the previous result set off the panel while new filters load', async () => {
    const facets = { ad_type: {}, shipping: {}, seller_type: { business: 4 }, buy_now: {}, condition: {} };
    vi.mocked(listAds).mockResolvedValueOnce({ ...page(3), meta: { ...page(3).meta, facets } } as never);
    const { rerender } = renderListing();
    expect((await screen.findAllByRole('radio', { name: 'Dealer (4)' })).length).toBeGreaterThan(0);

    vi.mocked(listAds).mockReturnValue(new Promise(() => undefined));
    navigation.search = 'condition=used';
    rerender(<AdsListing heading={(selected) => ({ title: selected ? 'Cars' : 'All ads', breadcrumb: [] })} />);

    await waitFor(() => expect(screen.queryByRole('radio', { name: 'Dealer (4)' })).not.toBeInTheDocument());
    expect(screen.getAllByRole('radio', { name: 'Dealer' }).length).toBeGreaterThan(0);
  });

  it('drops reversed ranges and fields the category does not have before it asks the API', async () => {
    navigation.search = `price_min=900&price_max=100&cf=${encodeURIComponent(JSON.stringify({ make: 'bmw', year: { min: 2020, max: 2010 } }))}`;
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>;
    render(<AdsListing category={{ id: 'cat-cars', slug: 'cars' }} heading={() => ({ title: 'Cars', breadcrumb: [] })} />, { wrapper });

    await waitFor(() => expect(listAds).toHaveBeenCalled());
    const params = vi.mocked(listAds).mock.lastCall?.[0] as Record<string, unknown>;
    expect(params.price_min).toBeUndefined();
    expect(params.price_max).toBeUndefined();
    expect(params.custom_fields).toBeUndefined();
  });
});
