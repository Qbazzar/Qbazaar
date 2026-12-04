# QBazaar Web

> The Next.js web client for QBazaar, running against the Laravel API in `../qbazaar-api`.

**Status (2026-10-08):** every MVP page works against the live API. In V2 (M3, tasks `FE-16.x` in [MILESTONES-V2.md](../qbazaar-contracts/MILESTONES-V2.md)) the app kept its routes and data layer and was reskinned to the new Figma design, with [`Qbazzar/Qbazaar-front`](https://github.com/Qbazzar/Qbazaar-front) as the pixel reference.

## Pages today

- Home, categories (`/c/...`, `/categories`), ad list and detail (`/ads`), search with facets and saved searches
- Post-an-ad wizard (`/post-ad`) and ad editing
- Account (`/account/...`): profile, security, sessions, verification, privacy, blocked users, data export, my ads, messages (live chat and offers, typing indicator), notifications, favorites, recently viewed, saved searches, support
- Cash order cycle: Buy Now and Make an Offer pages (`/ads/{id}/buy`, `/ads/{id}/offer`), purchase-request and offer cards in the chat, checkout (`/checkout/{orderId}`), orders (`/account/orders`), wallet, commission settlements, withdrawals and payout accounts (`/account/wallet/...`), paid promotions (`/account/promotions`)
- Public seller profiles (`/u/...`), CMS pages (`/p/...`), help center, support
- Auth: register, login, OTP, password reset, email verification
- Arabic/English switch (cookie based), SEO/PWA (sitemap, robots, manifest, Open Graph, JSON-LD), web push when the FCM variables are set

Not there yet (V2): passwordless login, online payments.

## Stack

- Next.js 16 (App Router) · React 19 · TypeScript 5 (strict)
- Tailwind CSS 4 + shadcn/ui; the design in `styles/design-tokens.css`, with the old QBFront tokens (coral `#F37335`) still in `app/globals.css` for the shadcn primitives; light theme only
- TanStack Query 5 + axios · Zustand · React Hook Form + Zod · nuqs
- i18n: a synchronous `t()` over `i18n/{ar,en}.json`, locale from a cookie (`next-intl` is installed but its routing isn't used)
- Realtime: Laravel Echo + pusher-js against Reverb, authorised at `POST /api/v1/broadcasting/auth` with the Bearer token
- Web push: Firebase JS SDK, loaded only when the `NEXT_PUBLIC_FCM_*` variables are set
- Tests: Vitest + Testing Library (happy-dom)

## Design system (M3)

The new Figma design lives next to the old look until every page is reskinned. [DESIGN-MAP.md](DESIGN-MAP.md) maps each route to its reference page and Figma frames.

- **Tokens** in `styles/design-tokens.css`, all prefixed `qb-`: colours (`bg-qb-brand`, `text-qb-ink`, `border-qb-line`...), type scale (`text-qb-h1` ... `text-qb-tiny`), radii (`rounded-qb-md`...), shadows (`shadow-qb-card`...), the page gutter (`px-qb-gutter`: 40 / 30 / 16 px at 1440 / 744 / 390, fluid between), content width (`max-w-qb-content`) and the reference breakpoints (`qb-tablet:` from 601 px, `qb-desktop:` from 1001 px). Colours are the design's exact values (owner decision: never darkened for contrast), and text on brand fills is `text-qb-on-brand`. A colour the file lacks gets a new token with the reference value; `lib/design-tokens.test.ts` pins the key ones. Pages use the tokens, never raw colours (`text-white` included).
- **Fonts** follow Qbazaar-front exactly and are self-hosted with `next/font/local` (`app/fonts/`), so builds download nothing: `font-qb` is Poppins 400/500/600 (preloaded) and 700 (totals and amounts, loaded on use), `font-qb-label` Montserrat 400-600 (status chips and notes), `font-qb-script` Story Script 400 (the big "Location"), `font-qb-script-compact` Dancing Script 700 (the same word on phones), `font-qb-brand` Acme 400 (the "Q BAZAAR" wordmark). Every stack falls back to Noto Kufi Arabic (one variable file, wght 100-900, preloaded) for Arabic glyphs, so Latin text and digits keep the reference face in both directions. Use the `font-qb*` utilities with the usual weight utilities (`font-normal`, `font-medium`, `font-semibold`, `font-bold`); the stacks are the `--font-qb*` variables. `globals.css` still sets every `h1`-`h6` in the old face, so headings take `font-qb` themselves (the design-system headings do); inside a `font-qb` container they also inherit it.
- **Numbers and dates** use Latin digits (0-9) in both languages, as the reference and the Arabic copy write them: format numbers with `formatNumber` and give every other `Intl` formatter `intlLocale(locale)`, both from `lib/i18n/format` (`ar-QA-u-nu-latn` in Arabic). Never hard-code `ar-EG`, which writes Arabic-Indic digits.
- **Components** in `components/design-system/`: `Button` (+ `buttonVariants` for links), `Field`, `Input`, `Select`, `Textarea`, `Badge`, `Chip`, `Card`, `AdCard`, `CompanyCard`, `SectionHeader`, `Modal`, `Sheet` (bottom sheet or start-edge drawer), `Tabs`, `Pagination` (category.html's pager; `size="lg"` for companies.html's), `Breadcrumb`, `Avatar`, `Icon`, `EmptyState`, `Switch`, `LinkTile`, `PageShell`, `StatePanel`, `Notice`, `RadioCard`, `StatTile`, `AdRowCard` (the seller page's listing row). Import each from its own file. Only `Modal`/`Sheet`, `Tabs` and `Switch` are client components. Every interactive element takes `focusRing` (`focus-ring.ts`): nothing at rest, a solid outline on keyboard focus, forced-colors mode included. In Tailwind 4 `outline-none` also zeroes the outline style, so a hand-written ring must name `focus-visible:outline-solid` too, and a ring drawn with `ring-*` (a shadow, which forced colors drop) takes `focus-visible:outline-hidden` beside it. Page columns: `site-frame.ts` is the 1360 px column inside the fluid site gutter (header, footer, home, catalog); `page-frame.ts` the 1440 px column with 16 / 24 / 40 px gutters of the product, seller and companies frames; `page-gutter.ts` the 16 / 30 / 40 px gutters of the account, order and post-ad frames.
- **Shared pieces built on them**: `components/ads/AdSummaryCard` shows an API `AdSummary` as an `AdCard` (with its spec chips); `lib/ads/format` (`formatAdPrice`, `formatAdAge`, `placeLabel`) and `lib/i18n/format` (`formatNumber`) format card values; `components/account/useSignOut` signs out like the account menu. The home page reads its category tiles, ad rails and companies from one cached `GET /api/v1/home` query (`useHomeFeedQuery`), seeded with the copy the page fetches on the server so the first HTML carries them; the places collage, the search suggestions and the card places share `GET /api/v1/locations/qatar`, which the page also fetches on the server (`QatarPlacesProvider`), and the recently viewed rail reads its own endpoint. Toasts (`components/ui/sonner`) are the design's mint banner (401:13703): top centre, 92 px down (84 on phones), no close button; info, warnings and errors keep their tone tints in the same banner. The site header and footer stay off the routes in `components/layout/own-chrome.ts` (the auth shell, which draws its own bar).

## Local setup

```bash
npm install
cp .env.example .env.local
npm run dev   # http://localhost:3000
```

Environment variables (`.env.local`):

| Variable | Use |
|----------|-----|
| `NEXT_PUBLIC_API_URL` | API origin: `http://localhost:8000` for the real backend, `http://localhost:4010` for the Prism mock (`cd ../qbazaar-contracts && npm run mock`) |
| `QBAZAAR_API_URL` | Optional server-side API origin for the refresh-cookie route handlers; falls back to `NEXT_PUBLIC_API_URL` |
| `NEXT_PUBLIC_APP_URL` | Public site origin for canonical, Open Graph and sitemap URLs |
| `NEXT_PUBLIC_REVERB_APP_KEY`, `_HOST`, `_PORT`, `_SCHEME` | Reverb WebSocket for chat and live notifications |
| `NEXT_PUBLIC_FCM_API_KEY`, `_PROJECT_ID`, `_SENDER_ID`, `_APP_ID`, `_VAPID_KEY` | Web push; leave empty to turn it off |

`NEXT_PUBLIC_*` values are baked in at build time, so changing them needs a rebuild. The production values live in `../deploy/web.env.production.template`.

## Scripts

```bash
npm run dev         # dev server
npm run build       # production build
npm run start       # serve the build
npm run typecheck   # tsc --noEmit
npm test            # Vitest
```

CI (`.github/workflows/web-ci.yml`) runs `typecheck`, `test` and `build` on pull requests and on pushes to `main` and `develop` that touch this folder.

## SEO

The language comes from a cookie, so every page has one URL; `og:locale` names the page's language and the other one is the alternate. Titles and descriptions follow the visitor's language.

**Metadata.** Public pages build their title, description, canonical URL, Open Graph and Twitter card with `pageMetadata()` (`lib/page-metadata.ts`); the root layout adds the `| QBazaar` suffix. An ad shares its first photo, other pages the branded card. Listings (`/ads`, `/c/{slug}`, `/categories`) are their own canonical page by page (`?page=3`, title "… – Page 3"); a sort, a view or a tracking tag drops out of the canonical, and a filtered list points at the plain listing (`lib/listing-canonical.ts`). Search results, the sign-in pages, the account area, checkout, the deal pages, post-ad and impersonation are `noindex` (page metadata, or the `X-Robots-Tag` header in `next.config.ts` for the client-only areas).

**Structured data.** Rendered on the server, inside the HTML, from the data the page already fetched (no extra request), through `components/seo/JsonLd.tsx`, which escapes `<`, `>`, `&` and U+2028/9 so user text cannot close the script tag. The builders are in `lib/structured-data.ts`:

| Page | JSON-LD |
|---|---|
| Home | `WebSite` with a `SearchAction` on `/search?q=` (sitelinks search box), `Organization` |
| Ad (`AdJsonLd`) | `Product` with an `Offer` (price, QAR, availability, condition, seller as `Person` or `Organization`, photos), `BreadcrumbList` |
| Category (`CategoryJsonLd`) | `BreadcrumbList`, `ItemList` of the first results the page was seeded with |

Only a live ad with stock is `InStock`: sold is `SoldOut`, reserved or out of stock is `OutOfStock`, an ad past its expiry is `Discontinued`. Only values from Google's merchant listing list are used (schema.org's `Reserved` is not on it). An ad with no price ("contact for price") or a "wanted" ad gets no `Product`, which Google would flag as an invalid item.

**robots.txt and sitemaps.** `robots.txt` blocks `/account/`, `/checkout/`, `/api/` and `/impersonate`, and lists three sitemaps:

| URL | Holds |
|---|---|
| `/sitemap.xml` (`app/sitemap.ts`) | The static pages and every category |
| `/sitemaps/ads.xml` | Sitemap index over `/sitemaps/ads/{n}.xml`: every publicly listed ad, with its last change |
| `/sitemaps/companies.xml` | Sitemap index over `/sitemaps/companies/{n}.xml`: every active business account (`/u/{id}`) |

Each chunk file is one page of `GET /api/v1/sitemap/{ads,companies}` (5000 entries, far below the 50,000-URL limit). The API caches a chunk for an hour and the web keeps its copy as long, so crawlers never reach the database; when the API does not answer, the sitemap routes return `503` with `Retry-After` instead of an empty list.

## Deploy

Production runs `next start` under systemd on the same cPanel server as the API, behind an Apache reverse proxy and Cloudflare (`qbazaar.qa`). Pushing to the `production` branch runs `.github/workflows/deploy-web.yml`, which builds on the server with `deploy/scripts/deploy-web.sh`. See [deploy/README.md](../deploy/README.md).
