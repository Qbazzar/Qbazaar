import { readdirSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { GET as getAasa } from '@/app/.well-known/apple-app-site-association/route';
import { GET as getAssetLinks } from '@/app/.well-known/assetlinks.json/route';

const FP_A = Array.from({ length: 32 }, (_, i) => (i + 10).toString(16).toUpperCase().padStart(2, '0')).join(':');
const FP_B = Array.from({ length: 32 }, () => 'AB').join(':');

afterEach(() => vi.unstubAllEnvs());

describe('apple-app-site-association', () => {
  it('serves the association as json when the team id is set', async () => {
    vi.stubEnv('APPLE_TEAM_ID', 'abcde12345');
    const res = getAasa();
    expect(res.status).toBe(200);
    expect(res.headers.get('content-type')).toBe('application/json');
    expect(res.headers.get('cache-control')).toBe('public, max-age=3600');
    const body = await res.json();
    expect(body.applinks.details[0].appIDs).toEqual(['ABCDE12345.com.qbazaar.app']);
    const paths = body.applinks.details[0].components.map((c: Record<string, string>) => c['/']);
    expect(paths).toContain('/ads/*');
    expect(paths).toContain('/account/orders/*');
    expect(paths).toHaveLength(21);
  });

  it('uses IOS_BUNDLE_ID when provided', async () => {
    vi.stubEnv('APPLE_TEAM_ID', 'ABCDE12345');
    vi.stubEnv('IOS_BUNDLE_ID', 'qa.example.app');
    const body = await getAasa().json();
    expect(body.applinks.details[0].appIDs).toEqual(['ABCDE12345.qa.example.app']);
  });

  it.each(['', 'short', 'not valid!!'])('returns 404 for team id "%s"', (value) => {
    vi.stubEnv('APPLE_TEAM_ID', value);
    expect(getAasa().status).toBe(404);
  });
});

describe('assetlinks.json', () => {
  it('serves every valid fingerprint', async () => {
    vi.stubEnv('ANDROID_SHA256_CERT_FINGERPRINTS', `${FP_A}, ${FP_B.toLowerCase()} ,junk`);
    const res = getAssetLinks();
    expect(res.status).toBe(200);
    expect(res.headers.get('content-type')).toBe('application/json');
    expect(res.headers.get('cache-control')).toBe('public, max-age=3600');
    expect(await res.json()).toEqual([
      {
        relation: ['delegate_permission/common.handle_all_urls'],
        target: {
          namespace: 'android_app',
          package_name: 'com.qbazaar.app',
          sha256_cert_fingerprints: [FP_A, FP_B],
        },
      },
    ]);
  });

  it('uses ANDROID_PACKAGE when provided', async () => {
    vi.stubEnv('ANDROID_SHA256_CERT_FINGERPRINTS', FP_A);
    vi.stubEnv('ANDROID_PACKAGE', 'qa.example.app');
    const body = await getAssetLinks().json();
    expect(body[0].target.package_name).toBe('qa.example.app');
  });

  it.each(['', ' , ', 'AA:BB'])('returns 404 for fingerprints "%s"', (value) => {
    vi.stubEnv('ANDROID_SHA256_CERT_FINGERPRINTS', value);
    expect(getAssetLinks().status).toBe(404);
  });
});

describe('middleware / proxy', () => {
  it('has no middleware or proxy file that could touch /.well-known', () => {
    const root = fileURLToPath(new URL('../', import.meta.url));
    const files = readdirSync(root).filter((f) => /^(middleware|proxy)\.[cm]?[jt]s$/.test(f));
    const src = existsSync(`${root}src`) ? readdirSync(`${root}src`).filter((f) => /^(middleware|proxy)\./.test(f)) : [];
    expect([...files, ...src]).toEqual([]);
  });
});
