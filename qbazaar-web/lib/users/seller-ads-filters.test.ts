import { describe, expect, it } from 'vitest';

import { EMPTY_SELLER_FILTERS, narrowsSellerAds, sellerAdsQuery, type SellerAdsState } from './seller-ads-filters';

const state = (patch: Partial<SellerAdsState> = {}): SellerAdsState => ({ sort: 'latest', ...EMPTY_SELLER_FILTERS, ...patch });

describe('sellerAdsQuery', () => {
  it('sends nothing for the default page, so it shares its cache with "more from this seller"', () => {
    expect(sellerAdsQuery(state())).toEqual({});
  });

  it('sends the sort when it is not the default', () => {
    expect(sellerAdsQuery(state({ sort: 'price_asc' }))).toEqual({ sort: 'price_asc' });
  });

  it('sends every filter that is set, the keyword trimmed', () => {
    expect(
      sellerAdsQuery(
        state({ q: '  villa ', price_min: 1000, price_max: 5000, category_slug: 'real-estate', location_slug: 'doha' }),
      ),
    ).toEqual({ q: 'villa', price_min: 1000, price_max: 5000, category_slug: 'real-estate', location_slug: 'doha' });
  });

  it('keeps a zero price and caps the keyword at the API limit', () => {
    const query = sellerAdsQuery(state({ q: 'x'.repeat(250), price_min: 0 }));

    expect(query.price_min).toBe(0);
    expect(query.q).toHaveLength(200);
  });

  it('drops a negative or reversed price range from a hand-typed URL instead of asking for a 422', () => {
    expect(sellerAdsQuery(state({ price_min: -5, price_max: 100 }))).toEqual({ price_max: 100 });
    expect(sellerAdsQuery(state({ price_min: 900, price_max: 100 }))).toEqual({});
  });
});

describe('narrowsSellerAds', () => {
  it('is false for the sort alone and true for any filter', () => {
    expect(narrowsSellerAds({})).toBe(false);
    expect(narrowsSellerAds({ sort: 'oldest' })).toBe(false);
    expect(narrowsSellerAds({ sort: 'oldest', price_max: 10 })).toBe(true);
    expect(narrowsSellerAds({ location_slug: 'doha' })).toBe(true);
  });
});
