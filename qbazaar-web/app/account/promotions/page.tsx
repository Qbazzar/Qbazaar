import type { Metadata } from 'next';

import { PromotionsView } from '@/components/promotions/PromotionsView';
import { notFoundUnlessPayments } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

export async function generateMetadata(): Promise<Metadata> {
  await notFoundUnlessPayments();
  await resolveServerLocale();
  return { title: t('orders.promotion.title') };
}

export default async function PromotionsPage() {
  await notFoundUnlessPayments();
  return <PromotionsView />;
}
