import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/api/orders', () => ({
  confirmHandover: vi.fn(),
  cancelOrder: vi.fn(),
  reportOrderProblem: vi.fn(),
  createOrderReview: vi.fn(),
  confirmReceipt: vi.fn(),
}));

import { toast } from '@/lib/toast';

import { ApiClientError } from '@/lib/api/auth';
import { cancelOrder, confirmHandover, confirmReceipt, createOrderReview, reportOrderProblem } from '@/lib/api/orders';
import { setClientLocale } from '@/lib/i18n/locale';
import { buildOrder } from '@/lib/orders/test-fixtures';
import { orderKeys } from '@/lib/queries/orders';
import { userKeys } from '@/lib/queries/users';

import { withPayments } from '@/components/features/test-helpers';

import { OrderActionsBar } from './OrderActionsBar';
import { renderWithClient } from './test-utils';

const NOW = Date.parse('2026-10-06T12:00:00Z');

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
});

describe('OrderActionsBar', () => {
  it('lets the seller confirm the handover after reading what it means', async () => {
    const order = buildOrder({
      status: 'awaiting_handover',
      viewer_role: 'seller',
      awaiting_handover_at: '2026-10-05T10:00:00Z',
      commission: { rate: '5.00', amount: '77.50' },
    });
    vi.mocked(confirmHandover).mockResolvedValue({ ...order, status: 'completed' });
    renderWithClient(withPayments(<OrderActionsBar order={order} now={NOW} />));

    expect(screen.queryByRole('link', { name: 'Complete checkout' })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Confirm handover' }));
    const dialog = await screen.findByRole('dialog', { name: 'Confirm the handover?' });
    expect(dialog).toHaveTextContent('QAR 1,550.00');
    expect(dialog).toHaveTextContent('QAR 77.50');

    await userEvent.click(within(dialog).getByRole('button', { name: 'Yes, confirm handover' }));

    await waitFor(() => expect(confirmHandover).toHaveBeenCalledWith(order.id, expect.any(String)));
    expect(toast.success).toHaveBeenCalledWith('Handover confirmed. The order is completed.');
  });

  it('asks the seller to confirm the handover without a commission while payments are off', async () => {
    const order = buildOrder({
      status: 'awaiting_handover',
      viewer_role: 'seller',
      awaiting_handover_at: '2026-10-05T10:00:00Z',
      commission: { rate: '5.00', amount: '77.50' },
    });
    renderWithClient(withPayments(<OrderActionsBar order={order} now={NOW} />, false));

    await userEvent.click(screen.getByRole('button', { name: 'Confirm handover' }));
    const dialog = await screen.findByRole('dialog', { name: 'Confirm the handover?' });

    expect(dialog).toHaveTextContent('QAR 1,550.00');
    expect(dialog).not.toHaveTextContent('77.50');
    expect(dialog).not.toHaveTextContent(/commission/i);
  });

  it('lets the buyer report a problem inside the window, with a real reason', async () => {
    const order = buildOrder({ status: 'completed', report_problem_until: '2026-10-07T12:00:00Z' });
    vi.mocked(reportOrderProblem).mockResolvedValue({ ...order, status: 'disputed' });
    renderWithClient(<OrderActionsBar order={order} now={NOW} />);

    await userEvent.click(screen.getByRole('button', { name: 'Report a problem' }));
    const dialog = await screen.findByRole('dialog', { name: 'Report a problem' });
    await userEvent.type(within(dialog).getByRole('textbox'), 'Broken');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send report' }));
    expect(await within(dialog).findByText('Write at least 10 characters.')).toBeInTheDocument();
    expect(reportOrderProblem).not.toHaveBeenCalled();

    await userEvent.type(within(dialog).getByRole('textbox'), ' glass on arrival');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send report' }));

    await waitFor(() => expect(reportOrderProblem).toHaveBeenCalledWith(order.id, 'Broken glass on arrival', expect.any(String)));
  });

  it('cancels an open order with an optional reason', async () => {
    const order = buildOrder({ status: 'created' });
    vi.mocked(cancelOrder).mockResolvedValue({ ...order, status: 'cancelled' });
    renderWithClient(<OrderActionsBar order={order} now={NOW} />);

    expect(screen.getByRole('link', { name: 'Complete checkout' })).toHaveAttribute('href', `/checkout/${order.id}`);
    await userEvent.click(screen.getByRole('button', { name: 'Cancel order' }));
    const dialog = await screen.findByRole('dialog', { name: 'Cancel this order?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Cancel order' }));

    await waitFor(() => expect(cancelOrder).toHaveBeenCalledWith(order.id, null, expect.any(String)));
  });

  describe('confirming receipt', () => {
    const completed = { status: 'completed' as const, completed_at: '2026-10-05T10:00:00Z' };

    it('lets the buyer of a completed order say "I received it" with an idempotency key', async () => {
      const order = buildOrder(completed);
      vi.mocked(confirmReceipt).mockResolvedValue({ ...order, buyer_received_at: '2026-10-06T08:00:00Z' });
      renderWithClient(<OrderActionsBar order={order} now={NOW} />);

      await userEvent.click(screen.getByRole('button', { name: 'I received it' }));

      await waitFor(() => expect(confirmReceipt).toHaveBeenCalledWith(order.id, expect.any(String)));
      expect(toast.success).toHaveBeenCalledWith('Thanks, we noted that you received the item.');
      expect(await screen.findByRole('status')).toHaveTextContent('Thanks, we noted that you received the item.');
    });

    it('marks the button busy while the confirmation is on its way', async () => {
      const order = buildOrder(completed);
      vi.mocked(confirmReceipt).mockReturnValue(new Promise(() => {}));
      renderWithClient(<OrderActionsBar order={order} now={NOW} />);

      await userEvent.click(screen.getByRole('button', { name: 'I received it' }));

      await waitFor(() => expect(screen.getByRole('button', { name: 'I received it' })).toHaveAttribute('aria-busy', 'true'));
    });

    it.each([
      ['already confirmed', buildOrder({ ...completed, buyer_received_at: '2026-10-06T08:00:00Z' })],
      ['seen by the seller', buildOrder({ ...completed, viewer_role: 'seller' })],
      ['cancelled', buildOrder({ status: 'cancelled' })],
      ['disputed', buildOrder({ status: 'disputed' })],
      ['settled by the platform', buildOrder({ ...completed, completed_by: 'platform' })],
    ])('does not offer it when the order is %s', (_label, order) => {
      renderWithClient(<OrderActionsBar order={order} now={NOW} />);

      expect(screen.queryByRole('button', { name: 'I received it' })).toBeNull();
    });
  });

  describe('rating the seller', () => {
    const completed = { status: 'completed' as const, completed_at: '2026-10-05T10:00:00Z' };
    const review = { id: 'rev-1', rating: 4, comment: 'Smooth handover', created_at: '2026-10-06T12:00:00Z' };

    async function openAndRate(stars: string, rate = 'Rate the seller') {
      await userEvent.click(screen.getByRole('button', { name: rate }));
      const dialog = await screen.findByRole('dialog', { name: rate });
      await userEvent.click(within(dialog).getByRole('radio', { name: stars }));
      return dialog;
    }

    it('shows "Rate the seller" only when the order says the buyer can review', () => {
      const { unmount } = renderWithClient(<OrderActionsBar order={buildOrder({ ...completed, can_review: true })} now={NOW} />);
      expect(screen.getByRole('button', { name: 'Rate the seller' })).toBeInTheDocument();
      unmount();

      // Reviewed already, or the seller: the API says no.
      const { container } = renderWithClient(
        <OrderActionsBar order={buildOrder({ ...completed, can_review: false, review, buyer_received_at: '2026-10-06T11:00:00Z' })} now={NOW} />,
      );
      expect(screen.queryByRole('button', { name: 'Rate the seller' })).toBeNull();
      expect(container).toBeEmptyDOMElement();
    });

    it('asks for a rating, then sends it with the comment and an idempotency key and keeps the answer', async () => {
      const order = buildOrder({ ...completed, can_review: true });
      const reviewed = { ...order, review, can_review: false };
      vi.mocked(createOrderReview).mockResolvedValue(reviewed);
      const { client } = renderWithClient(<OrderActionsBar order={order} now={NOW} />);
      client.setQueryData(userKeys.reviews('seller-1'), { pages: [], pageParams: [] });

      await userEvent.click(screen.getByRole('button', { name: 'Rate the seller' }));
      const dialog = await screen.findByRole('dialog', { name: 'Rate the seller' });
      await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));
      expect(within(dialog).getByRole('alert')).toHaveTextContent('Choose a rating first');
      expect(createOrderReview).not.toHaveBeenCalled();

      await userEvent.click(within(dialog).getByRole('radio', { name: '4 of 5 stars' }));
      await userEvent.type(within(dialog).getByRole('textbox'), '  Smooth handover  ');
      await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));

      await waitFor(() =>
        expect(createOrderReview).toHaveBeenCalledWith(order.id, { rating: 4, comment: 'Smooth handover' }, expect.any(String)),
      );
      expect(vi.mocked(createOrderReview).mock.calls[0][2]).not.toBe('');
      await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
      expect(toast.success).toHaveBeenCalledWith('Thanks, your review was sent');
      expect(client.getQueryData(orderKeys.detail(order.id))).toEqual(reviewed);
      // The seller's rating and reviews list refetch.
      expect(client.getQueryState(userKeys.reviews('seller-1'))?.isInvalidated).toBe(true);
    });

    it('sends no comment when the box is left empty', async () => {
      const order = buildOrder({ ...completed, can_review: true });
      vi.mocked(createOrderReview).mockResolvedValue({ ...order, review: { ...review, comment: null }, can_review: false });
      renderWithClient(<OrderActionsBar order={order} now={NOW} />);

      const dialog = await openAndRate('5 of 5 stars');
      await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));

      await waitFor(() => expect(createOrderReview).toHaveBeenCalledWith(order.id, { rating: 5, comment: null }, expect.any(String)));
    });

    it.each([
      ['en', 'REVIEW_001', 403, 'You can rate the seller once the order is completed'],
      ['en', 'REVIEW_002', 422, 'You have already rated this order'],
      ['en', 'REVIEW_003', 422, "You can't rate yourself"],
      ['ar', 'REVIEW_001', 403, 'يمكنك تقييم البائع بعد اكتمال الطلب'],
      ['ar', 'REVIEW_002', 422, 'لقد قيّمت هذا الطلب من قبل'],
      ['ar', 'REVIEW_003', 422, 'لا يمكنك تقييم نفسك'],
    ] as const)('(%s) explains the %s refusal, closes and refreshes the order', async (locale, code, status, message) => {
      setClientLocale(locale);
      const order = buildOrder({ ...completed, can_review: true });
      vi.mocked(createOrderReview).mockRejectedValue(new ApiClientError({ status, code, messageKey: 'x', message: 'Refused' }));
      const { client } = renderWithClient(<OrderActionsBar order={order} now={NOW} />);
      client.setQueryData(orderKeys.detail(order.id), order);

      const ar = locale === 'ar';
      const dialog = await openAndRate(ar ? '4 من 5 نجوم' : '4 of 5 stars', ar ? 'قيّم البائع' : 'Rate the seller');
      await userEvent.click(within(dialog).getByRole('button', { name: ar ? 'إرسال التقييم' : 'Submit review' }));

      await waitFor(() => expect(toast.error).toHaveBeenCalledWith(message));
      await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
      expect(client.getQueryState(orderKeys.detail(order.id))?.isInvalidated).toBe(true);
    });

    it('keeps the dialog open on a network failure and retries with the same key', async () => {
      const order = buildOrder({ ...completed, can_review: true });
      vi.mocked(createOrderReview).mockRejectedValue(
        new ApiClientError({ status: 0, code: 'NETWORK_ERROR', messageKey: 'errors.network', message: 'offline' }),
      );
      renderWithClient(<OrderActionsBar order={order} now={NOW} />);

      const dialog = await openAndRate('3 of 5 stars');
      await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));
      await waitFor(() => expect(toast.error).toHaveBeenCalledWith('You seem to be offline. Check your connection and try again.'));
      await userEvent.click(within(dialog).getByRole('button', { name: 'Submit review' }));

      await waitFor(() => expect(createOrderReview).toHaveBeenCalledTimes(2));
      const [first, second] = vi.mocked(createOrderReview).mock.calls;
      expect(second[2]).toBe(first[2]);
      expect(screen.getByRole('dialog', { name: 'Rate the seller' })).toBeInTheDocument();
    });
  });

  it('renders nothing when the order needs no action from the viewer', () => {
    const { container } = renderWithClient(<OrderActionsBar order={buildOrder({ status: 'cancelled' })} now={NOW} />);

    expect(container).toBeEmptyDOMElement();
  });
});
