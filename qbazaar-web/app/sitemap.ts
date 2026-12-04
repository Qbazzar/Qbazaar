import type { MetadataRoute } from 'next';

import { fetchApiData, siteUrl } from '@/lib/seo';

/**
 * Public, indexable static routes. `/search` is left out: its pages are
 * noindex, and a sitemap that lists a noindex page is an error to Google.
 */
const STATIC_PATHS = ['', '/ads', '/categories', '/companies', '/help', '/support'];

type CategoryNode = { slug?: string; children?: CategoryNode[] };

function flattenCategorySlugs(nodes: CategoryNode[] | null): string[] {
  if (!Array.isArray(nodes)) return [];

  const slugs: string[] = [];
  for (const node of nodes) {
    if (node?.slug) slugs.push(node.slug);
    if (Array.isArray(node?.children)) {
      slugs.push(...flattenCategorySlugs(node.children));
    }
  }

  return slugs;
}

/**
 * `/sitemap.xml`: the static routes and every category. The ads and the
 * company pages are too many for one file and have their own sitemap
 * indexes (`/sitemaps/ads.xml`, `/sitemaps/companies.xml`, see
 * lib/sitemaps.ts), which robots.txt lists next to this one.
 *
 * No `lastModified` here: these pages have no change date of their own, and
 * a stamp that always says "now" teaches crawlers to ignore the real ones.
 * The category tree degrades to "skip" rather than failing the sitemap.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = siteUrl();

  const entries: MetadataRoute.Sitemap = STATIC_PATHS.map((path) => ({
    url: `${base}${path}`,
    changeFrequency: 'daily',
    priority: path === '' ? 1 : 0.7,
  }));

  const categories = await fetchApiData<CategoryNode[]>('/api/v1/categories/tree');
  for (const slug of flattenCategorySlugs(categories)) {
    entries.push({
      url: `${base}/c/${slug}`,
      changeFrequency: 'daily',
      priority: 0.6,
    });
  }

  return entries;
}
