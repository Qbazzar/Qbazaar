import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { setClientLocale } from '@/lib/i18n/locale';

import type { Media } from '@/lib/api/types';

import { formatAdAge, formatAdPrice, photoSources, placeLabel } from './format';

describe('formatAdPrice', () => {
  beforeEach(() => setClientLocale('en'));

  it('prefixes the currency and groups digits', () => {
    expect(formatAdPrice({ price: 285000, price_type: 'fixed' }, 'en')).toBe('QAR 285,000');
  });

  it('uses the Arabic currency with Latin digits in Arabic', () => {
    setClientLocale('ar');
    expect(formatAdPrice({ price: 2350, price_type: 'fixed' }, 'ar')).toBe('ر.ق 2,350');
  });

  it.each([
    [{ price: null, price_type: 'fixed' as const }, 'Contact for price'],
    [{ price: 10, price_type: 'contact' as const }, 'Contact for price'],
    [{ price: 0, price_type: 'free' as const }, 'Free'],
  ])('labels %o as %s', (ad, label) => {
    expect(formatAdPrice(ad, 'en')).toBe(label);
  });
});

describe('formatAdAge', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-10-06T12:00:00Z'));
  });
  afterEach(() => vi.useRealTimers());

  it.each([
    ['2026-10-06T11:30:00Z', '30 minutes ago'],
    ['2026-10-06T07:00:00Z', '5 hours ago'],
    ['2026-10-04T12:00:00Z', '2 days ago'],
  ])('%s -> %s', (iso, label) => {
    expect(formatAdAge(iso, 'en')).toBe(label);
  });

  it('is empty without a date', () => {
    expect(formatAdAge(null, 'en')).toBe('');
  });
});

describe('placeLabel', () => {
  const pearl = { name: { en: 'The Pearl', ar: 'اللؤلؤة' } };

  it('uses the localized place name when the tree has it', () => {
    expect(placeLabel('the-pearl', 'en', pearl)).toBe('The Pearl');
    expect(placeLabel('the-pearl', 'ar', pearl)).toBe('اللؤلؤة');
  });

  it('falls back to the slug as words', () => {
    expect(placeLabel('al-wakrah', 'en')).toBe('al wakrah');
    expect(placeLabel('al-wakrah', 'en', null)).toBe('al wakrah');
  });
});

describe('photoSources', () => {
  const photo: Media = {
    id: '1',
    collection: 'images',
    url: 'https://api.qbazaar.qa/original',
    sizes: { thumbnail: 't.jpg', medium: 'm.jpg', large: 'l.jpg', original_webp: 'o.webp' },
    webp: { thumbnail: 't.webp', medium: 'm.webp', large: 'l.webp' },
    blurhash: null,
    width: null,
    height: null,
    order: 0,
    size_bytes: 0,
  };

  it('tries the WebP copy first, then the JPEG of that size, the other size and the original', () => {
    expect(photoSources(photo, 'medium')).toEqual(['m.webp', 'm.jpg', 'l.jpg', 'https://api.qbazaar.qa/original']);
    expect(photoSources(photo, 'large')).toEqual(['l.webp', 'l.jpg', 'm.jpg', 'https://api.qbazaar.qa/original']);
  });

  it('starts with the JPEG while the copy is missing or the API does not list copies', () => {
    expect(photoSources({ ...photo, webp: { thumbnail: null, medium: null, large: null } }, 'medium')[1]).toBe('m.jpg');
    expect(photoSources({ ...photo, webp: undefined }, 'medium').filter(Boolean)[0]).toBe('m.jpg');
    expect(photoSources(null, 'medium')).toEqual([]);
  });
});
