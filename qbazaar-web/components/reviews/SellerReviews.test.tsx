import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/users', () => ({ getUserReviews: vi.fn() }));

import { getUserReviews } from '@/lib/api/users';
import type { PaginatedEnvelope, Review } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';

import { SellerReviews } from './SellerReviews';

let queryClient: QueryClient;

function wrapper({ children }: { children: ReactNode }) {
  return <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>;
}

function review(index: number): Review {
  return {
    id: `rev-${index}`,
    rating: (index % 5) + 1,
    comment: `Comment ${index}`,
    created_at: '2026-10-01T10:00:00Z',
    reviewer: { id: `buyer-${index}`, full_name: `Buyer ${index}`, avatar_url: null },
  };
}

function page(currentPage: number, lastPage: number, rows: Review[]): PaginatedEnvelope<Review> {
  return {
    data: rows,
    meta: { current_page: currentPage, last_page: lastPage, per_page: 15, total: 16 },
  } as PaginatedEnvelope<Review>;
}

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
});

describe('SellerReviews', () => {
  it('shows its "Reviews" heading', () => {
    render(<SellerReviews userId="u1" ratingAvg={0} ratingCount={0} />, { wrapper });

    const heading = screen.getByRole('heading', { name: 'Reviews' });
    expect(heading).not.toHaveClass('sr-only');
    expect(screen.getByRole('region', { name: 'Reviews' })).toBeInTheDocument();
    expect(screen.getByText('No reviews have been published yet.')).toHaveClass('mt-4');
    expect(getUserReviews).not.toHaveBeenCalled();
  });

  it('keeps the heading for screen readers only under a "Reviews" tab', () => {
    render(<SellerReviews userId="u1" ratingAvg={0} ratingCount={0} titleHidden />, { wrapper });

    expect(screen.getByRole('heading', { name: 'Reviews' })).toHaveClass('sr-only');
    expect(screen.getByRole('region', { name: 'Reviews' })).toBeInTheDocument();
    // Nothing visible above the note, so it needs no gap.
    expect(screen.getByText('No reviews have been published yet.')).not.toHaveClass('mt-4');
  });

  it("shows the seller's rating with its stars and count", async () => {
    vi.mocked(getUserReviews).mockResolvedValue(page(1, 1, [review(1)]));
    render(<SellerReviews userId="u1" ratingAvg={4.46} ratingCount={12} />, { wrapper });

    expect(screen.getByText('4.5')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: '4.5 out of 5' })).toBeInTheDocument();
    expect(screen.getByText('12 reviews')).toBeInTheDocument();
    expect(await screen.findByText('Buyer 1')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Show more' })).toBeNull();
  });

  it('shows 15 reviews, then the next page under "Show more"', async () => {
    const first = Array.from({ length: 15 }, (_, index) => review(index + 1));
    vi.mocked(getUserReviews).mockImplementation(async (_id, pageNumber = 1) =>
      pageNumber === 1 ? page(1, 2, first) : page(2, 2, [review(16)]),
    );
    render(<SellerReviews userId="u1" ratingAvg={4} ratingCount={16} />, { wrapper });

    const list = await screen.findByRole('list');
    expect(within(list).getAllByRole('listitem')).toHaveLength(15);
    expect(getUserReviews).toHaveBeenCalledWith('u1', 1);

    await userEvent.click(screen.getByRole('button', { name: 'Show more' }));

    await waitFor(() => expect(within(list).getAllByRole('listitem')).toHaveLength(16));
    expect(getUserReviews).toHaveBeenLastCalledWith('u1', 2);
    expect(screen.getByText('Comment 16')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Show more' })).toBeNull();
  });

  it('says "Show more" in Arabic', async () => {
    setClientLocale('ar');
    vi.mocked(getUserReviews).mockResolvedValue(page(1, 2, [review(1)]));
    render(<SellerReviews userId="u1" ratingAvg={4} ratingCount={16} />, { wrapper });

    expect(await screen.findByRole('button', { name: 'عرض المزيد' })).toBeInTheDocument();
  });
});
