import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.fn();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => new URLSearchParams(),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn(), info: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  socialSignIn: vi.fn(),
}));

import { ApiClientError, socialSignIn } from '@/lib/api/auth';
import { t } from '@/lib/i18n/messages';
import { useAuthStore } from '@/store/auth';
import { SocialCompletionStep, type SocialSignUpPending } from './SocialCompletionStep';

const mockSocialSignIn = vi.mocked(socialSignIn);
const pending: SocialSignUpPending = {
  provider: 'google',
  providerName: 'Google',
  ticket: 'ticket-1',
  email: 'new.person@example.qa',
  fullName: 'New Person',
};
const created = {
  status: 'signed_in',
  data: {
    user: { id: 'u9', full_name: 'New Person' },
    tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
  },
} as never;

function fillPhoneAndSubmit({ terms = true } = {}) {
  fireEvent.change(screen.getByLabelText(new RegExp(`^${t('auth.phone.number_label')}`), { selector: 'input' }), {
    target: { value: '55123456' },
  });
  if (terms) fireEvent.click(screen.getByRole('checkbox'));
  fireEvent.click(screen.getByRole('button', { name: t('auth.social.complete.submit') }));
}

beforeEach(() => {
  vi.clearAllMocks();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

describe('SocialCompletionStep', () => {
  it('prefills the name, shows the provider email and sends the details with the ticket', async () => {
    mockSocialSignIn.mockResolvedValue(created);
    render(<SocialCompletionStep pending={pending} onDeviceCheck={vi.fn()} onRestart={vi.fn()} />);

    expect(screen.getByDisplayValue('New Person')).toBeInTheDocument();
    expect(screen.getByDisplayValue('new.person@example.qa')).toHaveAttribute('readonly');
    fillPhoneAndSubmit();

    await waitFor(() =>
      expect(mockSocialSignIn).toHaveBeenCalledWith(
        'google',
        expect.objectContaining({ ticket: 'ticket-1', full_name: 'New Person', phone: '+97455123456', account_type: 'private' }),
      ),
    );
    await waitFor(() => expect(replace).toHaveBeenCalledWith(expect.stringContaining('/verify-otp')));
    expect(useAuthStore.getState().accessToken).toBe('AT');
  });

  it('asks for the terms before anything is sent', async () => {
    render(<SocialCompletionStep pending={pending} onDeviceCheck={vi.fn()} onRestart={vi.fn()} />);

    fillPhoneAndSubmit({ terms: false });

    expect(await screen.findByText(t('auth.errors.terms_required'))).toBeInTheDocument();
    expect(mockSocialSignIn).not.toHaveBeenCalled();
  });

  it('puts a taken phone number on the phone field', async () => {
    mockSocialSignIn.mockRejectedValue(new ApiClientError({ status: 422, code: 'AUTH_008', messageKey: 'k', message: 'm' }));
    render(<SocialCompletionStep pending={pending} onDeviceCheck={vi.fn()} onRestart={vi.fn()} />);

    fillPhoneAndSubmit();

    expect(await screen.findByText(t('auth.errors.AUTH_008'))).toBeInTheDocument();
  });

  it('goes back to the login card on request', () => {
    const onRestart = vi.fn();
    render(<SocialCompletionStep pending={pending} onDeviceCheck={vi.fn()} onRestart={onRestart} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.social.complete.back') }));

    expect(onRestart).toHaveBeenCalled();
  });
});
