// @vitest-environment node
import { describe, expect, it } from 'vitest';

import nextConfig from '@/next.config';

async function headersFor(source: string): Promise<Record<string, string>> {
  const rules = (await nextConfig.headers?.()) ?? [];
  const headers = rules.find((rule) => rule.source === source)?.headers ?? [];
  return Object.fromEntries(headers.map(({ key, value }) => [key, value]));
}

describe('security headers', () => {
  it('sends the browser protections with every page', async () => {
    const headers = await headersFor('/:path*');

    expect(headers['X-Frame-Options']).toBe('DENY');
    expect(headers['Content-Security-Policy']).toContain("frame-ancestors 'none'");
    expect(headers['Content-Security-Policy']).toContain("base-uri 'self'");
    expect(headers['Content-Security-Policy']).toContain("object-src 'none'");
    expect(headers['X-Content-Type-Options']).toBe('nosniff');
    expect(headers['Referrer-Policy']).toBe('strict-origin-when-cross-origin');
    expect(headers['Permissions-Policy']).toContain('camera=()');
    expect(headers['Strict-Transport-Security']).toBe('max-age=31536000; includeSubDomains');
  });

  it('leaves script and connection sources open, so the social sign-in SDKs can load on intent', async () => {
    const policy = (await headersFor('/:path*'))['Content-Security-Policy'];

    expect(policy).not.toMatch(/script-src|connect-src|frame-src|default-src/);
  });

  it('does not name the framework in responses', () => {
    expect(nextConfig.poweredByHeader).toBe(false);
  });

  it('still keeps signed-in pages out of search results', async () => {
    expect((await headersFor('/account/:path*'))['X-Robots-Tag']).toBe('noindex, nofollow');
  });
});
