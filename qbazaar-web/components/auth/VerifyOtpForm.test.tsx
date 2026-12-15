import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const search = vi.hoisted(() => ({ value: 'phone=%2B97455123456' }));

vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
  useSearchParams: () => new URLSearchParams(search.value),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  sendOtp: vi.fn(),
  resendOtp: vi.fn(),
  verifyOtp: vi.fn(),
}));

import { ApiClientError, sendOtp, verifyOtp } from '@/lib/api/auth';
import { AuthErrorCode } from '@/lib/api/types';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { VerifyOtpForm } from './VerifyOtpForm';

function renderForm() {
  return render(
    <QueryClientProvider client={new QueryClient()}>
      <VerifyOtpForm />
    </QueryClientProvider>,
  );
}

describe('VerifyOtpForm on the code screen', () => {
  beforeEach(() => {
    setClientLocale('en');
    vi.clearAllMocks();
    search.value = 'phone=%2B97455123456';
    vi.mocked(sendOtp).mockResolvedValue({ can_resend_in: 60 } as never);
  });

  it('leaves the code boxes at rest when the page opens straight on the code, as the design does', async () => {
    renderForm();
    await waitFor(() => expect(sendOtp).toHaveBeenCalled());

    expect(document.activeElement).not.toHaveAttribute('data-otp-box');
  });

  it('shows the Verify button enabled and answers an incomplete code with a message instead of a request', async () => {
    renderForm();
    await waitFor(() => expect(sendOtp).toHaveBeenCalled());

    const verify = screen.getByRole('button', { name: t('auth.verify_otp.submit') });
    expect(verify).toBeEnabled();
    fireEvent.click(verify);

    expect(await screen.findByText(t('auth.errors.otp_invalid_format'))).toBeInTheDocument();
    expect(verifyOtp).not.toHaveBeenCalled();
    expect(document.activeElement).toBe(document.querySelector('[data-otp-box="0"]'));
  });

  it('moves the focus to the first empty box after an incomplete code', async () => {
    renderForm();
    await waitFor(() => expect(sendOtp).toHaveBeenCalled());
    const boxes = () => Array.from(document.querySelectorAll<HTMLInputElement>('input[data-otp-box]'));
    fireEvent.change(boxes()[0], { target: { value: '1' } });
    fireEvent.change(boxes()[1], { target: { value: '2' } });

    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.submit') }));

    await waitFor(() => expect(document.activeElement).toBe(boxes()[2]));
  });

  it('puts the focus in the first box after Send on the number step', async () => {
    search.value = '';
    renderForm();

    fireEvent.change(screen.getByRole('textbox'), { target: { value: '55123456' } });
    fireEvent.click(screen.getByRole('button', { name: t('auth.verify_otp.send') }));

    await waitFor(() => expect(document.activeElement).toBe(document.querySelector('[data-otp-box="0"]')));
  });

  const boxes = () => Array.from(document.querySelectorAll<HTMLInputElement>('input[data-otp-box]'));
  const typedCode = () => boxes().map((box) => box.value).join('');
  const typeCode = (code: string) =>
    code.split('').forEach((digit, index) => fireEvent.change(boxes()[index], { target: { value: digit } }));

  it('clears a wrong code, keeps the message, and sends the retyped code once and whole', async () => {
    vi.mocked(verifyOtp).mockRejectedValueOnce(
      new ApiClientError({ status: 422, code: AuthErrorCode.OtpInvalid, messageKey: 'auth.otp_invalid', message: 'x' }),
    );
    vi.mocked(verifyOtp).mockResolvedValueOnce({} as never);
    renderForm();
    await waitFor(() => expect(sendOtp).toHaveBeenCalled());

    typeCode('111111');
    expect(await screen.findByText(t('auth.errors.AUTH_005'))).toBeInTheDocument();
    await waitFor(() => expect(boxes()[0]).toBeEnabled());
    expect(typedCode()).toBe('');

    typeCode('222222');
    await waitFor(() => expect(verifyOtp).toHaveBeenCalledTimes(2));
    expect(verifyOtp).toHaveBeenLastCalledWith({ phone: '+97455123456', code: '222222' });
  });

  it('keeps the code when it could not be checked, so it can be sent again', async () => {
    vi.mocked(verifyOtp).mockRejectedValueOnce(new Error('network'));
    renderForm();
    await waitFor(() => expect(sendOtp).toHaveBeenCalled());

    typeCode('123456');

    expect(await screen.findByText(t('auth.errors.unknown'))).toBeInTheDocument();
    expect(typedCode()).toBe('123456');
  });
});
