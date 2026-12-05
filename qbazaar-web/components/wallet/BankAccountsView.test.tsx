import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@/lib/api/wallet', () => ({ listBankAccounts: vi.fn(), addBankAccount: vi.fn(), deleteBankAccount: vi.fn() }));
vi.mock('@/lib/api/account', () => ({ getAccountProfile: vi.fn(), requestReauthCode: vi.fn() }));

import { getAccountProfile, requestReauthCode } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import type { BankAccount } from '@/lib/api/commerce-types';
import type { User } from '@/lib/api/types';
import { addBankAccount, deleteBankAccount, listBankAccounts } from '@/lib/api/wallet';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { formatDateTime } from '@/lib/orders/dates';
import { renderWithClient } from '@/components/orders/test-utils';
import { useAuthStore } from '@/store/auth';

import { BankAccountsView } from './BankAccountsView';

const account: BankAccount = {
  id: 'bank-1',
  holder_name: 'Mohammed Al Kuwari',
  iban_masked: 'QA** **** DEFG',
  bank_name: 'QNB',
  is_default: true,
  payout_available_at: null,
  created_at: '2026-10-01T10:00:00Z',
};

const passwordLabel = /^Current Password/;

function apiError(code: string, details?: Record<string, unknown>, status = 422) {
  return new ApiClientError({ status, code, messageKey: code, message: 'raw english message', details: details as never });
}

function withProfile(hasPassword: boolean) {
  vi.mocked(getAccountProfile).mockResolvedValue({ id: 'seller-1', email: 'me@example.qa', has_password: hasPassword } as never);
}

async function fillAccount() {
  await userEvent.click(screen.getByLabelText(/Account holder name/));
  await userEvent.paste('Mohammed Al Kuwari');
  await userEvent.click(screen.getByLabelText(/^IBAN/));
  await userEvent.paste('qa58 dohb 0000 1234 5678 90ab cdef g');
}

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  useAuthStore.setState({ user: { id: 'seller-1' } as User, accessToken: 'AT', isHydrated: true });
  withProfile(true);
});

describe('BankAccountsView', () => {
  it('checks the IBAN and asks for the password before saving, then sends it normalised as the first, default account', async () => {
    vi.mocked(listBankAccounts).mockResolvedValue([]);
    vi.mocked(addBankAccount).mockResolvedValue(account);
    renderWithClient(<BankAccountsView />);

    expect(await screen.findByText('No payout accounts yet.')).toBeInTheDocument();
    await screen.findByLabelText(passwordLabel);
    await userEvent.click(screen.getByLabelText(/Account holder name/));
    await userEvent.paste('Mohammed Al Kuwari');
    await userEvent.click(screen.getByLabelText(/^IBAN/));
    await userEvent.paste('QA59 DOHB 0000 1234 5678 90AB CDEF G');
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }));
    expect(await screen.findByText("This IBAN doesn't look right. Check it against your bank details.")).toBeInTheDocument();
    expect(screen.getByText(t('orders.bank.password_required'))).toBeInTheDocument();
    expect(addBankAccount).not.toHaveBeenCalled();

    await userEvent.clear(screen.getByLabelText(/^IBAN/));
    await userEvent.paste('qa58 dohb 0000 1234 5678 90ab cdef g');
    await userEvent.type(screen.getByLabelText(passwordLabel), 'secret-pass');
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }));

    await waitFor(() =>
      expect(addBankAccount).toHaveBeenCalledWith({
        holder_name: 'Mohammed Al Kuwari',
        iban: 'QA58DOHB00001234567890ABCDEFG',
        bank_name: null,
        is_default: true,
        proof: { password: 'secret-pass' },
      }),
    );
  });

  it('confirms with the emailed code on an account without a password', async () => {
    withProfile(false);
    vi.mocked(listBankAccounts).mockResolvedValue([]);
    vi.mocked(addBankAccount).mockResolvedValue(account);
    vi.mocked(requestReauthCode).mockResolvedValue({ expires_in: 600, can_resend_in: 60 });
    renderWithClient(<BankAccountsView />);

    await screen.findByText('No payout accounts yet.');
    await fillAccount();
    expect(screen.queryByLabelText(passwordLabel)).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: t('account.proof.send_code') }));
    // The field's group and the code boxes' own group share the label; the boxes sit in the inner one.
    const groups = await screen.findAllByRole('group', { name: /Security Code/ });
    const boxes = await within(groups[groups.length - 1]).findAllByRole('textbox');
    '123456'.split('').forEach((digit, index) => fireEvent.change(boxes[index], { target: { value: digit } }));
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }));

    await waitFor(() =>
      expect(addBankAccount).toHaveBeenCalledWith(expect.objectContaining({ proof: { reauth_code: '123456' } })),
    );
    expect(requestReauthCode).toHaveBeenCalledTimes(1);
  });

  it('shows a wrong password under the field, and the lockout once it locks', async () => {
    vi.mocked(listBankAccounts).mockResolvedValue([]);
    vi.mocked(addBankAccount).mockRejectedValueOnce(apiError('USER_004'));
    renderWithClient(<BankAccountsView />);

    await screen.findByText('No payout accounts yet.');
    await fillAccount();
    await userEvent.type(await screen.findByLabelText(passwordLabel), 'wrong-pass');
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }));
    expect(await screen.findByText(t('account.errors.USER_004'))).toBeInTheDocument();

    vi.mocked(addBankAccount).mockRejectedValueOnce(apiError('AUTH_006', { retry_after: 900 }, 429));
    await userEvent.type(screen.getByLabelText(passwordLabel), '2');
    await userEvent.click(screen.getByRole('button', { name: 'Save account' }));
    expect(await screen.findByText(t('orders.bank.password_locked', { minutes: 15 }))).toBeInTheDocument();
  });

  it('lists accounts masked and removes one after confirming with the password', async () => {
    vi.mocked(listBankAccounts).mockResolvedValue([account]);
    vi.mocked(deleteBankAccount).mockResolvedValue(undefined);
    renderWithClient(<BankAccountsView />);

    expect(await screen.findByText('QA** **** DEFG')).toBeInTheDocument();
    expect(screen.getByText('Default')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Remove the account ending DEFG' }));
    const dialog = await screen.findByRole('dialog', { name: 'Remove this account?' });
    await within(dialog).findByLabelText(passwordLabel);
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remove account' }));
    expect(await within(dialog).findByText(t('orders.bank.password_required'))).toBeInTheDocument();
    expect(deleteBankAccount).not.toHaveBeenCalled();

    await userEvent.type(within(dialog).getByLabelText(passwordLabel), 'secret-pass');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remove account' }));

    await waitFor(() => expect(deleteBankAccount).toHaveBeenCalledWith('bank-1', { password: 'secret-pass' }));
  });

  it('says when a newly added account can receive withdrawals', async () => {
    const opensAt = '2026-12-06T09:00:00+00:00';
    vi.mocked(listBankAccounts).mockResolvedValue([{ ...account, payout_available_at: opensAt }]);
    renderWithClient(<BankAccountsView />);

    expect(await screen.findByText(t('orders.bank.on_hold', { date: formatDateTime(opensAt) }))).toBeInTheDocument();
  });

  it('has Arabic text for the proof and hold messages', () => {
    const keys = ['orders.bank.proof_hint', 'orders.bank.password_required', 'orders.bank.password_locked', 'orders.bank.on_hold'];
    const english = keys.map((key) => t(key));
    setClientLocale('ar');
    keys.forEach((key, index) => {
      expect(t(key)).not.toBe(key);
      expect(t(key)).not.toBe(english[index]);
    });
  });
});
