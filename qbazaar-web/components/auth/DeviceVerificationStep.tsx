'use client';

import { useEffect, useState } from 'react';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import {
  ApiClientError,
  resendDeviceCode,
  verifyNewDevice,
  type DeviceChallenge,
  type DeviceCodeChannel,
} from '@/lib/api/auth';
import { retryAfterSeconds } from '@/lib/api/retry-after';
import { AuthErrorCode } from '@/lib/api/types';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { authSubmitClass } from './AuthFooter';
import { AuthHeading } from './AuthHeading';
import { FieldError } from './FieldError';
import { OtpInput } from './OtpInput';
import { handleCodeError } from './otp-errors';
import { useCompleteSignIn } from './useCompleteSignIn';

const CODE_LENGTH = 6;

/** A sign-in the API held at its new-device check. */
export interface PendingDeviceCheck {
  challenge: DeviceChallenge;
  remember: boolean;
}

interface DeviceVerificationStepProps {
  pending: PendingDeviceCheck;
  /** A fresh challenge after "Resend". */
  onChallenge: (next: PendingDeviceCheck) => void;
  /** Back to the login form, e.g. when the challenge expired. */
  onRestart: () => void;
}

/** "+974 ••• ••45", the design's mask, from the API's masked number. */
function maskedPhone(sentTo: string): string {
  const lastTwo = sentTo.replace(/\D/g, '').slice(-2);
  return `+974 ••• ••${lastTwo}`;
}

/** The subtitle names where the code went: the design's phone mask, or the masked email. */
function subtitleFor(challenge: DeviceChallenge): string {
  if (challenge.channel === 'email') {
    return t('auth.device_check.subtitle_email', { email: `⁦${challenge.sent_to}⁩` });
  }
  return t('auth.device_check.subtitle', { phone: `⁦${maskedPhone(challenge.sent_to)}⁩` });
}

/** The other verified destination, when the account has one. */
function otherChannel(challenge: DeviceChallenge): DeviceCodeChannel | undefined {
  return challenge.available_channels.find((option) => option.channel !== challenge.channel)?.channel;
}

/**
 * verify-identity.html after a login: six boxes for the code the API texted
 * to the account's phone, the red "Resend" line and "Verify". "Resend" asks
 * the API to text a fresh code for the same challenge.
 */
export function DeviceVerificationStep({ pending, onChallenge, onRestart }: DeviceVerificationStepProps) {
  const completeSignIn = useCompleteSignIn();
  const [code, setCode] = useState('');
  const [codeError, setCodeError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [resending, setResending] = useState(false);
  const [resendAt, setResendAt] = useState(() => Date.now() + pending.challenge.can_resend_in * 1000);
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (resendAt <= now) return;
    const id = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, [now, resendAt]);

  const resendSeconds = Math.max(0, Math.ceil((resendAt - now) / 1000));
  const switchTo = otherChannel(pending.challenge);

  const submit = async (value: string) => {
    if (value.length !== CODE_LENGTH) {
      setCodeError(t('auth.errors.otp_invalid_format'));
      return;
    }
    setCodeError(null);
    setSubmitting(true);
    try {
      const data = await verifyNewDevice(
        { challenge_token: pending.challenge.challenge_token, code: value },
        { remember: pending.remember },
      );
      completeSignIn(data);
    } catch (err) {
      setSubmitting(false);
      if (err instanceof ApiClientError && err.code === AuthErrorCode.DeviceChallengeInvalid) {
        toast.error(t('auth.errors.AUTH_012'));
        onRestart();
        return;
      }
      handleCodeError(err, { setError: setCodeError, clearCode: () => setCode('') });
    }
  };

  /** Shows why the new code wasn't sent and never leaves the user without a way forward. */
  const handleResendError = (err: unknown) => {
    const message =
      err instanceof ApiClientError
        ? translateMaybeKey(`auth.errors.${err.code}`) || err.message
        : t('auth.verify_otp.send_failed');
    setCodeError(message);
    toast.error(message);
    if (!(err instanceof ApiClientError)) return;
    if (err.code === AuthErrorCode.DeviceChallengeInvalid) {
      onRestart();
      return;
    }
    if (err.code === AuthErrorCode.AuthRateLimited || err.code === AuthErrorCode.RateLimited) {
      const at = Date.now();
      setResendAt(at + retryAfterSeconds(err) * 1000);
      setNow(at);
    }
  };

  const resend = async (channel?: DeviceCodeChannel) => {
    setResending(true);
    try {
      const challenge = await resendDeviceCode(pending.challenge.challenge_token, channel);
      setCode('');
      setCodeError(null);
      const at = Date.now();
      setResendAt(at + challenge.can_resend_in * 1000);
      setNow(at);
      onChallenge({ ...pending, challenge });
      showDesignToast(t('auth.verify_otp.sent_again'));
    } catch (err) {
      handleResendError(err);
    } finally {
      setResending(false);
    }
  };

  return (
    <div className="text-center">
      <AuthHeading
        title={t('auth.verify_otp.heading')}
        subtitle={subtitleFor(pending.challenge)}
      />
      <form
        method="post"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          void submit(code);
        }}
      >
        <OtpInput
          value={code}
          onChange={(next) => {
            setCodeError(null);
            setCode(next);
          }}
          onComplete={(full) => {
            if (!submitting) void submit(full);
          }}
          length={CODE_LENGTH}
          disabled={submitting}
          ariaInvalid={Boolean(codeError)}
          ariaDescribedBy={codeError ? 'device-code-error' : undefined}
          autoFocus
          className="mt-[34px] mb-1.5"
        />
        <FieldError id="device-code-error" message={codeError ?? undefined} />

        <p className="mt-[18px] text-start text-qb-body font-medium text-qb-auth-resend">
          {t('auth.verify_otp.no_code')}{' '}
          <button
            type="button"
            onClick={() => void resend()}
            disabled={resendSeconds > 0 || resending || submitting}
            className="cursor-pointer underline disabled:cursor-not-allowed disabled:opacity-60"
          >
            {t('auth.verify_otp.resend_now')}
          </button>
          {resendSeconds > 0 ? (
            <span className="ms-1 tabular-nums">{t('auth.verify_otp.resend_wait', { seconds: resendSeconds })}</span>
          ) : null}
        </p>
        {switchTo ? (
          <p className="mt-2 text-start text-qb-body font-medium text-qb-auth-resend">
            <button
              type="button"
              onClick={() => void resend(switchTo)}
              disabled={resendSeconds > 0 || resending || submitting}
              className="cursor-pointer underline disabled:cursor-not-allowed disabled:opacity-60"
            >
              {t(switchTo === 'email' ? 'auth.device_check.switch_to_email' : 'auth.device_check.switch_to_sms')}
            </button>
          </p>
        ) : null}

        <Button
          type="submit"
          fullWidth
          disabled={submitting || code.length !== CODE_LENGTH}
          className={cn(authSubmitClass, 'mx-auto mt-[30px] max-w-[420px]', submitting && 'cursor-progress')}
        >
          {submitting ? (
            <>
              <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
              {t('auth.verify_otp.submitting')}
            </>
          ) : (
            t('auth.verify_otp.submit')
          )}
        </Button>
      </form>
    </div>
  );
}
