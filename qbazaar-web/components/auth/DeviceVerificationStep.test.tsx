import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.fn();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => new URLSearchParams('from=/account/messages'),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  resendDeviceCode: vi.fn(),
  verifyNewDevice: vi.fn(),
}));

import { toast } from '@/lib/toast';

import { ApiClientError, resendDeviceCode, verifyNewDevice } from '@/lib/api/auth';
import { t } from '@/lib/i18n/messages';
import { useAuthStore } from '@/store/auth';

import { DeviceVerificationStep, type PendingDeviceCheck } from './DeviceVerificationStep';

const pending: PendingDeviceCheck = {
  challenge: { challenge_token: 'c'.repeat(64), channel: 'sms', sent_to: '+974*****345', available_channels: [{ channel: 'sms', destination: '+974*****345' }, { channel: 'email', destination: 'o***@example.qa' }], expires_in: 600, can_resend_in: 60 },
  remember: true,
};

function typeCode(code: string) {
  const boxes = screen.getAllByRole('textbox');
  code.split('').forEach((digit, index) => fireEvent.change(boxes[index], { target: { value: digit } }));
}

beforeEach(() => {
  vi.clearAllMocks();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

describe('DeviceVerificationStep', () => {
  it('shows where the code went, masked as in the design', () => {
    render(<DeviceVerificationStep pending={pending} onChallenge={vi.fn()} onRestart={vi.fn()} />);

    expect(screen.getByRole('heading', { name: t('auth.verify_otp.heading') })).toBeInTheDocument();
    expect(screen.getByText(/\+974 ••• ••45/)).toBeInTheDocument();
    expect(screen.getAllByRole('textbox')).toHaveLength(6);
  });

  it('shows the masked email when the code went there, and offers the SMS instead', () => {
    const emailed = { ...pending, challenge: { ...pending.challenge, channel: 'email' as const, sent_to: 'o***@example.qa' } };
    render(<DeviceVerificationStep pending={emailed} onChallenge={vi.fn()} onRestart={vi.fn()} />);

    expect(screen.getByText(/o\*\*\*@example\.qa/)).toBeInTheDocument();
    expect(screen.queryByText(/\+974 ••• ••45/)).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: t('auth.device_check.switch_to_sms') })).toBeInTheDocument();
  });

  it('offers the email when the code went by SMS and switches to it', async () => {
    const switched = { ...pending.challenge, channel: 'email' as const, sent_to: 'o***@example.qa', can_resend_in: 60 };
    vi.mocked(resendDeviceCode).mockResolvedValue(switched);
    const onChallenge = vi.fn();
    const ready = { ...pending, challenge: { ...pending.challenge, can_resend_in: 0 } };
    render(<DeviceVerificationStep pending={ready} onChallenge={onChallenge} onRestart={vi.fn()} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.device_check.switch_to_email') }));

    await waitFor(() => expect(onChallenge).toHaveBeenCalledWith({ ...ready, challenge: switched }));
    expect(resendDeviceCode).toHaveBeenCalledWith(pending.challenge.challenge_token, 'email');
  });

  it('shows no switch when the account has only one verified destination', () => {
    const only = { ...pending, challenge: { ...pending.challenge, available_channels: [{ channel: 'sms' as const, destination: '+974*****345' }] } };
    render(<DeviceVerificationStep pending={only} onChallenge={vi.fn()} onRestart={vi.fn()} />);

    expect(screen.queryByRole('button', { name: t('auth.device_check.switch_to_email') })).not.toBeInTheDocument();
  });

  it('finishes the sign-in with the code and keeps the remember choice', async () => {
    vi.mocked(verifyNewDevice).mockResolvedValue({
      user: { id: 'u1' },
      tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
    } as never);
    render(<DeviceVerificationStep pending={pending} onChallenge={vi.fn()} onRestart={vi.fn()} />);

    typeCode('482915');

    await waitFor(() => expect(replace).toHaveBeenCalledWith('/account/messages'));
    expect(verifyNewDevice).toHaveBeenCalledWith({ challenge_token: 'c'.repeat(64), code: '482915' }, { remember: true });
    expect(useAuthStore.getState().accessToken).toBe('AT');
  });

  it('goes back to the login form when the challenge expired', async () => {
    vi.mocked(verifyNewDevice).mockRejectedValue(
      new ApiClientError({ status: 401, code: 'AUTH_012', messageKey: 'x', message: 'Unknown challenge' }),
    );
    const onRestart = vi.fn();
    render(<DeviceVerificationStep pending={pending} onChallenge={vi.fn()} onRestart={onRestart} />);

    typeCode('482915');

    await waitFor(() => expect(onRestart).toHaveBeenCalled());
    expect(toast.error).toHaveBeenCalledWith(t('auth.errors.AUTH_012'));
  });

  it('shows why a resend failed and keeps the user on the step', async () => {
    vi.mocked(resendDeviceCode).mockRejectedValue(
      new ApiClientError({ status: 429, code: 'AUTH_006', messageKey: 'x', message: 'slow', details: { retry_after: 90 } as never }),
    );
    const onRestart = vi.fn();
    const ready = { ...pending, challenge: { ...pending.challenge, can_resend_in: 0 } };
    render(<DeviceVerificationStep pending={ready} onChallenge={vi.fn()} onRestart={onRestart} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.resend_now') }));

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('auth.errors.AUTH_006')));
    expect(screen.getByText(t('auth.errors.AUTH_006'))).toBeInTheDocument();
    expect(screen.getByRole('button', { name: new RegExp(t('auth.verify_otp.resend_now')) })).toBeDisabled();
    expect(onRestart).not.toHaveBeenCalled();
  });

  it('says so and stays when the SMS could not be sent', async () => {
    vi.mocked(resendDeviceCode).mockRejectedValue(
      new ApiClientError({ status: 503, code: 'AUTH_017', messageKey: 'x', message: 'down' }),
    );
    const onRestart = vi.fn();
    const ready = { ...pending, challenge: { ...pending.challenge, can_resend_in: 0 } };
    render(<DeviceVerificationStep pending={ready} onChallenge={vi.fn()} onRestart={onRestart} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.resend_now') }));

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('auth.errors.AUTH_017')));
    expect(onRestart).not.toHaveBeenCalled();
  });

  it('starts over when the resend finds the challenge gone', async () => {
    vi.mocked(resendDeviceCode).mockRejectedValue(
      new ApiClientError({ status: 401, code: 'AUTH_012', messageKey: 'x', message: 'gone' }),
    );
    const onRestart = vi.fn();
    const ready = { ...pending, challenge: { ...pending.challenge, can_resend_in: 0 } };
    render(<DeviceVerificationStep pending={ready} onChallenge={vi.fn()} onRestart={onRestart} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.resend_now') }));

    await waitFor(() => expect(onRestart).toHaveBeenCalled());
  });

  it('keeps the same challenge and restarts the wait when a new code was sent', async () => {
    const fresh = { ...pending.challenge, can_resend_in: 60 };
    vi.mocked(resendDeviceCode).mockResolvedValue(fresh);
    const onChallenge = vi.fn();
    const ready = { ...pending, challenge: { ...pending.challenge, can_resend_in: 0 } };
    render(<DeviceVerificationStep pending={ready} onChallenge={onChallenge} onRestart={vi.fn()} />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.resend_now') }));

    await waitFor(() => expect(onChallenge).toHaveBeenCalledWith({ ...ready, challenge: fresh }));
    expect(resendDeviceCode).toHaveBeenCalledWith(pending.challenge.challenge_token, undefined);
  });
});
