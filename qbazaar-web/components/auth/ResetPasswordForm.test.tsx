import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.fn();
let searchParams = new URLSearchParams();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => searchParams,
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn(), info: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  login: vi.fn(),
  resetPassword: vi.fn(),
}));

import { toast } from '@/lib/toast';

import { ApiClientError, login, resetPassword } from '@/lib/api/auth';
import { t } from '@/lib/i18n/messages';
import { useAuthStore } from '@/store/auth';
import { ResetPasswordForm } from './ResetPasswordForm';

const mockReset = vi.mocked(resetPassword);
const mockLogin = vi.mocked(login);
const signedIn = {
  status: 'signed_in',
  data: {
    user: { id: 'u1', full_name: 'Tester' },
    tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
  },
} as never;

function typeNewPassword(password: string, confirmation = password) {
  fireEvent.change(screen.getByLabelText(new RegExp(`^${t('auth.reset_password.password_label')}`), { selector: 'input' }), {
    target: { value: password },
  });
  fireEvent.change(
    screen.getByLabelText(new RegExp(`^${t('auth.reset_password.password_confirmation_label')}`), { selector: 'input' }),
    { target: { value: confirmation } },
  );
  fireEvent.click(screen.getByRole('button', { name: t('auth.reset_password.submit') }));
}

beforeEach(() => {
  vi.clearAllMocks();
  searchParams = new URLSearchParams('email=buyer@example.qa&token=reset-token-1');
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

describe('ResetPasswordForm', () => {
  it('asks for a new link when the address in the mail is missing its token', () => {
    searchParams = new URLSearchParams('email=buyer@example.qa');
    render(<ResetPasswordForm />);

    expect(screen.getByRole('link', { name: t('auth.reset_password.go_to_forgot') })).toHaveAttribute('href', '/forgot-password');
    expect(screen.queryByRole('button', { name: t('auth.reset_password.submit') })).not.toBeInTheDocument();
  });

  it('refuses a weak new password before anything is sent', async () => {
    render(<ResetPasswordForm />);

    typeNewPassword('weak');

    expect(await screen.findByText(t('auth.errors.password_min'))).toBeInTheDocument();
    expect(mockReset).not.toHaveBeenCalled();
  });

  it('refuses two passwords that do not match', async () => {
    render(<ResetPasswordForm />);

    typeNewPassword('Str0ng!Pass', 'Str0ng!Other');

    expect(await screen.findByText(t('auth.errors.password_mismatch'))).toBeInTheDocument();
    expect(mockReset).not.toHaveBeenCalled();
  });

  it('changes the password with the link\'s token, signs the user in and opens the account', async () => {
    mockReset.mockResolvedValue(undefined as never);
    mockLogin.mockResolvedValue(signedIn);
    render(<ResetPasswordForm />);

    typeNewPassword('Str0ng!Pass');

    await waitFor(() => expect(replace).toHaveBeenCalledWith('/account'));
    expect(mockReset).toHaveBeenCalledWith({
      email: 'buyer@example.qa',
      token: 'reset-token-1',
      password: 'Str0ng!Pass',
      password_confirmation: 'Str0ng!Pass',
    });
    expect(useAuthStore.getState().accessToken).toBe('AT');
  });

  it('falls back to the sign-in page when the automatic sign-in does not complete', async () => {
    mockReset.mockResolvedValue(undefined as never);
    mockLogin.mockRejectedValue(new Error('offline'));
    render(<ResetPasswordForm />);

    typeNewPassword('Str0ng!Pass');

    await waitFor(() => expect(replace).toHaveBeenCalledWith('/login'));
  });

  it('tells the user when the link was already used or has expired', async () => {
    mockReset.mockRejectedValue(
      new ApiClientError({
        status: 422,
        code: 'VALIDATION_FAILED',
        messageKey: 'errors.validation_failed',
        message: 'refused',
        details: { email: ['The selected email is invalid.'], token: ['This password reset token is invalid.'] },
      }),
    );
    render(<ResetPasswordForm />);

    typeNewPassword('Str0ng!Pass');

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('auth.errors.reset_link_invalid')));
    expect(toast.error).toHaveBeenCalledTimes(1);
    expect(replace).not.toHaveBeenCalled();
    expect(mockLogin).not.toHaveBeenCalled();
  });

  it('shows a general message when the server cannot be reached', async () => {
    mockReset.mockRejectedValue(new Error('network down'));
    render(<ResetPasswordForm />);

    typeNewPassword('Str0ng!Pass');

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('auth.errors.unknown')));
  });
});
