import type { Metadata } from 'next';

import { BankAccountsView } from '@/components/wallet/BankAccountsView';
import { notFoundUnlessPayments } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

// Depends on the language cookie and on a switch that changes at run time: never prerendered in the build.
export const dynamic = 'force-dynamic';

export async function generateMetadata(): Promise<Metadata> {
  await notFoundUnlessPayments();
  await resolveServerLocale();
  return { title: t('orders.bank.title') };
}

export default async function BankAccountsPage() {
  await notFoundUnlessPayments();
  return <BankAccountsView />;
}
