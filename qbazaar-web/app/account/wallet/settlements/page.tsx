import type { Metadata } from 'next';

import { SettlementView } from '@/components/wallet/SettlementView';
import { notFoundUnlessPayments } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

// Depends on the language cookie and on a switch that changes at run time: never prerendered in the build.
export const dynamic = 'force-dynamic';

export async function generateMetadata(): Promise<Metadata> {
  await notFoundUnlessPayments();
  await resolveServerLocale();
  return { title: t('orders.settlement.title') };
}

export default async function SettlementPage() {
  await notFoundUnlessPayments();
  return <SettlementView />;
}
