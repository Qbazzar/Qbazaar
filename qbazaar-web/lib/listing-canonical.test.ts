// @vitest-environment node
import { describe, expect, it } from 'vitest';

import { canonicalListingPage, pagedPath, pagedTitle } from './listing-canonical';

describe('canonicalListingPage', () => {
  it('keeps the page number of a plain listing', () => {
    expect(canonicalListingPage({})).toBe(1);
    expect(canonicalListingPage({ page: '3' })).toBe(3);
  });

  it('drops the sort, the view and tracking tags, which show the same ads', () => {
    expect(canonicalListingPage({ page: '3', sort: 'price_asc', view: 'grid', utm_source: 'news', fbclid: 'x' })).toBe(3);
  });

  it('points a filtered list at the first page of the plain listing', () => {
    expect(canonicalListingPage({ page: '3', condition: 'new' })).toBe(1);
    expect(canonicalListingPage({ page: '2', q: 'bmw' })).toBe(1);
    expect(canonicalListingPage({ page: '2', price_min: '1000' })).toBe(1);
  });

  it('ignores a stray category, which a category page has fixed anyway', () => {
    expect(canonicalListingPage({ page: '2', category: 'cars' })).toBe(2);
  });

  it('reads a repeated or broken page as the listing does', () => {
    expect(canonicalListingPage({ page: ['2', '5'] })).toBe(2);
    expect(canonicalListingPage({ page: 'abc' })).toBe(1);
    expect(canonicalListingPage({ page: '99999' })).toBe(250);
  });
});

describe('pagedPath and pagedTitle', () => {
  it('keeps the first page bare', () => {
    expect(pagedPath('/c/cars', 1)).toBe('/c/cars');
    expect(pagedTitle('Cars', 1)).toBe('Cars');
  });

  it('names the page past the first', () => {
    expect(pagedPath('/c/cars', 3)).toBe('/c/cars?page=3');
    expect(pagedTitle('سيارات', 3)).toBe('سيارات – صفحة 3');
  });
});
