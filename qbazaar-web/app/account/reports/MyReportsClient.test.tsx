import { screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/reports', () => ({ listMyReports: vi.fn(), submitReport: vi.fn() }));

import { renderWithClient } from '@/components/orders/test-utils';
import { ApiClientError } from '@/lib/api/auth';
import { listMyReports } from '@/lib/api/reports';
import type { PaginatedResponse, Report, User } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { useAuthStore } from '@/store/auth';

import { MyReportsClient } from './MyReportsClient';

function report(overrides: Partial<Report>): Report {
  return {
    id: 'r1',
    reference: 'R-7K2M9Q4X',
    target_type: 'ad',
    target_id: 'ad-1',
    category: 'fraud',
    category_label: { ar: 'احتيال', en: 'Fraud' },
    description: null,
    status: 'pending',
    status_label: 'Pending review',
    outcome: null,
    closed_at: null,
    created_at: '2026-12-01T10:00:00Z',
    ...overrides,
  };
}

function page(reports: Report[]): PaginatedResponse<Report> {
  return {
    data: reports,
    meta: { current_page: 1, last_page: 1, per_page: 20, total: reports.length },
    links: { first: null, last: null, prev: null, next: null },
  };
}

beforeEach(() => {
  setClientLocale('en');
  useAuthStore.setState({ user: { id: 'me' } as User, accessToken: 'AT', isHydrated: true });
  vi.clearAllMocks();
});

describe('My reports page', () => {
  it('shows the reference, status and category of each report', async () => {
    vi.mocked(listMyReports).mockResolvedValue(
      page([
        report({}),
        report({ id: 'r2', reference: 'R-AB12CD34', category_label: { ar: 'مزعج', en: 'Spam' }, status: 'actioned', status_label: 'Action taken' }),
      ]),
    );
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByRole('heading', { name: 'Reference R-7K2M9Q4X' })).toBeInTheDocument();
    expect(screen.getByText('Pending review')).toBeInTheDocument();
    expect(screen.getByText(/Fraud/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Reference R-AB12CD34' })).toBeInTheDocument();
    expect(screen.getByText('R-AB12CD34').tagName).toBe('BDI');
    expect(screen.getByText('Action taken')).toBeInTheDocument();
    expect(screen.getByText(/Spam/)).toBeInTheDocument();
  });

  it('tolerates an unknown status, an unknown target and a missing category label', async () => {
    vi.mocked(listMyReports).mockResolvedValue(
      page([
        report({
          id: 'r3',
          status: 'escalated' as never,
          status_label: 'Escalated',
          target_type: 'review' as never,
          category_label: undefined as never,
        }),
        report({ id: 'r4', reference: 'R-NOLABEL1', status: 'escalated' as never, status_label: '' }),
      ]),
    );
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByText('Escalated')).toBeInTheDocument();
    expect(screen.getByText('escalated')).toBeInTheDocument();
    expect(screen.queryByText(/reports\.mine\.target/)).not.toBeInTheDocument();
    // The category falls back to its own translation, and the unknown target adds nothing before it.
    expect(screen.getByText('Fraud')).toBeInTheDocument();
  });

  it('asks the API for the page number only', async () => {
    vi.mocked(listMyReports).mockResolvedValue(page([]));
    renderWithClient(<MyReportsClient />);

    await screen.findByText('You have not sent any reports');
    expect(listMyReports).toHaveBeenCalledWith({ page: 1 });
  });

  it('tells the user when they have not sent any reports', async () => {
    vi.mocked(listMyReports).mockResolvedValue(page([]));
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByText('You have not sent any reports')).toBeInTheDocument();
  });

  it('shows an error message when the reports cannot be loaded', async () => {
    vi.mocked(listMyReports).mockRejectedValue(new ApiClientError({ status: 500, code: 'SERVER', messageKey: 'x', message: 'Boom' }));
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByRole('alert')).toHaveTextContent('This information could not be loaded right now. Try again.');
  });
});
