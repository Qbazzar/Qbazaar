'use client';

import { useId } from 'react';
import Link from 'next/link';
import type { UseFormRegisterReturn } from 'react-hook-form';

import { focusRing } from '@/components/design-system/focus-ring';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { FieldError } from './FieldError';

const ACCOUNT_TYPES = [
  { value: 'private', labelKey: 'auth.register.account_type_private', hintKey: 'auth.register.account_type_private_hint' },
  { value: 'business', labelKey: 'auth.register.account_type_business', hintKey: 'auth.register.account_type_business_hint' },
] as const;

/** `.qb-sec`: 500 20 px section title, 26 px above and 6 px below. */
export const sectionTitle = 'mt-[26px] mb-1.5 text-qb-h5 font-medium tracking-normal text-qb-auth-section';

/** Links inside `.qb-terms`: orange and underlined, in the sentence's own size and weight, with no hover change. */
const termsLinkClass = cn('text-qb-brand underline', focusRing);

/** The "How will you use QBazaar?" radio pair of register.html. */
export function AccountTypeRadios({ field }: { field: UseFormRegisterReturn }) {
  const usageId = useId();

  return (
    <div role="radiogroup" aria-labelledby={usageId}>
      <h2 id={usageId} className={sectionTitle}>
        {t('auth.register.usage_question')}
      </h2>
      <div className="mt-3.5 flex gap-3.5">
        {ACCOUNT_TYPES.map(({ value, labelKey, hintKey }) => (
          <label
            key={value}
            className={cn(
              'flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 rounded-qb-md border border-qb-line px-4 py-[15px] text-qb-caption text-qb-ink transition-[border-color,background] duration-150 ease-[ease]',
              'has-[:checked]:border-qb-brand has-[:checked]:bg-qb-brand-soft',
              'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-qb-brand-active',
            )}
          >
            <input
              type="radio"
              value={value}
              aria-labelledby={`${usageId}-${value}-name`}
              aria-describedby={`${usageId}-${value}-hint`}
              className="size-[18px] shrink-0 accent-qb-brand"
              {...field}
            />
            <span className="flex min-w-0 flex-col gap-1">
              <span id={`${usageId}-${value}-name`}>{t(labelKey)}</span>
              <span id={`${usageId}-${value}-hint`} className="text-qb-ink-secondary">
                {t(hintKey)}
              </span>
            </span>
          </label>
        ))}
      </div>
    </div>
  );
}

/** The terms and privacy consent line of register.html, with its error. */
export function TermsCheckbox({ field, error }: { field: UseFormRegisterReturn; error?: string }) {
  return (
    <div className="flex flex-col gap-1.5">
      <label className="mt-5 flex items-start gap-2.5 text-start text-qb-body-sm leading-[1.55] text-qb-auth-terms">
        <input
          type="checkbox"
          className="mt-[3px] size-[17px] shrink-0 accent-qb-ink"
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? 'terms-error' : undefined}
          {...field}
        />
        <span>
          {t('auth.register.terms_prefix')}{' '}
          <Link href="/p/terms" className={termsLinkClass}>
            {t('auth.register.terms_link')}
          </Link>
          {t('auth.register.terms_and')}{' '}
          <Link href="/p/privacy" className={termsLinkClass}>
            {t('auth.register.privacy_link')}
          </Link>
          {t('auth.register.terms_suffix')}
        </span>
      </label>
      <FieldError id="terms-error" message={error} />
    </div>
  );
}
