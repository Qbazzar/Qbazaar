import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/seo', () => ({ siteUrl: () => 'https://qbazaar.qa', fetchApiJson: vi.fn() }));

import robots from './robots';

describe('robots.txt', () => {
  it('lists the page sitemap and the sitemap index of each feed', () => {
    expect(robots().sitemap).toEqual([
      'https://qbazaar.qa/sitemap.xml',
      'https://qbazaar.qa/sitemaps/ads.xml',
      'https://qbazaar.qa/sitemaps/companies.xml',
    ]);
  });

  it('blocks the signed-in areas but lets crawlers read the noindex of the sign-in pages', () => {
    const rules = robots().rules;
    const disallow = (Array.isArray(rules) ? rules[0] : rules).disallow;

    expect(disallow).toEqual(expect.arrayContaining(['/account/', '/checkout/', '/api/', '/impersonate']));
    expect(disallow).not.toContain('/login');
    expect(disallow).not.toContain('/post-ad');
  });
});
