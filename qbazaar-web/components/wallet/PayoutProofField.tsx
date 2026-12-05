'use client';

/**
 * The proof the API asks for before a payout account is added or removed,
 * as for the password change and the account deletion: the current
 * password, or the emailed code for an account without one
 * (AccountProofField). A refused proof shows under its own field.
 */
import { useState } from 'react';

import { AccountProofField, useAccountProof } from '@/components/account/AccountProofField';
import { apiErrorMessage } from '@/components/account/api-error-message';
import { PasswordInput } from '@/components/auth/PasswordInput';
import { Field } from '@/components/design-system/Field';
import { ApiClientError } from '@/lib/api/auth';
import { retryAfterSeconds } from '@/lib/api/retry-after';
import type { AccountProof } from '@/lib/api/types';
import { t } from '@/lib/i18n/messages';
import { fieldErrors } from '@/lib/orders/errors';
import { useAccountProfileQuery } from '@/lib/queries/account';

export function usePayoutProof() {
  const { data: profile } = useAccountProfileQuery();
  const proof = useAccountProof(profile?.has_password);
  const [password, setPasswordValue] = useState('');
  const [passwordError, setPasswordError] = useState<string | undefined>();

  const setPassword = (next: string) => {
    setPasswordError(undefined);
    setPasswordValue(next);
  };

  /** The proof to send, or null after saying under its field what is missing. */
  const value = (): AccountProof | null => {
    if (proof.method === 'code') return proof.codeProof();
    if (password !== '') return { password };
    setPasswordError(t('orders.bank.password_required'));
    return null;
  };

  /**
   * A wrong password (USER_004) or code (ACCOUNT_001), the password locked
   * after repeated misses (AUTH_006) or a proof field the API refused:
   * shown under the field, true. Anything else is the caller's to show.
   */
  const showError = (error: unknown): boolean => {
    if (!(error instanceof ApiClientError)) return false;
    const fields = fieldErrors(error);
    if (fields.password || error.code === 'USER_004') {
      setPasswordError(fields.password ?? apiErrorMessage(error));
      return true;
    }
    if (fields.reauth_code || error.code === 'ACCOUNT_001') {
      proof.setCodeError(fields.reauth_code ?? apiErrorMessage(error));
      return true;
    }
    if (error.code === 'AUTH_006') {
      setPasswordError(t('orders.bank.password_locked', { minutes: Math.max(1, Math.ceil(retryAfterSeconds(error) / 60)) }));
      return true;
    }
    return false;
  };

  /** Back to the first state after a save or when a dialog closes: a spent code is never offered again. */
  const reset = () => {
    proof.reset();
    setPasswordValue('');
    setPasswordError(undefined);
  };

  return { proof, password, setPassword, passwordError, clearPasswordError: () => setPasswordError(undefined), value, showError, reset };
}

export type PayoutProofState = ReturnType<typeof usePayoutProof>;

export function PayoutProofField({ state, className }: { state: PayoutProofState; className?: string }) {
  const passwordField = (
    <Field label={t('account.security.current_password_label')} hint={t('orders.bank.proof_hint')} error={state.passwordError} required>
      {(control) => (
        <PasswordInput
          {...control}
          autoComplete="current-password"
          placeholder="••••••••"
          value={state.password}
          onChange={(event) => state.setPassword(event.target.value)}
        />
      )}
    </Field>
  );

  return (
    <div className={className}>
      <AccountProofField proof={state.proof} passwordField={passwordField} required onSwitch={state.clearPasswordError} />
    </div>
  );
}
