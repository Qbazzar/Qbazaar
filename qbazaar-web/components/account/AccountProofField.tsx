'use client';

/**
 * How the user proves it is them before a password change or an account
 * deletion, as the mobile app's AccountProofField: the current password, or
 * the 6-digit code `POST /account/reauth-code` emails. An account made with
 * an emailed or texted code has no password and only gets the code; one with
 * a password starts on it and can switch to the code. The code part is the
 * security-code step of the email and phone changes, inline.
 */
import { useId, useState, type ReactNode } from 'react';

import { FieldError } from '@/components/auth/FieldError';
import { OtpInput } from '@/components/auth/OtpInput';
import { focusRing } from '@/components/design-system/focus-ring';
import type { AccountProof } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import type { ProofMethod } from '@/lib/validation/account';
import { useAuthStore } from '@/store/auth';

import { apiErrorMessage } from './api-error-message';
import { isCooldown, isReauthCode, REAUTH_CODE_LENGTH, ResendCodeButton, useReauthCode } from './ReauthCode';

/**
 * Until the user picks, an account with a password starts on the password,
 * even when the profile only arrives after the dialog opened. Without one, or
 * while the profile has not said, only the code: the API takes the code from
 * every account, while it refuses a password from an account that has none.
 */
export function proofMethodOf(hasPassword: boolean | undefined, chosen: ProofMethod | null) {
  const canUsePassword = hasPassword === true;
  const method: ProofMethod = canUsePassword ? (chosen ?? 'password') : 'code';
  return { method, canUsePassword };
}

function sendErrorMessage(err: unknown): string {
  return isCooldown(err) ? t('account.proof.cooldown') : apiErrorMessage(err);
}

/** The proof state of one dialog; `hasPassword` is the profile's `has_password`, undefined until it arrives. */
export function useAccountProof(hasPassword: boolean | undefined) {
  const [chosen, setChosen] = useState<ProofMethod | null>(null);
  const [code, setCodeValue] = useState('');
  const [codeError, setCodeError] = useState<string | null>(null);
  // The boxes show once a code is on its way, and after a cooldown refusal too: the earlier code still works.
  const [codeAsked, setCodeAsked] = useState(false);
  const reauth = useReauthCode({ errorMessage: sendErrorMessage });
  const { method, canUsePassword } = proofMethodOf(hasPassword, chosen);

  const requestCode = async () => {
    setCodeError(null);
    if ((await reauth.send()) === 'failed') return;
    setChosen('code');
    setCodeAsked(true);
  };

  const setCode = (next: string) => {
    setCodeError(null);
    setCodeValue(next);
  };

  const switchTo = (next: ProofMethod) => {
    setChosen(next);
    setCodeError(null);
  };

  /** With the code method: the code as the proof, or null after saying under it what is missing. */
  const codeProof = (): AccountProof | null => {
    if (isReauthCode(code)) return { reauth_code: code };
    setCodeError(t(codeAsked ? 'auth.errors.otp_invalid_format' : 'account.proof.code_required'));
    return null;
  };

  /** Back to the first state when a dialog closes; the resend countdown stays, as the API's does. */
  const reset = () => {
    setChosen(null);
    setCodeValue('');
    setCodeError(null);
    setCodeAsked(false);
  };

  return { method, canUsePassword, switchTo, code, setCode, codeError, setCodeError, codeAsked, requestCode, reauth, codeProof, reset };
}

export type AccountProofState = ReturnType<typeof useAccountProof>;

interface AccountProofFieldProps {
  proof: AccountProofState;
  /** The current-password field, registered and styled by the form that holds it. */
  passwordField: ReactNode;
  /** The brand star on the code label, as on the form's other required fields. */
  required?: boolean;
  /** Called after a switch, e.g. to clear the hidden password field's error. */
  onSwitch?: (method: ProofMethod) => void;
}

export function AccountProofField({ proof, passwordField, required, onSwitch }: AccountProofFieldProps) {
  const email = useAuthStore((s) => s.user?.email ?? '');
  const labelId = useId();
  const errorId = useId();

  const switchTo = (next: ProofMethod) => {
    proof.switchTo(next);
    onSwitch?.(next);
  };

  if (proof.method === 'password') {
    return (
      <div className="flex flex-col gap-2">
        {passwordField}
        <SwitchLink onClick={() => switchTo('code')}>{t('account.proof.use_code')}</SwitchLink>
      </div>
    );
  }

  const send = () => void proof.requestCode();
  const error = <FieldError id={errorId} message={proof.codeError ?? undefined} />;

  return (
    <div role="group" aria-labelledby={labelId} className="flex flex-col gap-2 text-start">
      <span id={labelId} className="text-qb-body text-qb-ink-body">
        {t('account.proof.code_label')}
        {required ? (
          <span aria-hidden="true" className="text-qb-brand">
            {' *'}
          </span>
        ) : null}
      </span>
      {proof.codeAsked ? (
        <>
          <p className="text-qb-body-sm text-qb-ink-secondary">{t('account.contact.reauth_sent', { email })}</p>
          <OtpInput
            value={proof.code}
            onChange={proof.setCode}
            length={REAUTH_CODE_LENGTH}
            ariaLabel={t('account.proof.code_label')}
            ariaInvalid={Boolean(proof.codeError)}
            ariaDescribedBy={proof.codeError ? errorId : undefined}
            autoFocus
            className="my-2"
          />
          {error}
          <p className="text-qb-caption text-qb-ink-secondary">
            {t('auth.verify_otp.no_code')}{' '}
            <ResendCodeButton reauth={proof.reauth} label={t('auth.verify_otp.resend_now')} onSend={send} />
          </p>
        </>
      ) : (
        <>
          <p className="text-qb-body-sm text-qb-ink-secondary">
            {t('account.proof.code_hint', { email })}{' '}
            <ResendCodeButton reauth={proof.reauth} label={t('account.proof.send_code')} onSend={send} />
          </p>
          {error}
        </>
      )}
      {proof.canUsePassword ? (
        <SwitchLink onClick={() => switchTo('password')}>{t('account.proof.use_password')}</SwitchLink>
      ) : null}
    </div>
  );
}

function SwitchLink({ onClick, children }: { onClick: () => void; children: ReactNode }) {
  return (
    <p className="text-qb-caption">
      <button type="button" onClick={onClick} className={cn('cursor-pointer font-medium text-qb-brand underline', focusRing)}>
        {children}
      </button>
    </p>
  );
}
