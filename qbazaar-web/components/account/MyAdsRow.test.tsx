import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/ads', () => ({ markSold: vi.fn() }));

import { markSold } from '@/lib/api/ads';
import type { AdSummary } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { renderWithClient } from '@/components/orders/test-utils';

import { MyAdsRow } from './MyAdsRow';

const ad = {
  id: 'ad-1',
  title: 'Road bike',
  price: 900,
  price_type: 'fixed',
  currency: 'QAR',
  status: 'active',
  views_count: 3,
  favorites_count: 1,
  primary_image: null,
  location_slug: 'doha',
  category_slug: 'sports',
  published_at: null,
  created_at: '2026-10-01T10:00:00Z',
} as AdSummary;

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
});

describe('MyAdsRow mark as sold', () => {
  it('asks first and warns that open requests, offers and orders will be cancelled', async () => {
    renderWithClient(<MyAdsRow ad={ad} category="Sports" />);

    await userEvent.click(screen.getByRole('button', { name: 'Mark as sold' }));

    const dialog = await screen.findByRole('dialog', { name: 'Mark this ad as sold?' });
    expect(dialog).toHaveTextContent('will be cancelled, and the buyers will be told');
    expect(markSold).not.toHaveBeenCalled();
  });

  it('marks the ad as sold only after the seller confirms', async () => {
    vi.mocked(markSold).mockResolvedValue({ ...ad, status: 'sold' } as never);
    renderWithClient(<MyAdsRow ad={ad} category="Sports" />);

    await userEvent.click(screen.getByRole('button', { name: 'Mark as sold' }));
    const dialog = await screen.findByRole('dialog', { name: 'Mark this ad as sold?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yes, mark as sold' }));

    await waitFor(() => expect(markSold).toHaveBeenCalledWith('ad-1'));
  });

  it('leaves the ad alone when the seller backs out', async () => {
    renderWithClient(<MyAdsRow ad={ad} category="Sports" />);

    await userEvent.click(screen.getByRole('button', { name: 'Mark as sold' }));
    const dialog = await screen.findByRole('dialog', { name: 'Mark this ad as sold?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }));

    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Mark this ad as sold?' })).toBeNull());
    expect(markSold).not.toHaveBeenCalled();
  });
});
