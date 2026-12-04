'use client';

/**
 * The emailed step-up code (`POST /account/reauth-code`) shared by the email
 * and phone changes, the password change and the account deletion: the send
 * with its resend countdown, and the "Resend" link that waits it out.
 */
import { useEffect, useState } from 'react';
import { toast } from '@/lib/toast';

import { requestReauthCode } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { retryAfterSeconds } from '@/lib/api/retry-after';
import { AuthErrorCode } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';

import { apiErrorMessage } from './api-error-message';

export const REAUTH_CODE_LENGTH = 6;

/** Six digits, the shape of every code the API emails or texts. */
export const isReauthCode = (code: string) => /^\d{6}$/.test(code);

/**
 * `cooldown`: the API refused because a code went out moments ago
 * (AUTH_006); that earlier code is still valid, and the resend waits out the
 * seconds the refusal names.
 */
export type ReauthSendResult = 'sent' | 'cooldown' | 'failed';

interface ReauthCodeOptions {
  /** The toast for a failed send; the account's own wording by default. */
  errorMessage?: (err: unknown) => string;
}

/** Asks the API to email the step-up code, with its resend cooldown. */
export function useReauthCode({ errorMessage = apiErrorMessage }: ReauthCodeOptions = {}) {
  const [sending, setSending] = useState(false);
  const [resendAt, setResendAt] = useState(0);
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (resendAt <= now) return;
    const id = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, [now, resendAt]);

  const send = async (): Promise<ReauthSendResult> => {
    setSending(true);
    try {
      const data = await requestReauthCode();
      const at = Date.now();
      setResendAt(at + data.can_resend_in * 1000);
      setNow(at);
      return 'sent';
    } catch (err) {
      toast.error(errorMessage(err));
      if (!isCooldown(err)) return 'failed';
      const at = Date.now();
      setResendAt(at + retryAfterSeconds(err) * 1000);
      setNow(at);
      return 'cooldown';
    } finally {
      setSending(false);
    }
  };

  return { send, sending, waitSeconds: Math.max(0, Math.ceil((resendAt - now) / 1000)) };
}

export type ReauthCode = ReturnType<typeof useReauthCode>;

export function isCooldown(err: unknown): err is ApiClientError {
  return err instanceof ApiClientError && err.code === AuthErrorCode.AuthRateLimited;
}

/** "Resend" (or any send label) that stays disabled, with the seconds left, until the API allows another code. */
export function ResendCodeButton({ reauth, label, onSend }: { reauth: ReauthCode; label: string; onSend: () => void }) {
  return (
    <button
      type="button"
      onClick={onSend}
      disabled={reauth.sending || reauth.waitSeconds > 0}
      className="cursor-pointer font-medium text-qb-brand underline disabled:cursor-not-allowed disabled:opacity-60"
    >
      {label}
      {reauth.waitSeconds > 0 ? ` ${t('auth.verify_otp.resend_wait', { seconds: reauth.waitSeconds })}` : ''}
    </button>
  );
}
