/**
 * Builds the iOS and Android app-link association files served under
 * /.well-known. Values come from server-side env (never NEXT_PUBLIC_*); when
 * a required value is missing or malformed the builders return null so the
 * route answers 404 and no invalid association is ever published.
 *
 * The paths mirror the Qbazaar-mobile app (app.json intent filters and
 * docs/deep-links/apple-app-site-association). Keep them in step.
 */

type Env = Record<string, string | undefined>;

export const DEFAULT_IOS_BUNDLE_ID = 'com.qbazaar.app';
export const DEFAULT_ANDROID_PACKAGE = 'com.qbazaar.app';

const TEAM_ID = /^[A-Z0-9]{10}$/;
const APP_ID = /^[A-Za-z0-9]([A-Za-z0-9_-]*)(\.[A-Za-z0-9_-]+)+$/;
const SHA256_FINGERPRINT = /^([0-9A-F]{2}:){31}[0-9A-F]{2}$/;

interface AppPath {
  path: string;
  comment: string;
}

export const APP_PATHS: readonly AppPath[] = [
  { path: '/', comment: 'Home' },
  { path: '/ads', comment: 'Search results' },
  { path: '/search', comment: 'Search' },
  { path: '/categories', comment: 'All categories' },
  { path: '/companies', comment: 'Companies' },
  { path: '/post-ad', comment: 'Post an ad' },
  { path: '/account', comment: 'Account' },
  { path: '/account/messages', comment: 'Inbox, or a chat with ?c=' },
  { path: '/account/ads', comment: 'My ads' },
  { path: '/account/orders', comment: 'Orders' },
  { path: '/account/wallet', comment: 'Wallet' },
  { path: '/account/saved-searches', comment: 'Saved searches' },
  { path: '/account/notifications', comment: 'Notifications' },
  { path: '/account/favorites', comment: 'Favorites' },
  { path: '/account/followers', comment: 'Followers' },
  { path: '/account/following', comment: 'Following' },
  { path: '/ads/*', comment: 'An ad, its buy and offer pages' },
  { path: '/c/*', comment: 'A category' },
  { path: '/u/*', comment: 'A seller' },
  { path: '/account/ads/*', comment: 'One of my ads' },
  { path: '/account/orders/*', comment: 'An order' },
];

function clean(value: string | undefined): string {
  return (value ?? '').trim();
}

export function buildAppleAppSiteAssociation(env: Env = process.env) {
  const teamId = clean(env.APPLE_TEAM_ID).toUpperCase();
  if (!TEAM_ID.test(teamId)) return null;
  const bundleId = clean(env.IOS_BUNDLE_ID) || DEFAULT_IOS_BUNDLE_ID;
  if (!APP_ID.test(bundleId)) return null;
  return {
    applinks: {
      details: [
        {
          appIDs: [`${teamId}.${bundleId}`],
          components: APP_PATHS.map(({ path, comment }) => ({ '/': path, comment })),
        },
      ],
    },
  };
}

export function parseFingerprints(raw: string | undefined): string[] {
  return clean(raw)
    .split(',')
    .map((item) => item.trim().toUpperCase())
    .filter((item) => SHA256_FINGERPRINT.test(item));
}

export function buildAssetLinks(env: Env = process.env) {
  const fingerprints = parseFingerprints(env.ANDROID_SHA256_CERT_FINGERPRINTS);
  if (fingerprints.length === 0) return null;
  const packageName = clean(env.ANDROID_PACKAGE) || DEFAULT_ANDROID_PACKAGE;
  if (!APP_ID.test(packageName)) return null;
  return [
    {
      relation: ['delegate_permission/common.handle_all_urls'],
      target: {
        namespace: 'android_app',
        package_name: packageName,
        sha256_cert_fingerprints: fingerprints,
      },
    },
  ];
}

const CACHE_CONTROL = 'public, max-age=3600';

/** 200 with the JSON body, or 404 when the association cannot be built. */
export function associationResponse(body: unknown): Response {
  if (body === null) {
    return new Response('Not found', {
      status: 404,
      headers: { 'Cache-Control': 'no-store' },
    });
  }
  return new Response(JSON.stringify(body), {
    status: 200,
    headers: {
      'Content-Type': 'application/json',
      'Cache-Control': CACHE_CONTROL,
    },
  });
}
