import { describe, expect, it } from 'vitest';

import { ALL_COMPANIES, companiesApiPath, companiesHref, narrowsCompanies, readCompaniesParams } from './directory';

describe('readCompaniesParams', () => {
  it('reads the query and the page', () => {
    expect(readCompaniesParams({ q: '  Auto  ', page: '3' })).toEqual({ ...ALL_COMPANIES, query: 'Auto', page: 3 });
  });

  it('falls back to page 1, no query and no filter', () => {
    expect(readCompaniesParams({})).toEqual(ALL_COMPANIES);
    expect(readCompaniesParams({ page: '0' }).page).toBe(1);
    expect(readCompaniesParams({ page: '-2' }).page).toBe(1);
    expect(readCompaniesParams({ page: '2.5' }).page).toBe(1);
    expect(readCompaniesParams({ page: 'two' }).page).toBe(1);
  });

  it('takes the first of repeated params and caps the query', () => {
    expect(readCompaniesParams({ q: ['first', 'second'], page: ['2', '9'] })).toEqual({ ...ALL_COMPANIES, query: 'first', page: 2 });
    expect(readCompaniesParams({ q: 'x'.repeat(150) }).query).toHaveLength(100);
  });

  it('reads the category and the location slugs', () => {
    expect(readCompaniesParams({ category_slug: ' real-estate ', location_slug: ['doha', 'lusail'] })).toEqual({
      ...ALL_COMPANIES,
      category: 'real-estate',
      location: 'doha',
    });
  });

  it('drops a slug that is not one', () => {
    expect(readCompaniesParams({ category_slug: 'cars/../x' }).category).toBeNull();
    expect(readCompaniesParams({ category_slug: '' }).category).toBeNull();
    expect(readCompaniesParams({ location_slug: 'a b' }).location).toBeNull();
    expect(readCompaniesParams({ location_slug: 'x'.repeat(121) }).location).toBeNull();
  });
});

describe('narrowsCompanies', () => {
  it('is true for a query or a filter, not for a page', () => {
    expect(narrowsCompanies({ ...ALL_COMPANIES, page: 4 })).toBe(false);
    expect(narrowsCompanies({ ...ALL_COMPANIES, query: 'Auto' })).toBe(true);
    expect(narrowsCompanies({ ...ALL_COMPANIES, category: 'cars' })).toBe(true);
    expect(narrowsCompanies({ ...ALL_COMPANIES, location: 'doha' })).toBe(true);
  });
});

describe('companies URLs', () => {
  it('leaves page 1, an empty query and unset filters out of the URL', () => {
    expect(companiesHref(ALL_COMPANIES)).toBe('/companies');
    expect(companiesApiPath(ALL_COMPANIES)).toBe('/api/v1/companies');
  });

  it('encodes the query', () => {
    expect(companiesHref({ ...ALL_COMPANIES, query: 'Doha & Co', page: 2 })).toBe('/companies?q=Doha+%26+Co&page=2');
    expect(companiesApiPath({ ...ALL_COMPANIES, query: 'لؤلؤة' })).toBe(`/api/v1/companies?q=${encodeURIComponent('لؤلؤة')}`);
  });

  it('sends the filters as the API names them, so the page links keep them', () => {
    const params = { query: 'Auto', page: 2, category: 'cars', location: 'doha' };

    expect(companiesHref(params)).toBe('/companies?q=Auto&category_slug=cars&location_slug=doha&page=2');
    expect(companiesApiPath(params)).toBe('/api/v1/companies?q=Auto&category_slug=cars&location_slug=doha&page=2');
  });
});
