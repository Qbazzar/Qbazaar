import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const push = vi.fn();
const markRead = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push }) }));
vi.mock('@/lib/queries/notifications', () => ({
  useNotificationsQuery: vi.fn(),
  useMarkNotificationReadMutation: () => ({ mutate: markRead }),
  useMarkAllNotificationsReadMutation: () => ({ mutate: vi.fn(), isPending: false }),
}));

import type { Notification } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useNotificationsQuery } from '@/lib/queries/notifications';

import { StarIcon } from '@/components/design-system/icons';
import { withPayments } from '@/components/features/test-helpers';

import { NotificationsPopover } from './NotificationsPopover';

/** The seller's notice of a new review, as `OrderActivityNotification(REVIEW_RECEIVED)` stores it. */
const reviewReceived: Notification = {
  id: 'n-1',
  type: 'order_activity',
  category: 'order.review_received',
  title: 'New review on your sale',
  body: 'The buyer rated you 4/5 for "200 L aquarium with fish".',
  cta_url: '/account/orders/01m48bfd0zgytmt8wt5j29a0qr',
  icon: 'star',
  read_at: null,
  created_at: '2026-12-02T10:00:00Z',
};

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  vi.mocked(useNotificationsQuery).mockReturnValue({ data: { data: [reviewReceived] }, isLoading: false } as never);
});

describe('NotificationsPopover', () => {
  it('draws the star of a new review at once and opens the order', async () => {
    const { container } = render(<NotificationsPopover />);

    const star = render(<StarIcon />).container.querySelector('svg')?.innerHTML;
    expect(star).toBeTruthy();
    expect(container.innerHTML).toContain(star);
    await userEvent.click(screen.getByRole('button', { name: /New review on your sale/ }));

    expect(markRead).toHaveBeenCalledWith('n-1');
    expect(push).toHaveBeenCalledWith('/account/orders/01m48bfd0zgytmt8wt5j29a0qr');
  });

  const row = (cta_url: string | null): Notification => ({ ...reviewReceived, cta_url, read_at: '2026-12-02T11:00:00Z' });
  const openFirst = async (payments: boolean, cta_url: string | null) => {
    vi.mocked(useNotificationsQuery).mockReturnValue({ data: { data: [row(cta_url)] }, isLoading: false } as never);
    const view = render(withPayments(<NotificationsPopover />, payments));
    await userEvent.click(screen.getByRole('button', { name: /New review on your sale/ }));
    view.unmount();
  };

  it('opens a wallet link while payments are on', async () => {
    await openFirst(true, '/account/wallet/settlements');

    expect(push).toHaveBeenCalledWith('/account/wallet/settlements');
  });

  it('opens the notifications page for a wallet or promotions link while payments are off, so it never ends on a 404', async () => {
    await openFirst(false, '/account/wallet/settlements');
    await openFirst(false, '/account/promotions');

    expect(push).toHaveBeenCalledTimes(2);
    expect(push).toHaveBeenNthCalledWith(1, '/account/notifications');
    expect(push).toHaveBeenNthCalledWith(2, '/account/notifications');
  });

  it('opens nothing for a notification that never had a link', async () => {
    await openFirst(false, null);

    expect(push).not.toHaveBeenCalled();
  });

  it('opens the ad instead of its promote page while payments are off', async () => {
    await openFirst(false, '/account/ads/01J9/promote');

    expect(push).toHaveBeenCalledWith('/ads/01J9');
  });

  it('still opens an order while payments are off', async () => {
    await openFirst(false, '/account/orders/01J9');

    expect(push).toHaveBeenCalledWith('/account/orders/01J9');
  });
});
