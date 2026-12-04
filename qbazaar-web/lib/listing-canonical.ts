import { countActiveFilters } from '@/components/catalog/filters/filter-values';
import { parseListingQuery } from '@/components/catalog/listing-query';
import { t } from '@/lib/i18n/messages';

/** A page's `searchParams` as Next hands them over. */
export type SearchParamsBag = Record<string, string | string[] | undefined>;

/** The bag as the listing reads it: the first value of a repeated key. */
function toSearchParams(bag: SearchParamsBag): URLSearchParams {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(bag)) {
    const first = Array.isArray(value) ? value[0] : value;
    if (first !== undefined) params.set(key, first);
  }
  return params;
}

/**
 * The page number the canonical URL of a listing (`/ads`, `/c/{slug}`) keeps.
 * A sort, a view or a tracking tag shows the same ads as the plain page, so
 * they drop out; a filtered list points at the plain listing, since every
 * filter combination would otherwise be indexed as a page of its own.
 */
export function canonicalListingPage(bag: SearchParamsBag): number {
  const query = parseListingQuery(toSearchParams(bag));
  // A category page has its category fixed: a stray ?category= is no filter.
  const filtered = countActiveFilters({ ...query.filters, category: null }, { keyword: true }) > 0;
  return filtered ? 1 : query.page;
}

/** `/c/cars?page=3`: each page of a listing is its own canonical; the first is the bare path. */
export function pagedPath(path: string, page: number): string {
  return page > 1 ? `${path}?page=${page}` : path;
}

/** "Cars – Page 3", so the pages of one listing do not share a title. */
export function pagedTitle(title: string, page: number): string {
  return page > 1 ? t('brand.paged_title', { title, page }, `${title} – ${page}`) : title;
}
