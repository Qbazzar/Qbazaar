import type { Metadata } from 'next';

import { WithdrawalView } from '@/components/wallet/WithdrawalView';
import { notFoundUnlessPayments } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

// Depends on the language cookie and on a switch that changes at run time: never prerendered in the build.
export const dynamic = 'force-dynamic';

export async function generateMetadata(): Promise<Metadata> {
  await notFoundUnlessPayments();
  await resolveServerLocale();
  return { title: t('orders.withdrawal.title') };
}

export default async function WithdrawalPage() {
  await notFoundUnlessPayments();
  return <WithdrawalView />;
}
