import type { Metadata } from 'next';
import { HydrationBoundary } from '@tanstack/react-query';

import type { CategoryNode } from '@/lib/api/types';
import { categorySeed, fetchPlaces, type SeedParams } from '@/lib/catalog-seed';
import { localized } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';
import { canonicalListingPage, pagedPath, pagedTitle } from '@/lib/listing-canonical';
import { pageMetadata } from '@/lib/page-metadata';
import { fetchApiData } from '@/lib/seo';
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
 * Root-to-category path from the (cached) tree, or null. A miss is not a 404
 * here: the cached tree can predate a new category, so the client decides.
 */
async function findPath(slug: string): Promise<CategoryNode[] | null> {
  const tree = await fetchApiData<CategoryNode[]>('/api/v1/categories/tree');
  return findCategoryPath(tree, slug);
}

export async function generateMetadata({ params, searchParams }: PageProps): Promise<Metadata> {
  const [{ slug }, bag] = await Promise.all([params, searchParams]);
  await resolveServerLocale();

  const path = await findPath(slug);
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

  const path = await findPath(slug);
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
