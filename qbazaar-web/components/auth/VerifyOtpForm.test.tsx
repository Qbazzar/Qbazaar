import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
  useSearchParams: () => new URLSearchParams({ phone: '+97455123456' }),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  sendOtp: vi.fn(),
  resendOtp: vi.fn(),
  verifyOtp: vi.fn(),
}));

import { sendOtp, verifyOtp } from '@/lib/api/auth';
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
  });
});
