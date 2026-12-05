'use client';

/**
 * PasswordChangeForm — `PUT /account/password`.
 *
 * The "Change Password" dialog of account.html: current, new and confirm.
 * The current password is the proof the API asks for; an account made with
 * an emailed or texted code has none, so it confirms with the emailed code
 * instead and sets its first password here (AccountProofField).
 * On success: success toast + reset form fields, and the caller closes the
 * dialog. The API signs the other devices out, which the toast says.
 */
import { useMemo, type FormEvent } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { toast } from '@/lib/toast';

import { showDesignToast } from '@/components/design-system/design-toast';
import { Field } from '@/components/design-system/Field';
import { fieldErrorText } from '@/components/auth/FieldError';
import { PasswordInput } from '@/components/auth/PasswordInput';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import {
  changePasswordSchema,
  type ChangePasswordInput,
} from '@/lib/validation/account';
import { changePassword } from '@/lib/api/account';
import { ApiClientError } from '@/lib/api/auth';
import { AuthErrorCode, UserErrorCode, type AccountProfile, type AccountProof } from '@/lib/api/types';
import { accountKeys } from '@/lib/queries/account';
import { AccountDialogActions, accountCancelClass, accountInputClass, accountSaveClass } from './AccountDialog';
import { AccountProofField, useAccountProof, type AccountProofState } from './AccountProofField';

export interface PasswordChangeFormProps {
  /** The profile's `has_password`; undefined until it arrives. */
  hasPassword?: boolean;
  /** Called after a successful change, e.g. to close the dialog. */
  onDone?: () => void;
  onCancel?: () => void;
}

const EMPTY_VALUES: ChangePasswordInput = {
  current_password: '',
  new_password: '',
  password_confirmation: '',
};

export function PasswordChangeForm({ hasPassword, onDone, onCancel }: PasswordChangeFormProps) {
  const queryClient = useQueryClient();
  const proof = useAccountProof(hasPassword);
  // react-hook-form reads the latest resolver on every validation, so a switch of proof applies at once.
  const resolver = useMemo(() => zodResolver(changePasswordSchema(proof.method)), [proof.method]);
  const form = useForm<ChangePasswordInput>({
    resolver,
    mode: 'onBlur',
    defaultValues: EMPTY_VALUES,
  });

  const mutation = useMutation({
    mutationFn: changePassword,
    onSuccess: () => {
      // The account has a password from now on, so the next change asks for it.
      queryClient.setQueryData<AccountProfile>(accountKeys.profile(), (profile) =>
        profile ? { ...profile, has_password: true } : profile,
      );
      showDesignToast(t(hasPassword === false ? 'account.security.set_success' : 'account.security.success'));
      form.reset(EMPTY_VALUES);
      onDone?.();
    },
  });

  const onSubmit = (event: FormEvent<HTMLFormElement>) => {
    // Checked before the other fields so a missing code shows together with their errors.
    const codeProof = proof.method === 'code' ? proof.codeProof() : null;
    void form.handleSubmit(async (values) => {
      const accountProof: AccountProof | null =
        proof.method === 'password' ? { password: values.current_password } : codeProof;
      if (!accountProof) return;
      try {
        await mutation.mutateAsync({
          proof: accountProof,
          new_password: values.new_password,
          password_confirmation: values.password_confirmation,
        });
      } catch (err) {
        handleSubmitError(err, form, proof);
      }
    })(event);
  };

  const errors = form.formState.errors;
  const submitting = form.formState.isSubmitting || mutation.isPending;

  const passwordField = (name: keyof ChangePasswordInput, labelKey: string, autoComplete: string) => (
    <Field label={t(labelKey)} error={fieldErrorText(errors[name]?.message)}>
      {(control) => (
        <PasswordInput
          {...control}
          required
          aria-required="true"
          autoComplete={autoComplete}
          placeholder="*******"
          className={cn(accountInputClass, 'pe-12')}
          {...form.register(name)}
        />
      )}
    </Field>
  );

  return (
    <form onSubmit={onSubmit} noValidate className="flex flex-col gap-[18px] text-start">
      <AccountProofField
        proof={proof}
        passwordField={passwordField('current_password', 'account.security.current_password_label', 'current-password')}
        onSwitch={() => form.clearErrors('current_password')}
      />
      {passwordField('new_password', 'account.security.new_password_label', 'new-password')}
      {passwordField('password_confirmation', 'account.security.password_confirmation_label', 'new-password')}

      <AccountDialogActions className="mt-2">
        <button type="submit" disabled={submitting} className={cn(accountSaveClass, submitting && 'cursor-progress')}>
          {submitting ? <LoaderCircleIcon className="animate-spin" aria-hidden="true" /> : null}
          {t('common.save')}
        </button>
        {onCancel ? (
          <button type="button" onClick={onCancel} disabled={submitting} className={accountCancelClass}>
            {t('common.cancel')}
          </button>
        ) : null}
      </AccountDialogActions>
    </form>
  );
}

function handleSubmitError(
  err: unknown,
  form: ReturnType<typeof useForm<ChangePasswordInput>>,
  proof: AccountProofState,
) {
  if (err instanceof ApiClientError) {
    if (err.code === AuthErrorCode.ValidationFailed && err.details) {
      // The API validates the new password under the key `password` (Laravel's
      // `confirmed` rule), while the form field is `new_password` — map it so
      // the "password too weak / same as current" message actually shows.
      const fieldMap: Record<string, keyof ChangePasswordInput> = {
        current_password: 'current_password',
        password: 'new_password',
        new_password: 'new_password',
        password_confirmation: 'password_confirmation',
      };
      let mapped = false;
      for (const [field, messages] of Object.entries(err.details)) {
        if (!messages?.length) continue;
        if (field === 'reauth_code') {
          proof.setCodeError(messages[0]);
          mapped = true;
          continue;
        }
        const formField = fieldMap[field];
        if (formField) {
          form.setError(formField, {
            type: 'server',
            message: messages[0],
          });
          mapped = true;
        }
      }
      if (mapped) return;
    }
    if (err.code === UserErrorCode.PasswordCurrentRequired) {
      const msg = t('account.errors.USER_004');
      form.setError('current_password', { type: 'server', message: msg });
      toast.error(msg);
      return;
    }
    // A wrong, expired or spent code shows under the boxes, as in the email and phone changes.
    if (err.code === 'ACCOUNT_001') {
      proof.setCodeError(t('account.errors.ACCOUNT_001'));
      return;
    }
    const fallback =
      translateMaybeKey(`account.errors.${err.code}`) ||
      translateMaybeKey(`auth.errors.${err.code}`) ||
      err.message;
    toast.error(fallback);
    return;
  }
  toast.error(t('auth.errors.unknown'));
}
