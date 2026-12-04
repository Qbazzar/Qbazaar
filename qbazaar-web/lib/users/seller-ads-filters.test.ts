import { describe, expect, it } from 'vitest';

import {
  EMPTY_SELLER_FILTERS,
  narrowsSellerAds,
  parseSellerPrice,
  sellerAdsParsers,
  sellerAdsQuery,
  SELLER_PRICE_MAX,
  sellerPriceText,
  serializeSellerPrice,
  type SellerAdsState,
} from './seller-ads-filters';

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
    expect(sellerAdsQuery(state({ price_min: 10.5, price_max: 10.25 }))).toEqual({});
  });

  it('sends decimal prices as they are', () => {
    expect(sellerAdsQuery(state({ price_min: 12.5, price_max: 99.99 }))).toEqual({ price_min: 12.5, price_max: 99.99 });
  });
});

describe('parseSellerPrice', () => {
  it('reads a non-negative price with two decimals at most', () => {
    expect(parseSellerPrice('1000')).toBe(1000);
    expect(parseSellerPrice('0')).toBe(0);
    expect(parseSellerPrice('12.5')).toBe(12.5);
    expect(parseSellerPrice('99.99')).toBe(99.99);
    expect(parseSellerPrice(' 7 ')).toBe(7);
  });

  it('reads a price on its way to a decimal and cuts a third decimal, as the field does', () => {
    expect(parseSellerPrice('12.')).toBe(12);
    expect(parseSellerPrice('.5')).toBe(0.5);
    expect(parseSellerPrice('12.345')).toBe(12.34);
  });

  it('is no filter for anything else', () => {
    for (const value of ['', '.', '-5', '1e3', '12,5', 'abc', '0x10']) {
      expect(parseSellerPrice(value)).toBeNull();
    }
  });

  it('caps a price at the ad price cap, so a long run of digits never becomes "1e+22"', () => {
    expect(SELLER_PRICE_MAX).toBe(9_999_999);
    expect(parseSellerPrice('9999999')).toBe(SELLER_PRICE_MAX);
    expect(parseSellerPrice('9999999.99')).toBe(SELLER_PRICE_MAX);
    expect(parseSellerPrice('10000000')).toBe(SELLER_PRICE_MAX);
    expect(parseSellerPrice('9'.repeat(22))).toBe(SELLER_PRICE_MAX);
    expect(parseSellerPrice('9'.repeat(400))).toBe(SELLER_PRICE_MAX);
    expect(parseSellerPrice('9999998.5')).toBe(9999998.5);
  });

  it('round-trips a capped price through the URL as plain digits', () => {
    const price = sellerAdsParsers.price_max.parse('9'.repeat(22));

    expect(sellerAdsParsers.price_max.serialize(price as number)).toBe('9999999');
    expect(sellerAdsQuery(state({ price_max: price }))).toEqual({ price_max: SELLER_PRICE_MAX });
  });
});

describe('serializeSellerPrice', () => {
  it('writes a clean price: no trailing zero, two decimals at most', () => {
    expect(serializeSellerPrice(1000)).toBe('1000');
    expect(serializeSellerPrice(0)).toBe('0');
    expect(serializeSellerPrice(12.5)).toBe('12.5');
    expect(serializeSellerPrice(12.05)).toBe('12.05');
    expect(serializeSellerPrice(0.1 + 0.2)).toBe('0.3');
  });

  it('round-trips through the URL parsers', () => {
    for (const value of ['0', '5', '12.5', '12.05', '1000', '999999.99']) {
      const price = sellerAdsParsers.price_min.parse(value);
      expect(price).not.toBeNull();
      expect(sellerAdsParsers.price_min.serialize(price as number)).toBe(value);
    }
    expect(sellerAdsParsers.price_max.serialize(sellerAdsParsers.price_max.parse('12.50') as number)).toBe('12.5');
    expect(sellerAdsParsers.price_max.serialize(sellerAdsParsers.price_max.parse('1000.0') as number)).toBe('1000');
  });
});

describe('sellerPriceText', () => {
  it('keeps the digits and the first decimal point, two decimals at most', () => {
    expect(sellerPriceText('1,250.75')).toBe('1250.75');
    expect(sellerPriceText('12.345')).toBe('12.34');
    expect(sellerPriceText('1.2.3')).toBe('1.23');
    expect(sellerPriceText('12.')).toBe('12.');
    expect(sellerPriceText('QAR -5')).toBe('5');
    expect(sellerPriceText('abc')).toBe('');
  });

  it('keeps as many whole digits as the ad price cap has, leading zeros left out, and the decimals', () => {
    expect(sellerPriceText('9'.repeat(22))).toBe('9999999');
    expect(sellerPriceText(`${'9'.repeat(22)}.75`)).toBe('9999999.75');
    expect(sellerPriceText('123456789.5')).toBe('1234567.5');
    expect(sellerPriceText('00000001234')).toBe('1234');
    expect(sellerPriceText('0')).toBe('0');
    expect(sellerPriceText('00.5')).toBe('0.5');
    expect(sellerPriceText('.5')).toBe('.5');
  });

  it('turns Arabic-Indic and Persian digits and the Arabic decimal mark into ASCII', () => {
    expect(sellerPriceText('١٢٫٥')).toBe('12.5');
    expect(sellerPriceText('۴۵۰')).toBe('450');
    expect(sellerPriceText('١٬٢٥٠')).toBe('1250');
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
