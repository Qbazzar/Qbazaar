import { describe, expect, it } from 'vitest';
import type { DehydratedState } from '@tanstack/react-query';

import type { Ad } from '@/lib/api/types';
import { breadcrumbJsonLd } from '@/lib/seo';
import {
  ITEM_LIST_MAX,
  adAvailability,
  adBreadcrumbJsonLd,
  adItemListJsonLd,
  adsOfSeed,
  categoryBreadcrumbJsonLd,
  organizationJsonLd,
  productJsonLd,
  websiteJsonLd,
  type JsonLdAd,
} from './structured-data';

const ad = {
  id: '01ad',
  title: 'BMW 320i',
  description: 'Clean car',
  price: 52000,
  price_type: 'fixed',
  currency: 'QAR',
  status: 'active',
  ad_type: 'offering',
  condition: null,
  quantity: 1,
  expires_at: null,
  images: [{ url: 'https://cdn.qbazaar.qa/a.jpg' }, { url: 'https://cdn.qbazaar.qa/b.jpg' }],
  user: { id: 'u1', full_name: 'Sara', business_name: null, account_type: 'private' },
} as unknown as JsonLdAd;

const NOW = new Date('2026-12-04T12:00:00Z');
const labels = { home: 'QBazaar', categories: 'Categories' };

type ProductNode = { offers: Record<string, unknown> } & Record<string, unknown>;

function product(overrides: Partial<JsonLdAd> = {}): ProductNode {
  return productJsonLd({ ...ad, ...overrides } as JsonLdAd, NOW) as ProductNode;
}

describe('site structured data', () => {
  it('describes the organization with an absolute logo', () => {
    expect(organizationJsonLd('QBazaar')).toMatchObject({
      '@type': 'Organization',
      name: 'QBazaar',
      url: 'https://qbazaar.qa/',
      logo: 'https://qbazaar.qa/icons/icon-512.png',
    });
  });

  it('points the website search action at /search', () => {
    expect(websiteJsonLd('QBazaar')).toMatchObject({
      '@type': 'WebSite',
      potentialAction: {
        '@type': 'SearchAction',
        target: { urlTemplate: 'https://qbazaar.qa/search?q={search_term_string}' },
        'query-input': 'required name=search_term_string',
      },
    });
  });
});

describe('productJsonLd', () => {
  it('builds a Product with an Offer, its images and its seller', () => {
    expect(product()).toMatchObject({
      '@type': 'Product',
      name: 'BMW 320i',
      description: 'Clean car',
      url: 'https://qbazaar.qa/ads/01ad',
      image: ['https://cdn.qbazaar.qa/a.jpg', 'https://cdn.qbazaar.qa/b.jpg'],
      offers: {
        '@type': 'Offer',
        price: 52000,
        priceCurrency: 'QAR',
        availability: 'https://schema.org/InStock',
        url: 'https://qbazaar.qa/ads/01ad',
        seller: { '@type': 'Person', name: 'Sara', url: 'https://qbazaar.qa/u/u1' },
      },
    });
  });

  it('names a business seller as an Organization', () => {
    const user = { id: 'u2', full_name: 'Ali', business_name: 'Doha Motors', account_type: 'business' };

    expect(product({ user } as unknown as Partial<JsonLdAd>).offers.seller).toEqual({
      '@type': 'Organization',
      name: 'Doha Motors',
      url: 'https://qbazaar.qa/u/u2',
    });
  });

  it('gives free ads a price of 0', () => {
    expect(product({ price: null, price_type: 'free' }).offers.price).toBe(0);
  });

  it('maps the condition to schema.org and leaves an unknown one out', () => {
    expect(product({ condition: 'new' }).offers.itemCondition).toBe('https://schema.org/NewCondition');
    expect(product({ condition: 'like_new' }).offers.itemCondition).toBe('https://schema.org/UsedCondition');
    expect(product({ condition: 'used' }).offers.itemCondition).toBe('https://schema.org/UsedCondition');
    expect(product({ condition: null }).offers).not.toHaveProperty('itemCondition');
  });

  it('keeps the price valid until the ad expires', () => {
    expect(product({ expires_at: '2026-12-31T08:00:00Z' }).offers.priceValidUntil).toBe('2026-12-31');
    expect(product().offers).not.toHaveProperty('priceValidUntil');
  });

  it('leaves out what the ad does not have', () => {
    const bare = product({ description: '  ', images: [], user: undefined, currency: '' as unknown as 'QAR' });

    expect(bare).not.toHaveProperty('description');
    expect(bare).not.toHaveProperty('image');
    expect(bare.offers).not.toHaveProperty('seller');
    expect(bare.offers.priceCurrency).toBe('QAR');
  });

  it('lists each image once', () => {
    const images = [{ url: 'https://cdn.qbazaar.qa/a.jpg' }, { url: 'https://cdn.qbazaar.qa/a.jpg' }] as Ad['images'];

    expect(product({ images }).image).toEqual(['https://cdn.qbazaar.qa/a.jpg']);
  });

  it('makes no Product of an ad without a price or of a "wanted" ad', () => {
    expect(productJsonLd({ ...ad, price: null, price_type: 'contact' } as JsonLdAd, NOW)).toBeNull();
    expect(productJsonLd({ ...ad, ad_type: 'wanted' } as JsonLdAd, NOW)).toBeNull();
  });

  it('keeps user text as plain data for the serializer to escape', () => {
    const hostile = '</script><script>alert(1)</script>';

    expect(product({ title: hostile }).name).toBe(hostile);
  });
});

describe('adAvailability', () => {
  const live = { status: 'active', expires_at: '2026-12-31T00:00:00Z', quantity: 1, is_reserved: false } as const;

  it('calls only a live ad with stock InStock', () => {
    expect(adAvailability(live, NOW)).toBe('https://schema.org/InStock');
  });

  const notInStock = [
    ['sold', { ...live, status: 'sold' }, 'SoldOut'],
    ['past its expiry', { ...live, expires_at: '2026-12-01T00:00:00Z' }, 'Discontinued'],
    ['expired', { ...live, status: 'expired' }, 'Discontinued'],
    ['blocked', { ...live, status: 'blocked' }, 'Discontinued'],
    ['out of stock', { ...live, quantity: 0 }, 'OutOfStock'],
    ['reserved for a buyer', { ...live, is_reserved: true }, 'OutOfStock'],
  ] as const;

  it.each(notInStock)('does not claim InStock for an ad %s', (_label, input, expected) => {
    expect(adAvailability(input, NOW)).toBe(`https://schema.org/${expected}`);
  });

  it('uses only availability values Google supports for merchant listings', () => {
    const supported = [
      'BackOrder', 'Discontinued', 'InStock', 'InStoreOnly', 'LimitedAvailability',
      'OnlineOnly', 'OutOfStock', 'PreOrder', 'PreSale', 'SoldOut',
    ].map((name) => `https://schema.org/${name}`);

    for (const input of [live, ...notInStock.map(([, ad]) => ad)]) {
      expect(supported).toContain(adAvailability(input, NOW));
    }
  });
});

describe('breadcrumbs', () => {
  it('numbers breadcrumb items from 1 with absolute URLs', () => {
    const list = breadcrumbJsonLd([{ name: 'Home', path: '/' }, { name: 'Cars', path: '/c/cars' }]);

    expect(list).toMatchObject({
      '@type': 'BreadcrumbList',
      itemListElement: [
        { position: 1, item: 'https://qbazaar.qa/' },
        { position: 2, name: 'Cars', item: 'https://qbazaar.qa/c/cars' },
      ],
    });
  });

  it('runs an ad trail through its category to the ad', () => {
    const category = { slug: 'cars', name: { ar: 'سيارات', en: 'Cars' } } as Ad['category'];

    expect(adBreadcrumbJsonLd({ ...ad, category }, labels)).toMatchObject({
      itemListElement: [
        { position: 1, name: 'QBazaar', item: 'https://qbazaar.qa/' },
        { position: 2, name: 'Categories', item: 'https://qbazaar.qa/categories' },
        { position: 3, name: 'سيارات', item: 'https://qbazaar.qa/c/cars' },
        { position: 4, name: 'BMW 320i', item: 'https://qbazaar.qa/ads/01ad' },
      ],
    });
  });

  it('skips the category of an ad that came without one', () => {
    const list = adBreadcrumbJsonLd({ ...ad, category: undefined }, labels) as { itemListElement: unknown[] };

    expect(list.itemListElement).toHaveLength(3);
  });

  it('lists every category of a trail', () => {
    const trail = [{ slug: 'vehicles', name: 'Vehicles' }, { slug: 'cars', name: 'Cars' }];

    expect(categoryBreadcrumbJsonLd(trail, labels)).toMatchObject({
      itemListElement: [{ position: 1 }, { position: 2 }, { position: 3, item: 'https://qbazaar.qa/c/vehicles' }, { position: 4, name: 'Cars' }],
    });
  });
});

describe('adItemListJsonLd', () => {
  it('points each listed ad at its page, in order', () => {
    expect(adItemListJsonLd([{ id: 'a', title: 'First' }, { id: 'b', title: 'Second' }], 'Cars')).toEqual({
      '@context': 'https://schema.org',
      '@type': 'ItemList',
      name: 'Cars',
      numberOfItems: 2,
      itemListElement: [
        { '@type': 'ListItem', position: 1, url: 'https://qbazaar.qa/ads/a', name: 'First' },
        { '@type': 'ListItem', position: 2, url: 'https://qbazaar.qa/ads/b', name: 'Second' },
      ],
    });
  });

  it('names only the first results and nothing for an empty page', () => {
    const many = Array.from({ length: ITEM_LIST_MAX + 5 }, (_, index) => ({ id: `ad${index}`, title: `Ad ${index}` }));

    expect(adItemListJsonLd(many)).toMatchObject({ numberOfItems: ITEM_LIST_MAX });
    expect(adItemListJsonLd([])).toBeNull();
  });
});

describe('adsOfSeed', () => {
  function seed(...data: unknown[]): DehydratedState {
    return { mutations: [], queries: data.map((entry, index) => ({ queryKey: [index], queryHash: String(index), state: { data: entry } })) } as unknown as DehydratedState;
  }

  it('reads the rows of a seeded listing page', () => {
    expect(adsOfSeed(seed({ data: [{ id: 'a', title: 'A' }, { id: 'b', title: 'B' }], meta: {} })).map((row) => row.id)).toEqual(['a', 'b']);
  });

  it('reads the ads of a category overview, section by section, once each', () => {
    const page = { sections: [{ ads: [{ id: 'a', title: 'A' }] }, { ads: [{ id: 'b', title: 'B' }, { id: 'a', title: 'A' }] }] };

    expect(adsOfSeed(seed(page)).map((row) => row.id)).toEqual(['a', 'b']);
  });

  it('is empty without a seed or with data it does not know', () => {
    expect(adsOfSeed(undefined)).toEqual([]);
    expect(adsOfSeed(seed(null, { data: [{ nope: true }] }, 'text'))).toEqual([]);
  });
});
