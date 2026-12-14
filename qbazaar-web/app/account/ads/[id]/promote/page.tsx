import type { Metadata } from 'next';

import { PromoteAdView } from '@/components/promotions/PromoteAdView';
import { notFoundUnlessPayments } from '@/lib/features-server';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

// Depends on the language cookie and on a switch that changes at run time: never prerendered in the build.
export const dynamic = 'force-dynamic';

interface PageProps {
  params: Promise<{ id: string }>;
  searchParams: Promise<{ type?: string | string[] }>;
}

export async function generateMetadata(): Promise<Metadata> {
  await notFoundUnlessPayments();
  await resolveServerLocale();
  return { title: t('orders.promotion.page_title') };
}

export default async function PromoteAdPage({ params, searchParams }: PageProps) {
  await notFoundUnlessPayments();
  const [{ id }, { type }] = await Promise.all([params, searchParams]);
  return <PromoteAdView adId={id} initialType={typeof type === 'string' ? type : undefined} />;
}
