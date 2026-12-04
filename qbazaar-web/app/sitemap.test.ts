import { beforeEach, describe, expect, it, vi } from 'vitest';

const fetchApiData = vi.fn();

vi.mock('@/lib/seo', () => ({
  siteUrl: () => 'https://qbazaar.qa',
  fetchApiData: (path: string) => fetchApiData(path),
}));

import sitemap from './sitemap';

const tree = [
  { slug: 'vehicles', children: [{ slug: 'cars', children: [] }] },
  { slug: 'electronics', children: [] },
];

describe('sitemap', () => {
  beforeEach(() => {
    fetchApiData.mockReset();
    fetchApiData.mockImplementation(async (path: string) => (path === '/api/v1/categories/tree' ? tree : null));
  });

  it('lists the static routes and every category of the tree, children included', async () => {
    const urls = (await sitemap()).map((entry) => entry.url);

    expect(fetchApiData).toHaveBeenCalledWith('/api/v1/categories/tree');
    expect(urls).toEqual(
      expect.arrayContaining([
        'https://qbazaar.qa',
        'https://qbazaar.qa/companies',
        'https://qbazaar.qa/c/vehicles',
        'https://qbazaar.qa/c/cars',
        'https://qbazaar.qa/c/electronics',
      ]),
    );
  });

  it('leaves out the noindex search page and the ads, which have their own sitemaps', async () => {
    const urls = (await sitemap()).map((entry) => entry.url);

    expect(urls).not.toContain('https://qbazaar.qa/search');
    expect(urls.some((url) => url.includes('/ads/') || url.includes('/u/'))).toBe(false);
    expect(fetchApiData).toHaveBeenCalledTimes(1);
  });

  it('claims no change date it does not know', async () => {
    expect((await sitemap()).every((entry) => entry.lastModified === undefined)).toBe(true);
  });

  it('keeps the static routes when the API is down', async () => {
    fetchApiData.mockResolvedValue(null);
    const urls = (await sitemap()).map((entry) => entry.url);

    expect(urls).toContain('https://qbazaar.qa/categories');
    expect(urls.some((url) => url.includes('/c/'))).toBe(false);
  });
});
