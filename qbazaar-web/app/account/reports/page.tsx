import { Suspense } from 'react';
import type { Metadata } from 'next';
import { MyReportsClient } from './MyReportsClient';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';

export async function generateMetadata(): Promise<Metadata> {
  await resolveServerLocale();

  return {
    title: t('reports.mine.title'),
  };
}

export default function MyReportsPage() {
  return (
    <Suspense fallback={null}>
      <MyReportsClient />
    </Suspense>
  );
}
