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

    expect(await screen.findByText('Reference R-7K2M9Q4X')).toBeInTheDocument();
    expect(screen.getByText('Pending review')).toBeInTheDocument();
    expect(screen.getByText(/Fraud/)).toBeInTheDocument();
    expect(screen.getByText('Reference R-AB12CD34')).toBeInTheDocument();
    expect(screen.getByText('Action taken')).toBeInTheDocument();
    expect(screen.getByText(/Spam/)).toBeInTheDocument();
  });

  it('tells the user when they have not sent any reports', async () => {
    vi.mocked(listMyReports).mockResolvedValue(page([]));
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByText('You have not sent any reports')).toBeInTheDocument();
  });

  it('shows an error message when the reports cannot be loaded', async () => {
    vi.mocked(listMyReports).mockRejectedValue(new ApiClientError({ status: 500, code: 'SERVER', messageKey: 'x', message: 'Boom' }));
    renderWithClient(<MyReportsClient />);

    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong, please retry');
  });
});
