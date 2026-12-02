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

    expect(container.querySelector('svg.lucide-star')).not.toBeNull();
    await userEvent.click(screen.getByRole('button', { name: /New review on your sale/ }));

    expect(markRead).toHaveBeenCalledWith('n-1');
    expect(push).toHaveBeenCalledWith('/account/orders/01m48bfd0zgytmt8wt5j29a0qr');
  });
});
