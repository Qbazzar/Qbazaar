import { isSitemapFeed, parseChunkFile, sitemapChunkXml, sitemapResponse } from '@/lib/sitemaps';

/** `/sitemaps/{feed}/{n}.xml`: one chunk of a feed's URLs. */
export async function GET(_request: Request, { params }: { params: Promise<{ feed: string; chunk: string }> }): Promise<Response> {
  const { feed, chunk: file } = await params;
  const chunk = parseChunkFile(file);

  if (!isSitemapFeed(feed) || chunk === null) return sitemapResponse({ status: 'missing' });

  return sitemapResponse(await sitemapChunkXml(feed, chunk));
}
