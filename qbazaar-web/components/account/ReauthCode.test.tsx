import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/lib/api/account', () => ({ requestReauthCode: vi.fn() }));

import { toast } from '@/lib/toast';

import { requestReauthCode } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { setClientLocale } from '@/lib/i18n/locale';

import { ResendCodeButton, useReauthCode, type ReauthSendResult } from './ReauthCode';

let lastResult: ReauthSendResult | null = null;

function Harness() {
  const reauth = useReauthCode();
  return (
    <ResendCodeButton
      reauth={reauth}
      label="Send"
      onSend={() => {
        void reauth.send().then((result) => {
          lastResult = result;
        });
      }}
    />
  );
}

const cooldown = (details?: Record<string, unknown>) =>
  new ApiClientError({ status: 429, code: 'AUTH_006', messageKey: 'x', message: 'Slow down', details: details as never });

beforeEach(() => {
  setClientLocale('en');
  vi.clearAllMocks();
  lastResult = null;
});

describe('useReauthCode', () => {
  it('waits out the cooldown the AUTH_006 refusal names', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(cooldown({ retry_after: 42 }));
    render(<Harness />);

    await userEvent.click(screen.getByRole('button', { name: 'Send' }));

    const button = await screen.findByRole('button', { name: 'Send (42s)' });
    expect(button).toBeDisabled();
    expect(toast.error).toHaveBeenCalledTimes(1);
    await waitFor(() => expect(lastResult).toBe('cooldown'));
  });

  it('waits a minute when the refusal names no wait', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(cooldown());
    render(<Harness />);

    await userEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(await screen.findByRole('button', { name: 'Send (60s)' })).toBeDisabled();
  });

  it('starts no countdown after any other failure', async () => {
    vi.mocked(requestReauthCode).mockRejectedValue(
      new ApiClientError({ status: 0, code: 'NETWORK_ERROR', messageKey: 'errors.network', message: 'offline' }),
    );
    render(<Harness />);

    await userEvent.click(screen.getByRole('button', { name: 'Send' }));

    await waitFor(() => expect(lastResult).toBe('failed'));
    expect(screen.getByRole('button', { name: 'Send' })).toBeEnabled();
  });

  it('waits the resend time of a code that went out', async () => {
    vi.mocked(requestReauthCode).mockResolvedValue({ expires_in: 600, can_resend_in: 30 });
    render(<Harness />);

    await userEvent.click(screen.getByRole('button', { name: 'Send' }));

    expect(await screen.findByRole('button', { name: 'Send (30s)' })).toBeDisabled();
    await waitFor(() => expect(lastResult).toBe('sent'));
  });
});
