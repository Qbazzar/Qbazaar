import { describe, expect, it } from 'vitest';

import { edgeCacheTtl, markPublic, publicCacheControl, type EdgeCacheRequest } from './edge-cache';

function request(overrides: Partial<EdgeCacheRequest> = {}): EdgeCacheRequest {
  return { method: 'GET', pathname: '/', search: '', cookieHeader: null, headerNames: ['accept', 'host'], ...overrides };
}

describe('edgeCacheTtl: what is marked', () => {
  it.each([
    ['/', 60],
    ['/categories', 60],
    ['/c/cars', 60],
    ['/ads/01HZ', 120],
    ['/u/01HZ', 120],
    ['/companies', 120],
    ['/p/about', 3600],
    ['/help', 3600],
    ['/help/articles/how-to', 3600],
    ['/help/c/selling', 3600],
  ])('anonymous Arabic %s gets s-maxage %i', (pathname, sMaxAge) => {
    expect(edgeCacheTtl(request({ pathname }))?.sMaxAge).toBe(sMaxAge);
  });

  it('marks HEAD like GET', () => {
    expect(edgeCacheTtl(request({ method: 'HEAD' }))).not.toBeNull();
  });

  it('accepts an Arabic cookie, also repeated, and unrelated cookies', () => {
    expect(edgeCacheTtl(request({ cookieHeader: 'NEXT_LOCALE=ar' }))).not.toBeNull();
    expect(edgeCacheTtl(request({ cookieHeader: 'NEXT_LOCALE=ar; NEXT_LOCALE=ar' }))).not.toBeNull();
    expect(edgeCacheTtl(request({ cookieHeader: 'qb_did=abc; theme=dark' }))).not.toBeNull();
  });

  it.each(['/c/cars', '/categories', '/companies'])('accepts the listing page query on %s', (pathname) => {
    expect(edgeCacheTtl(request({ pathname, search: 'page=2' }))).not.toBeNull();
    expect(edgeCacheTtl(request({ pathname, search: '?page=5' }))).not.toBeNull();
  });

  it.each(['/', '/ads/01HZ', '/u/01HZ', '/p/about', '/help', '/help/articles/how-to'])(
    'never marks a page query on %s, which does not paginate',
    (pathname) => {
      expect(edgeCacheTtl(request({ pathname, search: 'page=2' }))).toBeNull();
    },
  );

  it('keeps the static pages on a short stale window', () => {
    expect(edgeCacheTtl(request({ pathname: '/help' }))?.staleWhileRevalidate).toBe(600);
  });
});

describe('edgeCacheTtl: what stays private', () => {
  it.each(['POST', 'PUT', 'DELETE', 'OPTIONS'])('never marks %s', (method) => {
    expect(edgeCacheTtl(request({ method }))).toBeNull();
  });

  it.each([
    '/api/auth/session',
    '/account',
    '/account/ads',
    '/checkout/01HZ',
    '/post-ad',
    '/login',
    '/register',
    '/search',
    '/impersonate',
    '/_next/data/build/index.json',
    '/ads',
    '/ads/01HZ/buy',
    '/ads/01HZ/offer',
    '/help/search',
    '/c/cars/extra',
    '/p/a/b',
    '/c/cars.segment.rsc',
    '/ads/01HZ.rsc',
    '/unknown',
  ])('never marks %s', (pathname) => {
    expect(edgeCacheTtl(request({ pathname }))).toBeNull();
  });

  it.each(['qb_refresh_token=x', 'qb_session_only=1', 'qb_did=a; qb_refresh_token=x'])(
    'never marks a signed-in browser (%s)',
    (cookieHeader) => {
      expect(edgeCacheTtl(request({ cookieHeader }))).toBeNull();
    },
  );

  it.each(['NEXT_LOCALE=en', 'NEXT_LOCALE=ar-QA', 'NEXT_LOCALE=', 'NEXT_LOCALE=en; NEXT_LOCALE=ar', 'NEXT_LOCALE=ar; NEXT_LOCALE=en'])(
    'never marks the cookie %s',
    (cookieHeader) => {
      expect(edgeCacheTtl(request({ cookieHeader }))).toBeNull();
    },
  );

  it('does not trust the substring inside another cookie value', () => {
    expect(edgeCacheTtl(request({ cookieHeader: 'NEXT_LOCALE=en; x=NEXT_LOCALE=ar' }))).toBeNull();
  });

  it.each([['rsc'], ['next-router-prefetch'], ['next-router-state-tree'], ['next-action']])(
    'never marks a request with the %s header',
    (name) => {
      expect(edgeCacheTtl(request({ headerNames: ['accept', name] }))).toBeNull();
    },
  );

  it.each(['_rsc=abc', 'page=2&_rsc=abc', 'page=1', 'page=6', 'page=2&x=1', 'utm_source=x', 'sort=price', 'page=2&page=3'])(
    'never marks the query %s',
    (search) => {
      expect(edgeCacheTtl(request({ pathname: '/c/cars', search }))).toBeNull();
    },
  );
});

describe('markPublic', () => {
  const ttl = { sMaxAge: 60, staleWhileRevalidate: 300 };

  it('sets the shared-cache header', () => {
    const headers = new Headers();
    expect(markPublic(headers, ttl)).toBe(true);
    expect(headers.get('cache-control')).toBe(publicCacheControl(ttl));
    expect(headers.get('cache-control')).toBe('public, max-age=0, s-maxage=60, stale-while-revalidate=300');
  });

  it('drops the marking when the headers the proxy holds already carry a cookie', () => {
    const headers = new Headers({ 'Set-Cookie': 'a=b' });
    expect(markPublic(headers, ttl)).toBe(false);
    expect(headers.has('cache-control')).toBe(false);
  });
});
