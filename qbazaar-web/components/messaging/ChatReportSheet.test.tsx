import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), warning: vi.fn(), info: vi.fn() } }));
vi.mock('@/lib/api/reports', () => ({ submitReport: vi.fn() }));

import { renderWithClient } from '@/components/orders/test-utils';
import { submitReport } from '@/lib/api/reports';
import { setClientLocale } from '@/lib/i18n/locale';

import { ChatReportSheet } from './ChatReportSheet';

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
});

describe('ChatReportSheet', () => {
  it('lists the nine problems of the design with the first one picked, and no free text', () => {
    renderWithClient(<ChatReportSheet open onOpenChange={vi.fn()} peerId="user-2" />);

    expect(screen.getByRole('dialog', { name: 'Report' })).toBeInTheDocument();
    expect(screen.getByText('Select a problem to report')).toBeInTheDocument();
    const radios = screen.getAllByRole('radio');
    expect(radios).toHaveLength(9);
    expect(radios[0]).toBeChecked();
    expect(screen.getByRole('radio', { name: "The Problem Isn't Listed Here" })).not.toBeChecked();
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /close/i })).not.toBeInTheDocument();
  });

  it('announces the reference in a live region that was already there, and focuses the heading', async () => {
    vi.mocked(submitReport).mockResolvedValue({ id: 'r1', reference: 'R-7K2M9Q4X' } as never);
    renderWithClient(<ChatReportSheet open onOpenChange={vi.fn()} peerId="user-2" />);
    const region = within(screen.getByRole('dialog')).getByRole('status');
    expect(region).toBeEmptyDOMElement();

    await userEvent.click(screen.getByRole('button', { name: 'Submit Report' }));

    await waitFor(() => expect(region).toHaveTextContent('Your reference: R-7K2M9Q4X'));
    const reference = within(region).getByText('R-7K2M9Q4X');
    expect(reference.tagName).toBe('BDI');
    expect(reference).toHaveAttribute('dir', 'ltr');
    await waitFor(() => expect(screen.getByRole('heading', { name: 'We have received your report for review under the platform rules.' })).toHaveFocus());
  });

  it('files the picked problem under the closest API category and shows the reference of the report', async () => {
    vi.mocked(submitReport).mockResolvedValue({ id: 'r1', reference: 'R-7K2M9Q4X' } as never);
    const onOpenChange = vi.fn();
    renderWithClient(<ChatReportSheet open onOpenChange={onOpenChange} peerId="user-2" />);

    await userEvent.click(screen.getByRole('radio', { name: 'Harassment or Bullying' }));
    await userEvent.click(screen.getByRole('button', { name: 'Submit Report' }));

    await waitFor(() =>
      expect(submitReport).toHaveBeenCalledWith({
        target_type: 'user',
        target_id: 'user-2',
        category: 'offensive',
        description: 'Harassment or Bullying',
      }),
    );
    expect(await screen.findByText('R-7K2M9Q4X')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'View my reports' })).toHaveAttribute('href', '/account/reports');
    await userEvent.click(screen.getByRole('button', { name: 'Close' }));
    expect(onOpenChange).toHaveBeenCalledWith(false);
  });
});
