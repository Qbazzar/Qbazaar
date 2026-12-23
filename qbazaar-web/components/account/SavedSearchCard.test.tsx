import { screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/queries/search', () => ({
  useDeleteSavedSearchMutation: () => ({ mutate: vi.fn(), isPending: false }),
  useSavedSearchAlertsMutation: () => ({ mutate: vi.fn(), isPending: false }),
}));

import type { SavedSearch } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { renderWithClient } from '@/components/orders/test-utils';

import { SavedSearchCard } from './SavedSearchCard';
import type { SlugLabels } from './useSlugLabels';

const labels: SlugLabels = { category: (slug) => slug ?? '', location: (slug) => slug ?? '' };

function search(alertsEnabled: boolean): SavedSearch {
  return {
    id: 's-1',
    name: 'Road bikes',
    query_params: {},
    alerts_enabled: alertsEnabled,
    created_at: '2026-10-01T10:00:00Z',
    updated_at: '2026-10-02T10:00:00Z',
  } as SavedSearch;
}

beforeEach(() => setClientLocale('en'));

describe('SavedSearchCard alerts switch', () => {
  it('shows the on state in green', () => {
    renderWithClient(<SavedSearchCard search={search(true)} labels={labels} />);

    const toggle = screen.getByRole('switch', { name: 'Notification on' });
    expect(toggle).toHaveAttribute('aria-checked', 'true');
    expect(toggle).toHaveClass('bg-qb-acct-alert-on-soft', 'text-qb-success');
    expect(toggle).not.toHaveClass('bg-qb-fill');
  });

  it('shows the off state in the neutral fill', () => {
    renderWithClient(<SavedSearchCard search={search(false)} labels={labels} />);

    const toggle = screen.getByRole('switch', { name: 'Notification off' });
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    expect(toggle).toHaveClass('bg-qb-fill', 'text-qb-breadcrumb');
    expect(toggle).not.toHaveClass('bg-qb-acct-alert-on-soft');
    expect(toggle).not.toHaveClass('text-qb-success');
  });
});
