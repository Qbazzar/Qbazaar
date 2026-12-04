import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/api/orders', () => ({ getOrder: vi.fn(), createOrderReview: vi.fn() }));

import { createOrderReview, getOrder } from '@/lib/api/orders';
import type { User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { buildOrder } from '@/lib/orders/test-fixtures';
import { useAuthStore } from '@/store/auth';

import { OrderDetailView } from './OrderDetailView';
import { renderWithClient } from './test-utils';

const completed = buildOrder({
  status: 'completed',
  awaiting_handover_at: '2026-10-04T12:00:00Z',
  completed_at: '2026-10-05T10:00:00Z',
  can_review: true,
});
const review = { id: 'rev-1', rating: 4, comment: 'Smooth handover', created_at: '2026-10-05T12:00:00Z' };

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  useAuthStore.setState({ user: { id: 'buyer-1' } as User, accessToken: 'AT', isHydrated: true });
});

describe('OrderDetailView reviews', () => {
  it('lets the buyer rate the seller and then shows the review in place of the button', async () => {
    vi.mocked(getOrder).mockResolvedValue(completed);
    vi.mocked(createOrderReview).mockResolvedValue({ ...completed, review, can_review: false });
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    await userEvent.click(await screen.findByRole('button', { name: 'Rate the seller' }));
    const dialog = await screen.findByRole('dialog', { name: 'Rate the seller' });
    await userEvent.click(within(dialog).getByRole('radio', { name: '4 of 5 stars' }));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));

    const panel = await screen.findByRole('region', { name: 'Your review' });
    expect(within(panel).getByRole('img', { name: '4 out of 5' })).toBeInTheDocument();
    expect(within(panel).getByText('Smooth handover')).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Rate the seller' })).toBeNull());
    // The order came back with the answer: no second fetch.
    expect(getOrder).toHaveBeenCalledTimes(1);
  });

  it('shows the seller the buyer\'s review, without a rate button', async () => {
    vi.mocked(getOrder).mockResolvedValue({ ...completed, viewer_role: 'seller', can_review: false, review });
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    const panel = await screen.findByRole('region', { name: "The buyer's review" });
    expect(within(panel).getByText('Smooth handover')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Rate the seller' })).toBeNull();
  });

  it('names the panel in Arabic for each side', async () => {
    setClientLocale('ar');
    vi.mocked(getOrder).mockResolvedValue({ ...completed, can_review: false, review });
    const { unmount } = renderWithClient(<OrderDetailView orderId={completed.id} />);
    expect(await screen.findByRole('region', { name: 'تقييمك' })).toBeInTheDocument();
    unmount();

    vi.mocked(getOrder).mockResolvedValue({ ...completed, viewer_role: 'seller', can_review: false, review });
    renderWithClient(<OrderDetailView orderId={completed.id} />);
    expect(await screen.findByRole('region', { name: 'تقييم المشتري' })).toBeInTheDocument();
  });

  it('shows no review panel while the order has none', async () => {
    vi.mocked(getOrder).mockResolvedValue({ ...completed, can_review: false });
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    expect(await screen.findByRole('region', { name: 'Order progress' })).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Your review' })).toBeNull();
  });
});
