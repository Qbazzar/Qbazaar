import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/account', () => ({ changePassword: vi.fn(), requestReauthCode: vi.fn() }));

import { toast } from '@/lib/toast';

import { showDesignToast } from '@/components/design-system/design-toast';
import { renderWithClient } from '@/components/orders/test-utils';
import { changePassword, requestReauthCode } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { accountKeys } from '@/lib/queries/account';
import { useAuthStore } from '@/store/auth';

import { PasswordChangeForm } from './PasswordChangeForm';

function apiError(code: string, status = 422) {
  return new ApiClientError({ status, code, messageKey: 'x', message: 'raw english' });
}

function typeCode(code: string) {
  const boxes = screen.getAllByRole('textbox');
  code.split('').forEach((digit, index) => fireEvent.change(boxes[index], { target: { value: digit } }));
}

async function typeNewPassword(value = 'Brand-new1!') {
  await userEvent.type(screen.getByLabelText(t('account.security.new_password_label')), value);
  await userEvent.type(screen.getByLabelText(t('account.security.password_confirmation_label')), value);
}

// useMutation calls its mutationFn with a second, context argument: only the body matters here.
const sentBody = () => vi.mocked(changePassword).mock.calls[0]?.[0];
const save = () => userEvent.click(screen.getByRole('button', { name: t('common.save') }));
const sendCodeButton = () => screen.getByRole('button', { name: t('account.proof.send_code') });

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  vi.mocked(requestReauthCode).mockResolvedValue({ expires_in: 600, can_resend_in: 60 });
  vi.mocked(changePassword).mockResolvedValue(undefined);
  useAuthStore.setState({ user: { id: 'u1', email: 'me@example.qa' } as never, accessToken: 'AT', isHydrated: true });
});

describe('PasswordChangeForm with a password', () => {
  it('marks the three fields required and gives each an eye', async () => {
    renderWithClient(<PasswordChangeForm hasPassword />);

    const current = screen.getByLabelText(t('account.security.current_password_label'));
    expect(current).toBeRequired();
    expect(current).toHaveAttribute('aria-required', 'true');
    const eyes = screen.getAllByRole('button', { name: t('auth.password.toggle') });
    expect(eyes).toHaveLength(3);

    await userEvent.click(eyes[0]);
    expect(current).toHaveAttribute('type', 'text');
  });

  it('shows a wrong current password (USER_004) on that field', async () => {
    vi.mocked(changePassword).mockRejectedValue(apiError('USER_004'));
    renderWithClient(<PasswordChangeForm hasPassword />);

    await userEvent.type(screen.getByLabelText(t('account.security.current_password_label')), 'Wrong-pass1!');
    await typeNewPassword();
    await save();

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('account.errors.USER_004')));
    expect(screen.getByText(t('account.errors.USER_004'))).toBeInTheDocument();
  });

  it('sends the current password as the only proof', async () => {
    renderWithClient(<PasswordChangeForm hasPassword />);

    await userEvent.type(screen.getByLabelText(t('account.security.current_password_label')), 'Old-pass1!');
    await typeNewPassword();
    await save();

    await waitFor(() =>
      expect(sentBody()).toEqual({
        proof: { password: 'Old-pass1!' },
        new_password: 'Brand-new1!',
        password_confirmation: 'Brand-new1!',
      }),
    );
    expect(requestReauthCode).not.toHaveBeenCalled();
    expect(showDesignToast).toHaveBeenCalledWith(t('account.security.success'));
  });

  it('can switch to the emailed code, send only the code, and switch back', async () => {
    renderWithClient(<PasswordChangeForm hasPassword />);

    await userEvent.click(screen.getByRole('button', { name: t('account.proof.use_code') }));
    expect(screen.queryByLabelText(t('account.security.current_password_label'))).not.toBeInTheDocument();

    await userEvent.click(sendCodeButton());
    expect(await screen.findByText(t('account.contact.reauth_sent', { email: 'me@example.qa' }))).toBeInTheDocument();
    typeCode('123456');
    await typeNewPassword();
    await save();

    await waitFor(() =>
      expect(sentBody()).toEqual({
        proof: { reauth_code: '123456' },
        new_password: 'Brand-new1!',
        password_confirmation: 'Brand-new1!',
      }),
    );
  });

  it('goes back to the password from the code', async () => {
    renderWithClient(<PasswordChangeForm hasPassword />);

    await userEvent.click(screen.getByRole('button', { name: t('account.proof.use_code') }));
    await userEvent.click(screen.getByRole('button', { name: t('account.proof.use_password') }));

    expect(screen.getByLabelText(t('account.security.current_password_label'))).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: t('account.proof.send_code') })).not.toBeInTheDocument();
  });
});

describe('PasswordChangeForm without a password', () => {
  it('offers only the emailed code, with no way to a password it does not have', () => {
    renderWithClient(<PasswordChangeForm hasPassword={false} />);

    expect(screen.queryByLabelText(t('account.security.current_password_label'))).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: t('account.proof.use_password') })).not.toBeInTheDocument();
    expect(screen.getByText(t('account.proof.code_label'))).toBeInTheDocument();
    expect(sendCodeButton()).toBeEnabled();
    // The two new-password fields stay.
    expect(screen.getAllByRole('button', { name: t('auth.password.toggle') })).toHaveLength(2);
  });

  it('sends the code, waits out the resend countdown, and sets the first password with the code alone', async () => {
    const client = renderWithClient(<PasswordChangeForm hasPassword={false} />).client;
    client.setQueryData(accountKeys.profile(), { id: 'u1', has_password: false });

    await userEvent.click(sendCodeButton());

    expect(requestReauthCode).toHaveBeenCalledTimes(1);
    const resend = await screen.findByRole('button', { name: new RegExp(`^${t('auth.verify_otp.resend_now')}`) });
    expect(resend).toBeDisabled();
    expect(resend).toHaveTextContent(t('auth.verify_otp.resend_wait', { seconds: 60 }));

    typeCode('654321');
    await typeNewPassword();
    await save();

    await waitFor(() =>
      expect(sentBody()).toEqual({
        proof: { reauth_code: '654321' },
        new_password: 'Brand-new1!',
        password_confirmation: 'Brand-new1!',
      }),
    );
    expect(showDesignToast).toHaveBeenCalledWith(t('account.security.set_success'));
    // The next change asks for the password the account now has.
    expect(client.getQueryData(accountKeys.profile())).toMatchObject({ has_password: true });
  });

  it('asks for the code before saving when none was requested', async () => {
    renderWithClient(<PasswordChangeForm hasPassword={false} />);

    await typeNewPassword();
    await save();

    expect(await screen.findByText(t('account.proof.code_required'))).toBeInTheDocument();
    expect(changePassword).not.toHaveBeenCalled();
  });

  it('shows a wrong or expired code (ACCOUNT_001) under the boxes', async () => {
    vi.mocked(changePassword).mockRejectedValue(apiError('ACCOUNT_001'));
    renderWithClient(<PasswordChangeForm hasPassword={false} />);

    await userEvent.click(sendCodeButton());
    await screen.findByText(t('account.contact.reauth_sent', { email: 'me@example.qa' }));
    typeCode('000000');
    await typeNewPassword();
    await save();

    expect(await screen.findByText(t('account.errors.ACCOUNT_001'))).toBeInTheDocument();
    expect(screen.queryByText('raw english')).not.toBeInTheDocument();
  });

  it('explains the cooldown (AUTH_006) and still lets the earlier code be typed', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(apiError('AUTH_006', 429));
    renderWithClient(<PasswordChangeForm hasPassword={false} />);

    await userEvent.click(sendCodeButton());

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('account.proof.cooldown')));
    expect(screen.getAllByRole('textbox')).toHaveLength(6);
  });

  it('stays on the send step when the code cannot be sent at all', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(apiError('NETWORK_ERROR', 0));
    renderWithClient(<PasswordChangeForm hasPassword={false} />);

    await userEvent.click(sendCodeButton());

    await waitFor(() => expect(toast.error).toHaveBeenCalled());
    expect(screen.queryAllByRole('textbox')).toHaveLength(0);
    expect(sendCodeButton()).toBeInTheDocument();
  });
});

describe('PasswordChangeForm while the profile loads', () => {
  it('starts on the code and moves to the password once has_password arrives', () => {
    const { client, rerender } = renderWithClient(<PasswordChangeForm />);
    expect(screen.queryByLabelText(t('account.security.current_password_label'))).not.toBeInTheDocument();

    rerender(
      <QueryClientProvider client={client}>
        <PasswordChangeForm hasPassword />
      </QueryClientProvider>,
    );

    expect(screen.getByLabelText(t('account.security.current_password_label'))).toBeInTheDocument();
  });
});
