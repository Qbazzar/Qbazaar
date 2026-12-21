import { NextResponse, type NextRequest } from 'next/server';

import { edgeCacheTtl, markPublic } from '@/lib/edge-cache';

/**
 * Marks anonymous Arabic public pages as cacheable by a shared cache.
 * Everything else is left as Next sends it. Keep the CSP free of a per-request
 * nonce: a nonce in the HTML would make a shared copy invalid for everyone else.
 */
export function proxy(request: NextRequest) {
  const response = NextResponse.next();
  const ttl = edgeCacheTtl({
    method: request.method,
    pathname: request.nextUrl.pathname,
    search: request.nextUrl.search,
    cookieHeader: request.headers.get('cookie'),
    headerNames: [...request.headers.keys()],
  });
  if (ttl) markPublic(response.headers, ttl);
  return response;
}

// Only the public HTML paths; the list in lib/edge-cache.ts decides the rest.
export const config = {
  matcher: ['/', '/categories', '/c/:slug', '/ads/:id', '/u/:id', '/companies', '/p/:slug', '/help', '/help/:kind/:slug'],
};
