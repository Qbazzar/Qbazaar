/**
 * URL state of the companies directory
 * (`/companies?q=&category_slug=&location_slug=&page=`) and the API request
 * it maps to (`GET /api/v1/companies`, which takes the same names).
 */

/** The contract caps `q` at 100 characters. */
export const COMPANY_QUERY_MAX_LENGTH = 100;

/** The contract caps a slug at 120 characters. */
const SLUG_PATTERN = /^[\p{L}\p{N}_-]{1,120}$/u;

export interface CompaniesParams {
  query: string;
  page: number;
  /** Companies with an active ad in this category or under it. */
  category: string | null;
  /** Companies with an active ad in this place or inside it. */
  location: string | null;
}

/** The first page of the whole directory. */
export const ALL_COMPANIES: CompaniesParams = { query: '', page: 1, category: null, location: null };

type SearchParamValue = string | string[] | undefined;

function first(value: SearchParamValue): string {
  return (Array.isArray(value) ? value[0] : value) ?? '';
}

function slugOf(value: SearchParamValue): string | null {
  const slug = first(value).trim();
  return SLUG_PATTERN.test(slug) ? slug : null;
}

/** Reads the page's search params; anything malformed falls back to page 1, no query and no filter. */
export function readCompaniesParams(searchParams: Record<string, SearchParamValue>): CompaniesParams {
  const query = first(searchParams.q).trim().slice(0, COMPANY_QUERY_MAX_LENGTH);
  const page = Number(first(searchParams.page));
  return {
    query,
    page: Number.isInteger(page) && page > 1 ? page : 1,
    category: slugOf(searchParams.category_slug),
    location: slugOf(searchParams.location_slug),
  };
}

/** True when the list shows only part of the directory. */
export function narrowsCompanies({ query, category, location }: CompaniesParams): boolean {
  return Boolean(query || category || location);
}

function searchString({ query, page, category, location }: CompaniesParams): string {
  const params = new URLSearchParams();
  if (query) params.set('q', query);
  if (category) params.set('category_slug', category);
  if (location) params.set('location_slug', location);
  if (page > 1) params.set('page', String(page));
  const search = params.toString();
  return search ? `?${search}` : '';
}

/** Link to a page of the directory; page 1 has no `page` param, so it has one URL. */
export function companiesHref(params: CompaniesParams): string {
  return `/companies${searchString(params)}`;
}

export function companiesApiPath(params: CompaniesParams): string {
  return `/api/v1/companies${searchString(params)}`;
}
