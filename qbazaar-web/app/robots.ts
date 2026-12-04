import type { MetadataRoute } from 'next';

import { siteUrl } from '@/lib/seo';
import { SITEMAP_FEEDS, sitemapIndexUrl } from '@/lib/sitemaps';

export default function robots(): MetadataRoute.Robots {
  const base = siteUrl();

  return {
    rules: {
      userAgent: '*',
      allow: '/',
      // Signed-in surfaces and the JSON API: never linked for a guest and of no
      // use to a search engine. The sign-in pages and the post-ad wizard stay
      // crawlable on purpose: every page links them, so a crawler must read
      // their noindex to keep them out of the results.
      disallow: ['/account/', '/checkout/', '/api/', '/impersonate'],
    },
    sitemap: [`${base}/sitemap.xml`, ...SITEMAP_FEEDS.map(sitemapIndexUrl)],
    host: base,
  };
}
