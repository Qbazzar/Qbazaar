import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { HydrationBoundary } from '@tanstack/react-query';
import { cache } from 'react';

import type { CategoryNode } from '@/lib/api/types';
import { categorySeed, fetchPlaces, type SeedParams } from '@/lib/catalog-seed';
import { localized } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';
import { canonicalListingPage, pagedPath, pagedTitle } from '@/lib/listing-canonical';
import { pageMetadata } from '@/lib/page-metadata';
import { fetchApiData, fetchApiRecord } from '@/lib/seo';
import { findCategoryPath } from '@/store/categories';
import { CategoryJsonLd } from '@/components/seo/CategoryJsonLd';
import { resolveCategoryPath } from '@/components/catalog/resolved-category';
import { ResultsFocusProvider } from '@/components/catalog/results-focus';
import { QatarPlacesProvider } from '@/components/locations/QatarPlacesProvider';
import { CategoryDetailClient } from './CategoryDetailClient';

interface PageProps {
  params: Promise<{ slug: string }>;
  searchParams: Promise<SeedParams>;
}

/**
 * Root-to-category path from the (cached) tree, or null. The cached tree can
 * predate a new category, so a miss is confirmed against the category itself
 * (only on the miss path) before the page answers 404. A failed read of either
 * is not a miss: the page then renders and the client decides.
 */
const findPath = cache(async (slug: string): Promise<{ path: CategoryNode[] | null; missing: boolean }> => {
  const tree = await fetchApiData<CategoryNode[]>('/api/v1/categories/tree');
  const path = findCategoryPath(tree, slug);
  if (path || !tree) return { path, missing: false };

  const { missing } = await fetchApiRecord<unknown>(`/api/v1/categories/${encodeURIComponent(slug)}`, 'CAT_001', 300);
  return { path: null, missing };
});

export async function generateMetadata({ params, searchParams }: PageProps): Promise<Metadata> {
  const [{ slug }, bag] = await Promise.all([params, searchParams]);
  await resolveServerLocale();

  const { path } = await findPath(slug);
  const name = (path && localized(path[path.length - 1].name)) || slug;
  const page = canonicalListingPage(bag);

  return pageMetadata({
    title: pagedTitle(name, page),
    description: t('brand.category_description', { name }),
    path: pagedPath(`/c/${slug}`, page),
  });
}

/**
 * Category page — `/c/{slug}`. The server resolves the category for the
 * title, the breadcrumb JSON-LD and the first paint of the header; the
 * listing itself is a client island over the existing queries, seeded with
 * the first page of results so the first HTML already holds the cards. The
 * page renders per request, so the island needs no Suspense boundary for
 * `useSearchParams`; without one the cards are in the first HTML instead of
 * streaming in after it, where React holds a boundary's reveal for up to 300 ms.
 */
export default async function CategoryDetailPage({ params, searchParams }: PageProps) {
  const [{ slug }, bag, locale] = await Promise.all([params, searchParams, resolveServerLocale()]);

  const { path, missing } = await findPath(slug);
  if (missing) notFound();

  const category = path ? resolveCategoryPath(path) : null;
  const [seed, places] = await Promise.all([category ? categorySeed(bag, category, locale) : undefined, fetchPlaces()]);

  return (
    <>
      <CategoryJsonLd slug={slug} category={category} seed={seed} />
      <QatarPlacesProvider places={places ?? undefined}>
        <HydrationBoundary state={seed}>
          <ResultsFocusProvider>
            <CategoryDetailClient slug={slug} initial={category} />
          </ResultsFocusProvider>
        </HydrationBoundary>
      </QatarPlacesProvider>
    </>
  );
}
