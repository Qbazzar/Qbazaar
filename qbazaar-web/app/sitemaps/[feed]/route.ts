import { isSitemapFeed, sitemapIndexXml, sitemapResponse } from '@/lib/sitemaps';

/** `/sitemaps/{feed}.xml`: the sitemap index over a feed's chunk files. */
export async function GET(_request: Request, { params }: { params: Promise<{ feed: string }> }): Promise<Response> {
  const { feed: file } = await params;
  const feed = file.endsWith('.xml') ? file.slice(0, -'.xml'.length) : '';

  if (!isSitemapFeed(feed)) return sitemapResponse({ status: 'missing' });

  return sitemapResponse(await sitemapIndexXml(feed));
}
