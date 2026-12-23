import type { Metadata } from 'next';
import { notFound } from 'next/navigation';

import { absoluteUrl, fetchApiRecord } from '@/lib/seo';

import { HelpArticleClient } from './HelpArticleClient';

interface PageProps {
  params: Promise<{ slug: string }>;
}

// The browser reads the article itself, because every normal API read counts a
// view. The server only asks whether it exists (`peek` does not count) so a
// missing one answers 404 and is not cached at the edge as a page.
export async function generateMetadata({ params }: PageProps): Promise<Metadata> {
  const { slug } = await params;

  return {
    title: slug,
    alternates: { canonical: absoluteUrl(`/help/articles/${slug}`) },
  };
}

export default async function HelpArticlePage({ params }: PageProps) {
  const { slug } = await params;

  // A failed read is not a miss: only the API's own "no such article" answer is a 404.
  const { missing } = await fetchApiRecord<unknown>(
    `/api/v1/help/articles/${encodeURIComponent(slug)}?peek=1`,
    'HELP_001',
    300,
  );
  if (missing) notFound();

  return <HelpArticleClient slug={slug} />;
}
