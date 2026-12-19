import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/api/orders', () => ({
  getOrder: vi.fn(),
  getOrderHistory: vi.fn(),
  createOrderReview: vi.fn(),
  confirmReceipt: vi.fn(),
}));

import { confirmReceipt, createOrderReview, getOrder, getOrderHistory } from '@/lib/api/orders';
import type { OrderHistoryEntry } from '@/lib/api/commerce-types';
import type { User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { buildOrder } from '@/lib/orders/test-fixtures';
import { useAuthStore } from '@/store/auth';

import { withPayments } from '@/components/features/test-helpers';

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
  vi.mocked(getOrderHistory).mockResolvedValue([]);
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

const entry = (overrides: Partial<OrderHistoryEntry>): OrderHistoryEntry => ({
  id: 'h-1',
  subject: 'purchase_request',
  from_status: null,
  to_status: 'pending',
  actor_role: 'buyer',
  reason: null,
  created_at: '2026-10-04T09:00:00Z',
  ...overrides,
});

describe('OrderDetailView history', () => {
  it('shows each step of the deal with who did it and why, from the buyer\'s side', async () => {
    vi.mocked(getOrder).mockResolvedValue(completed);
    vi.mocked(getOrderHistory).mockResolvedValue([
      entry({ id: 'h-1' }),
      entry({ id: 'h-2', from_status: 'pending', to_status: 'accepted', actor_role: 'seller' }),
      entry({ id: 'h-3', subject: 'order', from_status: 'created', to_status: 'cancelled', actor_role: 'system', reason: 'ad_sold' }),
    ]);
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    const panel = await screen.findByRole('region', { name: 'Activity' });
    expect(within(panel).getByText('Purchase request: Pending')).toBeInTheDocument();
    expect(within(panel).getByText(/^You · /)).toBeInTheDocument();
    expect(within(panel).getByText('Purchase request: Accepted')).toBeInTheDocument();
    expect(within(panel).getByText(/^The seller · /)).toBeInTheDocument();
    expect(within(panel).getByText(/^Automatic · /)).toBeInTheDocument();
    expect(within(panel).getByText('Reason: The ad was sold')).toBeInTheDocument();
  });

  it('shows the plain timeline only when the order has no history yet', async () => {
    vi.mocked(getOrder).mockResolvedValue(completed);
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    expect(await screen.findByRole('region', { name: 'Order progress' })).toBeInTheDocument();
    await waitFor(() => expect(getOrderHistory).toHaveBeenCalled());
    expect(screen.queryByRole('region', { name: 'Activity' })).toBeNull();
  });
});

describe('OrderDetailView receipt confirmation', () => {
  it('lets the buyer say the item arrived and then shows the date instead of the button', async () => {
    const received = { ...completed, buyer_received_at: '2026-10-06T08:00:00Z' };
    vi.mocked(getOrder).mockResolvedValue(completed);
    vi.mocked(confirmReceipt).mockResolvedValue(received);
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    await userEvent.click(await screen.findByRole('button', { name: 'I received it' }));

    await waitFor(() => expect(confirmReceipt).toHaveBeenCalledWith(completed.id, expect.any(String)));
    expect(await screen.findByText(/^You confirmed receipt on /)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'I received it' })).toBeNull();
  });

  it('tells the seller that the buyer confirmed receipt, without a button', async () => {
    vi.mocked(getOrder).mockResolvedValue({
      ...completed,
      viewer_role: 'seller',
      can_review: false,
      buyer_received_at: '2026-10-06T08:00:00Z',
    });
    renderWithClient(<OrderDetailView orderId={completed.id} />);

    expect(await screen.findByText(/^The buyer confirmed receipt on /)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'I received it' })).toBeNull();
  });
});

describe('OrderDetailView payments switch', () => {
  const soldOrder = buildOrder({
    status: 'completed',
    viewer_role: 'seller',
    completed_at: '2026-10-05T10:00:00Z',
    commission: { rate: '5.00', amount: '77.50' },
  });

  it('shows the seller the commission and the wallet link while payments are on', async () => {
    vi.mocked(getOrder).mockResolvedValue(soldOrder);
    renderWithClient(withPayments(<OrderDetailView orderId={soldOrder.id} />, true));

    expect(await screen.findByText(/Q Bazaar commission/)).toBeInTheDocument();
    expect(screen.getByText('QAR 77.50')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Go to wallet' })).toHaveAttribute('href', '/account/wallet');
  });

  it('shows no commission, fee or wallet line while payments are off, and keeps the total', async () => {
    vi.mocked(getOrder).mockResolvedValue(soldOrder);
    renderWithClient(withPayments(<OrderDetailView orderId={soldOrder.id} />, false));

    expect(await screen.findByText('Cash at handover')).toBeInTheDocument();
    expect(screen.getAllByText('QAR 1,550.00').length).toBeGreaterThan(0);
    expect(screen.queryByText(/commission/i)).toBeNull();
    expect(screen.queryByText('QAR 77.50')).toBeNull();
    expect(screen.queryByRole('link', { name: 'Go to wallet' })).toBeNull();
  });
});
