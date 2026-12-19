'use client';

import { useCallback, useId, useRef, type FormEvent } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useEarlyTypingRef, useEarlyTypingRegister } from '@/hooks/useEarlyTyping';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { showDesignToast } from '@/components/design-system/design-toast';
import { Field } from '@/components/design-system/Field';
import { LoaderCircleIcon } from '@/components/design-system/icons';
import { Input } from '@/components/design-system/Input';
import { cn } from '@/lib/utils';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { getLocale } from '@/lib/i18n/locale';
import { registerSchema, type RegisterInput } from '@/lib/validation/auth';
import { ApiClientError, register as apiRegister } from '@/lib/api/auth';
import { useAuthStore } from '@/store/auth';
import { AuthErrorCode } from '@/lib/api/types';
import { loginHref, verifyOtpHref } from '@/lib/auth/phone-gate';
import { safeReturnTo } from '@/lib/navigation/safe-return-to';
import { AuthFooter, authInputClass, authLinkClass, authSubmitClass } from './AuthFooter';
import { fieldErrorText } from './FieldError';
import { PasswordInput } from './PasswordInput';
import { PhoneNumberFields, localDigitsOf, toQatarPhone } from './PhoneNumberFields';
import { AccountTypeRadios, TermsCheckbox, sectionTitle } from './register-parts';
import { Turnstile, type TurnstileHandle } from './Turnstile';

export function RegisterForm() {
  const router = useRouter();
  const returnTo = safeReturnTo(useSearchParams().get('from'));
  const setAuth = useAuthStore((s) => s.setAuth);
  const setHydrated = useAuthStore((s) => s.setHydrated);
  const turnstile = useRef<TurnstileHandle>(null);
  const detailsId = useId();
  const passwordHintId = useId();

  const form = useForm<RegisterInput>({
    resolver: zodResolver(registerSchema),
    defaultValues: {
      full_name: '',
      email: '',
      phone: '',
      password: '',
      account_type: 'private',
      language: getLocale(),
      accepted_terms: false as unknown as true,
    },
    mode: 'onBlur',
  });
  const register = useEarlyTypingRegister(form);
  const adoptPhone = useEarlyTypingRef(
    useCallback(
      (typed: string | boolean) => form.setValue('phone', toQatarPhone(localDigitsOf(String(typed)))),
      [form.setValue],
    ),
  );

  // handleSubmit runs inside the event, so the Turnstile ref is never read while rendering.
  const onSubmit = (event: FormEvent<HTMLFormElement>) =>
    form.handleSubmit(async (values) => {
      try {
        const data = await apiRegister(values, await turnstile.current?.getToken());
        setAuth({ user: data.user, accessToken: data.tokens.access_token });
        setHydrated(true);
        showDesignToast(t('auth.register.success'));
        // The reference journey: sign-up → "Verify Your Identity" → number → code.
        router.replace(`${verifyOtpHref(values.phone, returnTo)}&intro=1`);
      } catch (err) {
        handleSubmitError(err, form);
      } finally {
        turnstile.current?.reset();
      }
    })(event);

  const errors = form.formState.errors;
  const submitting = form.formState.isSubmitting;

  return (
    <form method="post" onSubmit={onSubmit} noValidate className="flex flex-col">
      <AccountTypeRadios field={register('account_type')} />

      <div role="group" aria-labelledby={detailsId}>
        <h2 id={detailsId} className={sectionTitle}>
          {t('auth.register.login_details')}
        </h2>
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

        <Field
          label={t('auth.register.email_label')}
          required
          error={fieldErrorText(errors.email?.message)}
          className="mt-[18px]"
        >
          {(control) => (
            <Input
              {...control}
              type="email"
              autoComplete="email"
              dir="ltr"
              className={cn(authInputClass, 'rtl:placeholder:text-right')}
              placeholder={t('auth.register.email_placeholder')}
              {...register('email')}
            />
          )}
        </Field>

        <Controller
          control={form.control}
          name="phone"
          render={({ field }) => (
            <PhoneNumberFields
              inputRef={(el) => {
                field.ref(el);
                adoptPhone(el);
              }}
              name={field.name}
              value={field.value}
              onChange={field.onChange}
              onBlur={field.onBlur}
              error={fieldErrorText(errors.phone?.message)}
              className="mt-[18px]"
            />
          )}
        />

        <Field
          label={t('auth.register.password_label')}
          required
          error={fieldErrorText(errors.password?.message)}
          className="mt-[18px]"
        >
          {(control) => (
            <PasswordInput
              auth
              {...control}
              aria-describedby={[control['aria-describedby'], passwordHintId].filter(Boolean).join(' ')}
              autoComplete="new-password"
              placeholder={t('auth.register.password_placeholder')}
              {...register('password')}
            />
          )}
        </Field>
        {/* Outside the Field, so the field's own box (and its place in the form) stays the one the design draws. */}
        <p id={passwordHintId} className="mt-2 text-qb-caption text-qb-ink-subtle">
          {t('auth.register.password_hint')}
        </p>
      </div>

      <TermsCheckbox field={register('accepted_terms')} error={errors.accepted_terms?.message} />

      <Turnstile ref={turnstile} />

      <Button
        type="submit"
        fullWidth
        disabled={submitting}
        className={cn(authSubmitClass, 'mt-[26px]', submitting && 'cursor-progress')}
      >
        {submitting ? (
          <>
            <LoaderCircleIcon className="animate-spin" aria-hidden="true" />
            {t('auth.register.submitting')}
          </>
        ) : (
          t('auth.register.submit_free')
        )}
      </Button>

      <AuthFooter>
        {t('auth.register.have_account')}{' '}
        <Link href={returnTo === '/' ? '/login' : loginHref(returnTo)} className={authLinkClass}>
          {t('auth.register.go_to_login')}
        </Link>
      </AuthFooter>
    </form>
  );
}

function handleSubmitError(
  err: unknown,
  form: ReturnType<typeof useForm<RegisterInput>>,
) {
  if (err instanceof ApiClientError) {
    if (err.code === AuthErrorCode.ValidationFailed && err.details) {
      const known: (keyof RegisterInput)[] = [
        'full_name',
        'email',
        'phone',
        'password',
        'account_type',
        'language',
        'accepted_terms',
      ];
      for (const [field, messages] of Object.entries(err.details)) {
        if ((known as string[]).includes(field) && messages?.length) {
          form.setError(field as keyof RegisterInput, {
            type: 'server',
            message: messages[0],
          });
        }
      }
      return;
    }
    if (err.code === AuthErrorCode.EmailExists) {
      form.setError('email', {
        type: 'server',
        message: t('auth.errors.AUTH_007'),
      });
      return;
    }
    if (err.code === AuthErrorCode.PhoneExists) {
      form.setError('phone', {
        type: 'server',
        message: t('auth.errors.AUTH_008'),
      });
      return;
    }
    const fallback =
      translateMaybeKey(`auth.errors.${err.code}`) || err.message;
    toast.error(fallback);
    return;
  }
  toast.error(t('auth.errors.unknown'));
}
