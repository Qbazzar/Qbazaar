import type { NextConfig } from "next";
import withBundleAnalyzer from "@next/bundle-analyzer";

// Pages that only make sense signed in. The account layout is a client
// component and cannot export metadata, so the header covers these paths.
const PRIVATE_PATHS = ["/account/:path*", "/checkout/:path*", "/post-ad", "/impersonate"];

// Browser protections on every response. The policy limits framing, <base>
// and plugins only: a script policy needs a per-request nonce, which would
// turn every statically rendered page dynamic. If a script policy is ever added,
// the sign-in SDKs need accounts.google.com, appleid.cdn-apple.com and connect.facebook.net. Browsers ignore HSTS over
// plain HTTP, so local development is unaffected.
export const SECURITY_HEADERS = [
  { key: "Content-Security-Policy", value: "frame-ancestors 'none'; base-uri 'self'; object-src 'none'" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  // Location stays available to the site itself for the "near me" search.
  { key: "Permissions-Policy", value: "camera=(), microphone=(), payment=(), usb=(), geolocation=(self)" },
  { key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" },
];

const nextConfig: NextConfig = {
  poweredByHeader: false,
  // Without this Next removes the RSC headers and the `_rsc` query before proxy.ts runs, so the proxy could not
  // tell a Flight response from a page and would mark it cacheable. The app has no i18n routing or pages-router data
  // URLs, the only things the normalisation rewrites.
  skipProxyUrlNormalize: true,
  async headers() {
    return [
      { source: "/:path*", headers: SECURITY_HEADERS },
      ...PRIVATE_PATHS.map((source) => ({
        source,
        headers: [{ key: "X-Robots-Tag", value: "noindex, nofollow" }],
      })),
    ];
  },
  images: {
    // Disabled until the production storage host (S3/CDN/Laravel /storage) is
    // finalised. Once known, switch to `remotePatterns` and remove this flag
    // to re-enable Next.js image optimisation.
    unoptimized: true,
  },
};

// Emit the bundle treemap reports when `ANALYZE=true` (otherwise a no-op):
//   ANALYZE=true npm run build
export default withBundleAnalyzer({ enabled: process.env.ANALYZE === "true" })(
  nextConfig,
);
