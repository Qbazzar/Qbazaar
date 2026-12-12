import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import type { PlatformBankAccount } from '@/lib/api/commerce-types';
import { setClientLocale } from '@/lib/i18n/locale';
import { toast } from '@/lib/toast';

import { BankTransferDetails } from './BankTransferDetails';

const account: PlatformBankAccount = {
  bank_name: 'Example Bank',
  beneficiary_name: 'QBazaar W.L.L.',
  iban: 'QA58DOHB00001234567890ABCDEFG',
  swift: 'DOHBQAQA',
  note: { ar: 'اكتب رقم المرجع', en: 'Write the reference' },
};

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
});

describe('BankTransferDetails', () => {
  it('shows the account with the IBAN in groups of four', () => {
    render(<BankTransferDetails account={account} />);

    expect(screen.getByText('Example Bank')).toBeInTheDocument();
    expect(screen.getByText('QBazaar W.L.L.')).toBeInTheDocument();
    expect(screen.getByText('QA58 DOHB 0000 1234 5678 90AB CDEF G')).toBeInTheDocument();
    expect(screen.getByText('DOHBQAQA')).toBeInTheDocument();
    expect(screen.getByText('Write the reference')).toBeInTheDocument();
  });

  it('copies the IBAN without spaces and confirms with a toast', async () => {
    const user = userEvent.setup();
    render(<BankTransferDetails account={account} />);

    await user.click(screen.getByRole('button', { name: 'Copy the IBAN' }));

    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('IBAN copied to clipboard'));
    await expect(navigator.clipboard.readText()).resolves.toBe('QA58DOHB00001234567890ABCDEFG');
  });

  it('says so when the browser has no clipboard', async () => {
    const user = userEvent.setup();
    render(<BankTransferDetails account={account} />);
    vi.spyOn(navigator, 'clipboard', 'get').mockReturnValue(undefined as unknown as Clipboard);

    await user.click(screen.getByRole('button', { name: 'Copy the IBAN' }));

    expect(toast.error).toHaveBeenCalled();
  });

  it('keeps the IBAN left-to-right in Arabic and shows the Arabic note', () => {
    setClientLocale('ar');
    render(<BankTransferDetails account={account} />);

    expect(screen.getByText('QA58 DOHB 0000 1234 5678 90AB CDEF G')).toHaveAttribute('dir', 'ltr');
    expect(screen.getByText('اكتب رقم المرجع')).toBeInTheDocument();
  });

  it('leaves out the SWIFT and the note when they are not set', () => {
    render(<BankTransferDetails account={{ ...account, swift: null, note: { ar: null, en: null } }} />);

    expect(screen.queryByText('SWIFT / BIC')).not.toBeInTheDocument();
    expect(screen.queryByText('Note')).not.toBeInTheDocument();
  });

  it('points to the Help Centre when no account is configured', () => {
    render(<BankTransferDetails account={null} />);

    expect(screen.getByText(/not available yet/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Contact support to get them' })).toHaveAttribute('href', '/help');
    expect(screen.queryByRole('button', { name: 'Copy the IBAN' })).not.toBeInTheDocument();
  });
});
