import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ replace }) }));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ logout: vi.fn() }) }));
vi.mock('@/lib/api/account', () => ({
  deactivateAccount: vi.fn(),
  requestAccountDeletion: vi.fn(),
  requestReauthCode: vi.fn(),
  getAccountProfile: vi.fn(),
}));

import { toast } from '@/lib/toast';

import { deactivateAccount, getAccountProfile, requestAccountDeletion, requestReauthCode } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { accountKeys } from '@/lib/queries/account';
import { useAuthStore } from '@/store/auth';

import { withPayments } from '@/components/features/test-helpers';

import AccountDataPage from './page';

// The refusals link to the wallet, which exists only while payments are on.
let paymentsOn = true;

function apiError(code: string, details?: Record<string, unknown>, status = 422) {
  return new ApiClientError({
    status,
    code,
    messageKey: code,
    message: 'raw english message',
    details: details as never,
  });
}

/** The page with the profile already loaded, as when the user comes from another account page. */
function renderPage(hasPassword = true) {
  const profile = { id: 'u1', email: 'me@example.qa', has_password: hasPassword };
  vi.mocked(getAccountProfile).mockResolvedValue(profile as never);
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  client.setQueryData(accountKeys.profile(), profile);
  return render(
    <QueryClientProvider client={client}>
      {withPayments(<AccountDataPage />, paymentsOn)}
    </QueryClientProvider>,
  );
}

async function openDeleteDialog(hasPassword = true) {
  renderPage(hasPassword);
  await userEvent.click(screen.getByRole('checkbox'));
  await userEvent.click(screen.getByRole('button', { name: t('account.data.delete.submit') }));
  return screen.getByRole('dialog');
}

const passwordLabel = () => new RegExp('^' + t('account.data.delete.password_label'));
const confirmDelete = (dialog: HTMLElement) =>
  userEvent.click(within(dialog).getByRole('button', { name: t('account.data.delete.confirm') }));

async function submitDelete(password = 'secret-pass') {
  const dialog = await openDeleteDialog();
  await userEvent.type(within(dialog).getByLabelText(passwordLabel()), password);
  await confirmDelete(dialog);
  return dialog;
}

/** Asks for the emailed code and types it into the six boxes. */
async function sendAndTypeCode(dialog: HTMLElement, code = '123456') {
  await userEvent.click(within(dialog).getByRole('button', { name: t('account.proof.send_code') }));
  await within(dialog).findByText(t('account.contact.reauth_sent', { email: 'me@example.qa' }));
  const boxes = within(dialog).getAllByRole('textbox');
  code.split('').forEach((digit, index) => fireEvent.change(boxes[index], { target: { value: digit } }));
}

beforeEach(() => {
  paymentsOn = true;
  setClientLocale('en');
  vi.clearAllMocks();
  vi.mocked(requestReauthCode).mockResolvedValue({ expires_in: 600, can_resend_in: 60 });
  vi.mocked(requestAccountDeletion).mockResolvedValue(undefined);
  useAuthStore.setState({ user: { id: 'u1', email: 'me@example.qa' } as never, accessToken: 'AT', isHydrated: true });
});

describe('account deletion refusals', () => {
  it.each([
    ['ACCOUNT_003', { amount: '12.50', currency: 'QAR' }, 'You still owe 12.50 QAR', '/account/wallet'],
    ['ACCOUNT_004', { order_id: '01J9Z3' }, 'order in progress', '/account/orders/01J9Z3'],
    ['ACCOUNT_005', { amount: '40.00', currency: 'QAR' }, 'wallet still holds 40.00 QAR', '/account/wallet'],
    ['ACCOUNT_006', { withdrawal_id: 'w1' }, 'waiting for review', '/account/wallet'],
  ])('%s is explained in words with a link to fix it', async (code, details, text, href) => {
    vi.mocked(requestAccountDeletion).mockRejectedValue(apiError(code, details));

    const dialog = await submitDelete();

    const alert = await within(dialog).findByRole('alert');
    expect(alert).toHaveTextContent(text);
    expect(alert).not.toHaveTextContent('raw english message');
    expect(alert).not.toHaveTextContent(t('account.proof.code_kept'));
    expect(within(alert).getByRole('link')).toHaveAttribute('href', href);
    expect(replace).not.toHaveBeenCalled();
  });

  it.each(['ACCOUNT_003', 'ACCOUNT_005', 'ACCOUNT_006'])(
    'sends a %s refusal to support, with no wallet words, while payments are off',
    async (code) => {
      paymentsOn = false;
      vi.mocked(requestAccountDeletion).mockRejectedValue(apiError(code, { amount: '40.00', currency: 'QAR' }));

      const dialog = await submitDelete();

      const alert = await within(dialog).findByRole('alert');
      expect(alert).toHaveTextContent(t('account.errors.balance_contact'));
      expect(alert).not.toHaveTextContent(/wallet|withdraw|settle/i);
      expect(within(alert).getByRole('link')).toHaveAttribute('href', '/support/new');
    },
  );

  it('says the emailed code still works when a refusal blocks a deletion confirmed with it', async () => {
    vi.mocked(requestAccountDeletion).mockRejectedValue(apiError('ACCOUNT_005', { amount: '40.00', currency: 'QAR' }));
    const dialog = await openDeleteDialog(false);

    await sendAndTypeCode(dialog);
    await confirmDelete(dialog);

    const alert = await within(dialog).findByRole('alert');
    expect(alert).toHaveTextContent('wallet still holds 40.00 QAR');
    expect(alert).toHaveTextContent(t('account.proof.code_kept'));
  });

  it('has Arabic text for every refusal', () => {
    setClientLocale('ar');
    for (const code of ['ACCOUNT_003', 'ACCOUNT_004', 'ACCOUNT_005', 'ACCOUNT_006']) {
      expect(t(`account.errors.${code}`)).not.toBe(`account.errors.${code}`);
    }
    setClientLocale('en');
  });
});

describe('deletion proof', () => {
  it('sends the password as the only proof for an account with one', async () => {
    await submitDelete('secret-pass');

    await waitFor(() =>
      expect(requestAccountDeletion).toHaveBeenCalledWith({ proof: { password: 'secret-pass' }, reason: null }),
    );
    expect(requestReauthCode).not.toHaveBeenCalled();
    expect(replace).toHaveBeenCalledWith('/login?deleted=1');
  });

  it('offers only the emailed code to an account without a password and sends the code alone', async () => {
    const dialog = await openDeleteDialog(false);

    expect(within(dialog).queryByLabelText(passwordLabel())).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: t('account.proof.use_password') })).not.toBeInTheDocument();

    await sendAndTypeCode(dialog, '654321');
    await confirmDelete(dialog);

    await waitFor(() =>
      expect(requestAccountDeletion).toHaveBeenCalledWith({ proof: { reauth_code: '654321' }, reason: null }),
    );
    expect(requestReauthCode).toHaveBeenCalledTimes(1);
  });

  it('lets an account with a password switch to the emailed code', async () => {
    const dialog = await openDeleteDialog();

    await userEvent.click(within(dialog).getByRole('button', { name: t('account.proof.use_code') }));
    expect(within(dialog).queryByLabelText(passwordLabel())).not.toBeInTheDocument();
    await sendAndTypeCode(dialog);
    await confirmDelete(dialog);

    await waitFor(() =>
      expect(requestAccountDeletion).toHaveBeenCalledWith({ proof: { reauth_code: '123456' }, reason: null }),
    );
  });

  it('asks for the code instead of sending a request without proof', async () => {
    const dialog = await openDeleteDialog(false);

    await confirmDelete(dialog);

    expect(await within(dialog).findByText(t('account.proof.code_required'))).toBeInTheDocument();
    expect(requestAccountDeletion).not.toHaveBeenCalled();
  });

  it('shows a wrong or expired code (ACCOUNT_001) under the boxes', async () => {
    vi.mocked(requestAccountDeletion).mockRejectedValue(apiError('ACCOUNT_001'));
    const dialog = await openDeleteDialog(false);

    await sendAndTypeCode(dialog, '000000');
    await confirmDelete(dialog);

    expect(await within(dialog).findByText(t('account.errors.ACCOUNT_001'))).toBeInTheDocument();
    expect(within(dialog).queryByText('raw english message')).not.toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });

  it('explains the resend cooldown (AUTH_006) and keeps the boxes for the code already sent', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(apiError('AUTH_006', undefined, 429));
    const dialog = await openDeleteDialog(false);

    await userEvent.click(within(dialog).getByRole('button', { name: t('account.proof.send_code') }));

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('account.proof.cooldown')));
    expect(within(dialog).getAllByRole('textbox')).toHaveLength(6);
  });

  it('has Arabic text for every proof message', () => {
    const keys = [
      'account.proof.code_label',
      'account.proof.code_hint',
      'account.proof.send_code',
      'account.proof.use_code',
      'account.proof.use_password',
      'account.proof.code_required',
      'account.proof.cooldown',
      'account.proof.code_kept',
      'account.security.set_success',
    ];
    const english = keys.map((key) => t(key));
    setClientLocale('ar');
    keys.forEach((key, index) => {
      expect(t(key)).not.toBe(key);
      expect(t(key)).not.toBe(english[index]);
    });
    setClientLocale('en');
  });
});

describe('deactivation proof', () => {
  async function openDeactivateDialog(hasPassword = true) {
    renderPage(hasPassword);
    await userEvent.click(screen.getByRole('button', { name: t('account.data.deactivate.submit') }));
    return screen.getByRole('dialog');
  }

  const deactivatePassword = () => new RegExp('^' + t('account.data.deactivate.password_label'));
  const confirmDeactivate = (dialog: HTMLElement) =>
    userEvent.click(within(dialog).getByRole('button', { name: t('account.data.deactivate.confirm') }));

  beforeEach(() => {
    vi.mocked(deactivateAccount).mockResolvedValue(undefined);
  });

  it('sends the password as the only proof for an account with one', async () => {
    const dialog = await openDeactivateDialog();

    await userEvent.type(within(dialog).getByLabelText(deactivatePassword()), 'secret-pass');
    await confirmDeactivate(dialog);

    await waitFor(() =>
      expect(deactivateAccount).toHaveBeenCalledWith({ proof: { password: 'secret-pass' }, reason: null }),
    );
    expect(requestReauthCode).not.toHaveBeenCalled();
    expect(replace).toHaveBeenCalledWith('/login?deactivated=1');
  });

  it('lets an account with a password switch to the emailed code, with the reason', async () => {
    const dialog = await openDeactivateDialog();

    await userEvent.click(within(dialog).getByRole('button', { name: t('account.proof.use_code') }));
    expect(within(dialog).queryByLabelText(deactivatePassword())).not.toBeInTheDocument();
    await sendAndTypeCode(dialog, '246810');
    await userEvent.type(within(dialog).getByLabelText(t('account.data.deactivate.reason_label'), { exact: false }), 'Taking a break');
    await confirmDeactivate(dialog);

    await waitFor(() =>
      expect(deactivateAccount).toHaveBeenCalledWith({ proof: { reauth_code: '246810' }, reason: 'Taking a break' }),
    );
  });

  it('offers only the emailed code to an account without a password', async () => {
    const dialog = await openDeactivateDialog(false);

    expect(within(dialog).queryByLabelText(deactivatePassword())).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: t('account.proof.use_password') })).not.toBeInTheDocument();

    await confirmDeactivate(dialog);
    expect(await within(dialog).findByText(t('account.proof.code_required'))).toBeInTheDocument();
    expect(deactivateAccount).not.toHaveBeenCalled();

    await sendAndTypeCode(dialog, '135790');
    await confirmDeactivate(dialog);

    await waitFor(() =>
      expect(deactivateAccount).toHaveBeenCalledWith({ proof: { reauth_code: '135790' }, reason: null }),
    );
    expect(replace).toHaveBeenCalledWith('/login?deactivated=1');
  });

  it('shows a wrong or expired code (ACCOUNT_001) under the boxes', async () => {
    vi.mocked(deactivateAccount).mockRejectedValue(apiError('ACCOUNT_001'));
    const dialog = await openDeactivateDialog(false);

    await sendAndTypeCode(dialog, '000000');
    await confirmDeactivate(dialog);

    expect(await within(dialog).findByText(t('account.errors.ACCOUNT_001'))).toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });
});

describe('wrong password', () => {
  // The API answers USER_005 for a wrong password on both requests.
  it('on delete, USER_005 marks the password field', async () => {
    vi.mocked(requestAccountDeletion).mockRejectedValue(apiError('USER_005'));

    const dialog = await submitDelete();

    expect(await within(dialog).findByText(t('account.errors.USER_005'))).toBeInTheDocument();
    expect(toast.error).toHaveBeenCalledWith(t('account.errors.USER_005'));
  });

  it('on deactivate, USER_005 marks the password field', async () => {
    vi.mocked(deactivateAccount).mockRejectedValue(apiError('USER_005'));
    renderPage();

    await userEvent.click(screen.getByRole('button', { name: t('account.data.deactivate.submit') }));
    const dialog = screen.getByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText(new RegExp('^' + t('account.data.deactivate.password_label'))), 'nope');
    await userEvent.click(within(dialog).getByRole('button', { name: t('account.data.deactivate.confirm') }));

    await waitFor(() => expect(within(dialog).getByText(t('account.errors.USER_005'))).toBeInTheDocument());
  });
});
