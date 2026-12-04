import type { DehydratedState } from '@tanstack/react-query';

import type { Ad, AdCondition, AdSummary } from '@/lib/api/types';
import { adOfferPrice, publicImageUrl } from '@/lib/ads/format';
import { localized } from '@/lib/i18n/locale';
import { absoluteUrl, breadcrumbJsonLd } from '@/lib/seo';

const SCHEMA = 'https://schema.org';
const LOGO_PATH = '/icons/icon-512.png';
const DEFAULT_CURRENCY = 'QAR';

/** A listing page names this many of its first results; the cards below the fold add nothing for a crawler. */
export const ITEM_LIST_MAX = 20;

export type JsonLdNode = Record<string, unknown>;

/** The ad page's copy of the ad: the API adds `is_reserved` to the shared `Ad`. */
export type JsonLdAd = Ad & { is_reserved?: boolean };

export function organizationJsonLd(name: string): JsonLdNode {
  return {
    '@context': SCHEMA,
    '@type': 'Organization',
    name,
    url: absoluteUrl('/'),
    logo: absoluteUrl(LOGO_PATH),
  };
}

/** WebSite node whose SearchAction points at the real `/search?q=` page. */
export function websiteJsonLd(name: string): JsonLdNode {
  return {
    '@context': SCHEMA,
    '@type': 'WebSite',
    name,
    url: absoluteUrl('/'),
    potentialAction: {
      '@type': 'SearchAction',
      target: { '@type': 'EntryPoint', urlTemplate: `${absoluteUrl('/search')}?q={search_term_string}` },
      'query-input': 'required name=search_term_string',
    },
  };
}

function isPast(stamp: string | null | undefined, now: Date): boolean {
  const time = stamp ? Date.parse(stamp) : Number.NaN;
  return Number.isFinite(time) && time <= now.getTime();
}

/**
 * schema.org ItemAvailability of an ad. Only a live ad that can still be
 * bought is InStock: the public copy can be a sold ad, or an active one past
 * its expiry that the hourly sweep has not closed yet.
 *
 * Only values Google's merchant listing docs support are used: schema.org's
 * own `Reserved` is not among them, so a reserved ad, which nobody else can
 * buy until the hold ends, is OutOfStock.
 */
export function adAvailability(ad: AvailabilityInput, now: Date = new Date()): string {
  return `${SCHEMA}/${availabilityName(ad, now)}`;
}

type AvailabilityInput = Pick<JsonLdAd, 'status' | 'expires_at' | 'quantity' | 'is_reserved'>;

function availabilityName(ad: AvailabilityInput, now: Date): string {
  if (ad.status === 'sold') return 'SoldOut';
  if (ad.status !== 'active' || isPast(ad.expires_at, now)) return 'Discontinued';
  if (typeof ad.quantity === 'number' && ad.quantity <= 0) return 'OutOfStock';
  return ad.is_reserved ? 'OutOfStock' : 'InStock';
}

const ITEM_CONDITION: Record<AdCondition, string> = {
  new: 'NewCondition',
  like_new: 'UsedCondition',
  used: 'UsedCondition',
};

function sellerOf(user: NonNullable<Ad['user']>): JsonLdNode {
  return {
    '@type': user.account_type === 'business' ? 'Organization' : 'Person',
    name: user.business_name || user.full_name,
    url: absoluteUrl(`/u/${user.id}`),
  };
}

/** "2026-12-31" of an expiry still ahead, the date the asked price holds until. */
function priceValidUntil(ad: Pick<Ad, 'expires_at'>, now: Date): string | null {
  if (!ad.expires_at || isPast(ad.expires_at, now)) return null;
  const time = Date.parse(ad.expires_at);
  return Number.isFinite(time) ? new Date(time).toISOString().slice(0, 10) : null;
}

/** Only a real price makes an Offer: free ads are 0, "contact for price" has none. */
function offerOf(ad: JsonLdAd, now: Date): JsonLdNode | null {
  const price = adOfferPrice(ad);
  if (price == null) return null;

  const condition = ad.condition ? ITEM_CONDITION[ad.condition] : undefined;
  const validUntil = priceValidUntil(ad, now);

  return {
    '@type': 'Offer',
    price,
    priceCurrency: ad.currency || DEFAULT_CURRENCY,
    availability: adAvailability(ad, now),
    url: absoluteUrl(`/ads/${ad.id}`),
    ...(condition ? { itemCondition: `${SCHEMA}/${condition}` } : {}),
    ...(validUntil ? { priceValidUntil: validUntil } : {}),
    ...(ad.user ? { seller: sellerOf(ad.user) } : {}),
  };
}

/**
 * Product + Offer of an ad page, or null when the ad offers nothing at a
 * price: a "wanted" ad asks for an item, and a Product without an offer is
 * an invalid item to Google.
 */
export function productJsonLd(ad: JsonLdAd, now: Date = new Date()): JsonLdNode | null {
  if (ad.ad_type === 'wanted') return null;

  const offer = offerOf(ad, now);
  if (!offer) return null;

  const images = [...new Set((ad.images ?? []).map(publicImageUrl).filter(Boolean))];
  const description = ad.description?.trim();

  return {
    '@context': SCHEMA,
    '@type': 'Product',
    name: ad.title,
    ...(description ? { description } : {}),
    url: absoluteUrl(`/ads/${ad.id}`),
    ...(images.length > 0 ? { image: images } : {}),
    offers: offer,
  };
}

export interface BreadcrumbLabels {
  home: string;
  categories: string;
}

/** Home › Categories › {category} › {ad}. */
export function adBreadcrumbJsonLd(ad: Pick<Ad, 'id' | 'title' | 'category'>, labels: BreadcrumbLabels): JsonLdNode {
  const category = ad.category?.slug
    ? [{ name: localized(ad.category.name) || ad.category.slug, path: `/c/${ad.category.slug}` }]
    : [];

  return breadcrumbJsonLd([
    { name: labels.home, path: '/' },
    { name: labels.categories, path: '/categories' },
    ...category,
    { name: ad.title, path: `/ads/${ad.id}` },
  ]);
}

/** Home › Categories › {each category of the trail}. */
export function categoryBreadcrumbJsonLd(trail: Array<{ slug: string; name: string }>, labels: BreadcrumbLabels): JsonLdNode {
  return breadcrumbJsonLd([
    { name: labels.home, path: '/' },
    { name: labels.categories, path: '/categories' },
    ...trail.map((crumb) => ({ name: crumb.name, path: `/c/${crumb.slug}` })),
  ]);
}

/** ItemList of the first results a listing page shows, each pointing at its ad page; null for an empty list. */
export function adItemListJsonLd(ads: Array<Pick<AdSummary, 'id' | 'title'>>, name?: string): JsonLdNode | null {
  const items = ads.slice(0, ITEM_LIST_MAX);
  if (items.length === 0) return null;

  return {
    '@context': SCHEMA,
    '@type': 'ItemList',
    ...(name ? { name } : {}),
    numberOfItems: items.length,
    itemListElement: items.map((ad, index) => ({
      '@type': 'ListItem',
      position: index + 1,
      url: absoluteUrl(`/ads/${ad.id}`),
      name: ad.title,
    })),
  };
}

function isAdRow(value: unknown): value is AdSummary {
  return typeof value === 'object' && value !== null && typeof (value as AdSummary).id === 'string' && typeof (value as AdSummary).title === 'string';
}

/** The cards of one seeded query: a listing page's rows, or the ads of a category overview's sections. */
function adsOfQueryData(data: unknown): unknown[] {
  if (typeof data !== 'object' || data === null) return [];

  const { data: rows, sections } = data as { data?: unknown; sections?: unknown };
  if (Array.isArray(rows)) return rows;
  if (Array.isArray(sections)) return sections.flatMap((section) => (Array.isArray(section?.ads) ? section.ads : []));
  return [];
}

/**
 * The ads the page's seed already holds, in the order the page shows them,
 * so the JSON-LD needs no request of its own.
 */
export function adsOfSeed(seed: DehydratedState | undefined): AdSummary[] {
  const seen = new Set<string>();
  const ads: AdSummary[] = [];

  for (const query of seed?.queries ?? []) {
    for (const row of adsOfQueryData(query.state.data)) {
      if (isAdRow(row) && !seen.has(row.id)) {
        seen.add(row.id);
        ads.push(row);
      }
    }
  }

  return ads;
}
