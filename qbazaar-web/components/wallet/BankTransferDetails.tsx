'use client';

import { useId, type ReactNode } from 'react';
import Link from 'next/link';
import { toast } from '@/lib/toast';

import { Button } from '@/components/design-system/Button';
import { Notice } from '@/components/design-system/Notice';
import type { PlatformBankAccount } from '@/lib/api/commerce-types';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { formatIbanForDisplay, normalizeIban } from '@/lib/orders/iban';

function copyIban(iban: string) {
  if (!navigator.clipboard) {
    toast.error(t('common.error'));
    return;
  }
  navigator.clipboard
    .writeText(normalizeIban(iban))
    .then(() => toast.success(t('orders.bank_details.copied')))
    .catch(() => toast.error(t('common.error')));
}

function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5 border-b border-qb-line py-3 last:border-b-0 qb-tablet:flex-row qb-tablet:items-center qb-tablet:gap-4">
      <dt className="text-qb-body-sm text-qb-ink-subtle qb-tablet:w-40 qb-tablet:shrink-0">{label}</dt>
      <dd className="min-w-0 flex-1 text-qb-body font-medium text-qb-ink">{children}</dd>
    </div>
  );
}

/**
 * Where to send the transfer, shown under the bank-transfer option of the
 * settlement and promotion forms. Without a configured account the seller is
 * pointed to the Help Centre instead of being left without an address.
 */
export function BankTransferDetails({ account }: { account: PlatformBankAccount | null }) {
  const headingId = useId();

  if (!account) {
    return (
      <Notice tone="neutral" role="status">
        {t('orders.bank_details.unavailable')}{' '}
        <Link href="/help" className="font-medium text-qb-brand underline underline-offset-2">
          {t('orders.bank_details.contact_support')}
        </Link>
      </Notice>
    );
  }

  const locale = getLocale();
  const note = account.note[locale] ?? account.note[locale === 'ar' ? 'en' : 'ar'];

  return (
    <section aria-labelledby={headingId} className="max-w-xl rounded-qb-md border border-qb-line bg-qb-fill px-4 py-1">
      <h3 id={headingId} className="pt-3 text-qb-body font-semibold text-qb-ink-title">
        {t('orders.bank_details.title')}
      </h3>
      <dl>
        <Row label={t('orders.bank_details.bank')}>
          <bdi>{account.bank_name}</bdi>
        </Row>
        <Row label={t('orders.bank_details.beneficiary')}>
          <bdi>{account.beneficiary_name}</bdi>
        </Row>
        <Row label={t('orders.bank_details.iban')}>
          <span className="flex flex-wrap items-center gap-2">
            <span dir="ltr" className="tracking-wide">
              {formatIbanForDisplay(account.iban)}
            </span>
            <Button variant="outline" size="sm" onClick={() => copyIban(account.iban)} aria-label={t('orders.bank_details.copy_label')}>
              {t('orders.bank_details.copy')}
            </Button>
          </span>
        </Row>
        {account.swift ? (
          <Row label={t('orders.bank_details.swift')}>
            <span dir="ltr">{account.swift}</span>
          </Row>
        ) : null}
        {note ? (
          <Row label={t('orders.bank_details.note')}>
            <bdi className="font-normal">{note}</bdi>
          </Row>
        ) : null}
      </dl>
    </section>
  );
}
