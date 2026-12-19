'use client';

import { useRouter, useSearchParams } from 'next/navigation';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useEarlyTypingRegister } from '@/hooks/useEarlyTyping';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { Field } from '@/components/design-system/Field';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { Input } from '@/components/design-system/Input';
import { ApiClientError, socialSignIn } from '@/lib/api/auth';
import { AuthErrorCode } from '@/lib/api/types';
import { verifyOtpHref } from '@/lib/auth/phone-gate';
import { getLocale } from '@/lib/i18n/locale';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { safeReturnTo } from '@/lib/navigation/safe-return-to';
import type { SocialProviderId } from '@/lib/social-sign-in';
import { socialSignUpSchema, type SocialSignUpInput } from '@/lib/validation/auth';
import { cn } from '@/lib/utils';
import { useAuthStore } from '@/store/auth';
import { authInputClass, authLinkClass, authSubmitClass } from './AuthFooter';
import { AuthHeading } from './AuthHeading';
import type { PendingDeviceCheck } from './DeviceVerificationStep';
import { fieldErrorText } from './FieldError';
import { PhoneNumberFields } from './PhoneNumberFields';
import { AccountTypeRadios, TermsCheckbox } from './register-parts';

/** A first social sign-in the API verified but could not finish: it has no account for this person yet. */
export interface SocialSignUpPending {
  provider: SocialProviderId;
  providerName: string;
  /** Single-use proof of the verified identity; the API never asks for the code or token again. */
  ticket: string;
  email: string;
  fullName: string;
}

interface SocialCompletionStepProps {
  pending: SocialSignUpPending;
  onDeviceCheck: (pending: PendingDeviceCheck) => void;
  /** Back to the login card, e.g. when the ticket has expired. */
  onRestart: () => void;
}

/**
 * The details a new person adds after their first social sign-in: name,
 * phone, account type and the terms. The email is the provider's and is not
 * editable. The phone stays unverified until the SMS code, as after register.
 */
export function SocialCompletionStep({ pending, onDeviceCheck, onRestart }: SocialCompletionStepProps) {
  const router = useRouter();
  const returnTo = safeReturnTo(useSearchParams().get('from'));
  const setAuth = useAuthStore((s) => s.setAuth);
  const setHydrated = useAuthStore((s) => s.setHydrated);

  const form = useForm<SocialSignUpInput>({
    resolver: zodResolver(socialSignUpSchema),
    defaultValues: {
      full_name: pending.fullName,
      phone: '',
      account_type: 'private',
      language: getLocale(),
      accepted_terms: false as unknown as true,
    },
    mode: 'onBlur',
  });
  const register = useEarlyTypingRegister(form);

  const onSubmit = form.handleSubmit(async (values) => {
    try {
      const result = await socialSignIn(pending.provider, { ...values, ticket: pending.ticket });
      if (result.status === 'device_check') {
        onDeviceCheck({ challenge: result.challenge, credentials: null, remember: true });
        return;
      }
      setAuth({ user: result.data.user, accessToken: result.data.tokens.access_token });
      setHydrated(true);
      showDesignToast(t('auth.register.success'));
      router.replace(`${verifyOtpHref(values.phone, returnTo)}&intro=1`);
    } catch (err) {
      handleError(err, form, onRestart);
    }
  });

  const errors = form.formState.errors;
  const submitting = form.formState.isSubmitting;

  return (
    <>
      <AuthHeading
        title={t('auth.social.complete.heading')}
        subtitle={t('auth.social.complete.subtitle', { provider: pending.providerName })}
      />
      <form method="post" onSubmit={onSubmit} noValidate className="flex flex-col">
        <AccountTypeRadios field={register('account_type')} />

        <Field label={t('auth.social.complete.email_label')} className="mt-[26px]">
          {(control) => (
            <Input {...control} type="email" dir="ltr" readOnly value={pending.email} className={authInputClass} />
          )}
        </Field>

        <Field
          label={t('auth.register.full_name_label')}
          required
          error={fieldErrorText(errors.full_name?.message)}
          className="mt-[18px]"
        >
          {(control) => (
            <Input
              {...control}
              type="text"
              autoComplete="name"
              className={authInputClass}
              placeholder={t('auth.register.full_name_placeholder')}
              {...register('full_name')}
            />
          )}
        </Field>

        <Controller
          control={form.control}
          name="phone"
          render={({ field }) => (
            <PhoneNumberFields
              inputRef={field.ref}
              name={field.name}
              value={field.value}
              onChange={field.onChange}
              onBlur={field.onBlur}
              error={fieldErrorText(errors.phone?.message)}
              className="mt-[18px]"
            />
          )}
        />

        <TermsCheckbox field={register('accepted_terms')} error={errors.accepted_terms?.message} />

        <Button
          type="submit"
          fullWidth
          disabled={submitting}
          className={cn(authSubmitClass, 'mt-[26px]', submitting && 'cursor-progress')}
        >
          {submitting ? (
            <>
              <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
              {t('auth.social.complete.submitting')}
            </>
          ) : (
            t('auth.social.complete.submit')
          )}
        </Button>

        <p className="mt-6 text-center text-qb-body-sm text-qb-auth-muted">
          <button type="button" onClick={onRestart} className={cn(authLinkClass, 'cursor-pointer')}>
            {t('auth.social.complete.back')}
          </button>
        </p>
      </form>
    </>
  );
}

function handleError(err: unknown, form: ReturnType<typeof useForm<SocialSignUpInput>>, onRestart: () => void) {
  if (!(err instanceof ApiClientError)) {
    toast.error(t('auth.errors.unknown'));
    return;
  }
  if (err.code === AuthErrorCode.ValidationFailed && err.details) {
    for (const [field, messages] of Object.entries(err.details)) {
      if (['full_name', 'phone', 'account_type', 'accepted_terms'].includes(field) && messages?.length) {
        form.setError(field as keyof SocialSignUpInput, { type: 'server', message: messages[0] });
      }
    }
    return;
  }
  if (err.code === AuthErrorCode.PhoneExists) {
    form.setError('phone', { type: 'server', message: t('auth.errors.AUTH_008') });
    return;
  }
  toast.error(translateMaybeKey(`auth.errors.${err.code}`) || err.message);
  // The ticket is single-use: once it is spent or expired the person starts over.
  if (err.code === AuthErrorCode.SocialTokenInvalid || err.code === AuthErrorCode.RegistrationRequired) onRestart();
}
