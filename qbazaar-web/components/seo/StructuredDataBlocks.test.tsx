import { renderToStaticMarkup } from 'react-dom/server';
import type { DehydratedState } from '@tanstack/react-query';
import { describe, expect, it } from 'vitest';

import type { JsonLdAd } from '@/lib/structured-data';
import { AdJsonLd } from './AdJsonLd';
import { CategoryJsonLd } from './CategoryJsonLd';

/** The parsed payload of the one JSON-LD script a block renders. */
function payload(html: string): unknown {
  const match = /<script type="application\/ld\+json">([\s\S]*)<\/script>/.exec(html);
  return match ? JSON.parse(match[1]) : null;
}

const ad = {
  id: '01ad',
  title: '</script><script>alert(1)</script>',
  description: 'Clean car',
  price: 52000,
  price_type: 'fixed',
  currency: 'QAR',
  status: 'sold',
  ad_type: 'offering',
  images: [],
  category: { slug: 'cars', name: { ar: 'سيارات', en: 'Cars' } },
} as unknown as JsonLdAd;

describe('AdJsonLd', () => {
  it('renders the Product and the breadcrumb in one escaped script', () => {
    const html = renderToStaticMarkup(<AdJsonLd ad={ad} />);
    const [product, breadcrumb] = payload(html) as Array<Record<string, unknown>>;

    expect(html.match(/<\/script>/gi)).toHaveLength(1);
    expect(product).toMatchObject({ '@type': 'Product', name: ad.title, offers: { availability: 'https://schema.org/SoldOut' } });
    expect(breadcrumb).toMatchObject({ '@type': 'BreadcrumbList' });
  });

  it('renders only the breadcrumb for an ad without a price', () => {
    const html = renderToStaticMarkup(<AdJsonLd ad={{ ...ad, price: null, price_type: 'contact' } as JsonLdAd} />);

    expect(payload(html)).toMatchObject({ '@type': 'BreadcrumbList' });
  });
});

describe('CategoryJsonLd', () => {
  const category = { id: 'c1', slug: 'cars', hasChildren: false, trail: [{ slug: 'vehicles', name: 'Vehicles' }, { slug: 'cars', name: 'Cars' }] };
  const seed = {
    mutations: [],
    queries: [{ queryKey: ['ads'], queryHash: 'ads', state: { data: { data: [{ id: 'a', title: 'First' }], meta: {} } } }],
  } as unknown as DehydratedState;

  it('names the first results of the seed next to the breadcrumb', () => {
    const [breadcrumb, list] = payload(renderToStaticMarkup(<CategoryJsonLd slug="cars" category={category} seed={seed} />)) as Array<Record<string, unknown>>;

    expect(breadcrumb).toMatchObject({ '@type': 'BreadcrumbList', itemListElement: expect.arrayContaining([expect.objectContaining({ name: 'Cars' })]) });
    expect(list).toMatchObject({ '@type': 'ItemList', name: 'Cars', itemListElement: [{ url: 'https://qbazaar.qa/ads/a' }] });
  });

  it('falls back to the slug and no list when nothing was seeded', () => {
    const data = payload(renderToStaticMarkup(<CategoryJsonLd slug="new-cat" category={null} seed={undefined} />));

    expect(data).toMatchObject({ '@type': 'BreadcrumbList', itemListElement: expect.arrayContaining([expect.objectContaining({ name: 'new-cat' })]) });
  });
});
