import { toast } from '@/lib/toast';

import { ApiClientError } from '@/lib/api/auth';
import { AuthErrorCode } from '@/lib/api/types';
import { t, translateMaybeKey } from '@/lib/i18n/messages';

/** The code itself was turned down, unlike a network, server or rate-limit error. */
function isCodeRefused(err: unknown): boolean {
  if (!(err instanceof ApiClientError)) return false;
  if (err.code === AuthErrorCode.OtpExpired || err.code === AuthErrorCode.OtpInvalid) return true;
  return err.code === AuthErrorCode.ValidationFailed && Boolean(err.details?.code?.length);
}

/**
 * Maps a failed 6-digit code to the field error (and a toast). A refused code
 * is cleared: left behind, it would be sent again by the first digit of a
 * retype, and the rest of the digits would be lost. A code that was never
 * checked stays, so the person can send it again.
 */
export function handleCodeError(
  err: unknown,
  hooks: { setError: (msg: string) => void; clearCode: () => void },
) {
  if (isCodeRefused(err)) hooks.clearCode();
  if (err instanceof ApiClientError) {
    if (err.code === AuthErrorCode.OtpExpired) {
      const msg = t('auth.errors.AUTH_004');
      hooks.setError(msg);
      toast.error(msg);
      return;
    }
    if (err.code === AuthErrorCode.OtpInvalid) {
      const msg = t('auth.errors.AUTH_005');
      hooks.setError(msg);
      toast.error(msg);
      return;
    }
    if (err.code === AuthErrorCode.ValidationFailed && err.details) {
      const codeErrors = err.details.code ?? err.details.phone;
      if (codeErrors?.length) {
        hooks.setError(codeErrors[0]);
        return;
      }
    }
    const fallback =
      translateMaybeKey(`auth.errors.${err.code}`) || err.message;
    hooks.setError(fallback);
    toast.error(fallback);
    return;
  }
  const fallback = t('auth.errors.unknown');
  hooks.setError(fallback);
  toast.error(fallback);
}
