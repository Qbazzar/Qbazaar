import type { ImgHTMLAttributes } from 'react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('next/image', () => ({
  default: ({ fill, ...props }: ImgHTMLAttributes<HTMLImageElement> & { fill?: boolean }) => <img data-fill={fill} {...props} />,
}));
vi.mock('@/components/ads/FavoriteButton', () => ({
  FavoriteButton: ({ adId }: { adId: string }) => <button type="button">{`Save ${adId}`}</button>,
}));

import { setClientLocale } from '@/lib/i18n/locale';
import type { AdSummary } from '@/lib/api/types';

import { CatalogAdCard } from './CatalogAdCard';

const ad: AdSummary = {
  id: '01abc',
  title: 'BMW 320d Touring',
  summary: '24/7 plumber available now inside Doha for a small fee.',
  price: 287000,
  price_type: 'fixed',
  currency: 'QAR',
  status: 'active',
  views_count: 0,
  favorites_count: 0,
  primary_image: null,
  location_slug: 'doha',
  category_slug: 'cars',
  published_at: null,
  created_at: '2026-10-01T10:00:00Z',
  spec_chips: [
    { key: 'year', label: 'Year', value: '2019' },
    { key: 'fuel', label: 'Fuel', value: 'Diesel' },
  ],
  promotion: 'premium',
};

const withPhoto: AdSummary = {
  ...ad,
  primary_image: {
    id: '7',
    collection: 'images',
    url: '',
    sizes: { thumbnail: 't.jpg', medium: 'https://cdn.qbazaar.qa/7/m.jpg', large: 'l.jpg', original_webp: 'o.webp' },
    webp: { thumbnail: 't.webp', medium: 'https://cdn.qbazaar.qa/7/m.webp', large: 'l.webp' },
    blurhash: null,
    width: null,
    height: null,
    order: 0,
    size_bytes: 0,
  },
};

describe('CatalogAdCard', () => {
  beforeEach(() => setClientLocale('en'));

  it('lets Latin titles and descriptions find their own direction inside an Arabic page', () => {
    render(<CatalogAdCard ad={ad} layout="row" />);

    expect(screen.getByRole('heading', { name: 'BMW 320d Touring' })).toHaveAttribute('dir', 'auto');
    expect(screen.getByText(ad.summary as string)).toHaveAttribute('dir', 'auto');
  });

  it('puts the price on the phone photo, nothing on the tablet photo and "Top Ad" on the desktop photo', () => {
    render(<CatalogAdCard ad={ad} layout="row" />);
    const prices = screen.getAllByText('QAR 287,000');
    const besideTitle = prices.find((price) => price.parentElement?.querySelector('h3'));
    const onPhoto = prices.find((price) => price !== besideTitle);

    expect(onPhoto).toHaveClass('inline-flex', 'qb-tablet:hidden', 'text-qb-micro', 'font-medium');
    expect(besideTitle).toHaveClass('hidden', 'qb-tablet:block', 'text-qb-h4', 'font-semibold');
    expect(screen.getByText('Top Ad')).toHaveClass('hidden', 'qb-desktop:inline-flex');
  });

  it('sets the list text as category.html does at every width', () => {
    render(<CatalogAdCard ad={ad} layout="row" />);

    expect(screen.getByRole('heading', { level: 3 })).toHaveClass('text-qb-h4', 'font-semibold', 'text-qb-ink');
    expect(screen.getByText(ad.summary as string)).toHaveClass('text-qb-body-sm', 'text-qb-ink-faint');
    expect(screen.getByText('doha').closest('p')).toHaveClass('text-qb-caption', 'text-qb-ink-subtle');
    expect(screen.getByText('2019')).toHaveClass('text-qb-label', 'text-qb-ink-faint');
  });

  it('gives the grid card a two-line description from desktop and the overview card none', () => {
    const { rerender } = render(<CatalogAdCard ad={ad} layout="grid" />);
    expect(screen.getByText(ad.summary as string)).toHaveClass('qb-desktop:line-clamp-2', 'qb-desktop:text-qb-label', 'text-qb-ink-faint');
    expect(screen.getByRole('heading', { level: 3 })).toHaveClass('qb-desktop:text-qb-body', 'qb-desktop:font-medium', 'qb-desktop:text-qb-ink-title');
    const [onPhoto, beside] = screen.getAllByText('QAR 287,000');
    expect(beside).toHaveClass('qb-desktop:hidden');
    expect(onPhoto).toHaveClass('qb-desktop:inline-flex', 'text-qb-micro', 'font-medium');
    expect(screen.queryByText('Top Ad')).not.toBeInTheDocument();

    rerender(<CatalogAdCard ad={ad} layout="tile" />);
    expect(screen.queryByText(ad.summary as string)).not.toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 3 })).toHaveClass('line-clamp-2', 'text-qb-body-sm', 'text-qb-ink-title');
  });

  it('puts the favourite on the photo before the card link, as its own control', () => {
    const { container } = render(<CatalogAdCard ad={ad} layout="tile" />);
    const link = screen.getByRole('link', { name: 'BMW 320d Touring' });
    const favorite = screen.getByRole('button', { name: 'Save 01abc' });

    expect(link).toHaveAttribute('href', '/ads/01abc');
    expect(link.compareDocumentPosition(favorite) & Node.DOCUMENT_POSITION_PRECEDING).toBeTruthy();
    expect(link.contains(favorite)).toBe(false);
    // The reference card draws the heart before the location pin.
    expect(container.querySelector('button, svg')).toBe(favorite);
  });

  it('shows the WebP copy of the photo, and the JPEG when the copy fails to load', () => {
    const { container } = render(<CatalogAdCard ad={withPhoto} layout="row" />);
    const photo = container.querySelector('img') as HTMLImageElement;

    expect(photo).toHaveAttribute('src', 'https://cdn.qbazaar.qa/7/m.webp');
    fireEvent.error(photo);
    expect(container.querySelector('img')).toHaveAttribute('src', 'https://cdn.qbazaar.qa/7/m.jpg');
  });

  describe('a photo below the fold on phones', () => {
    // The title's next/link observes the viewport too, so each observer records what it watches.
    let observers: Array<{ callback: IntersectionObserverCallback; options?: IntersectionObserverInit; targets: Element[] }>;
    const photoObservers = () => observers.filter(({ targets }) => targets.some((target) => target.querySelector('img')));

    beforeEach(() => {
      observers = [];
      vi.stubGlobal(
        'IntersectionObserver',
        class {
          private readonly entry: (typeof observers)[number];
          constructor(callback: IntersectionObserverCallback, options?: IntersectionObserverInit) {
            this.entry = { callback, options, targets: [] };
            observers.push(this.entry);
          }
          observe(target: Element) {
            this.entry.targets.push(target);
          }
          unobserve() {}
          disconnect() {}
          takeRecords() {
            return [];
          }
        },
      );
    });
    afterEach(() => vi.unstubAllGlobals());

    it('stays hidden on phones, where a lazy image that is not displayed is not fetched, until the card nears the viewport', () => {
      const { container } = render(<CatalogAdCard ad={withPhoto} layout="row" deferPhoto />);
      const photo = () => container.querySelector('img') as HTMLImageElement;

      expect(photo()).toHaveClass('hidden', 'qb-tablet:block', 'object-cover');
      expect(photo()).toHaveAttribute('loading', 'lazy');
      expect(photoObservers()).toHaveLength(1);
      expect(photoObservers()[0].options?.rootMargin).toBe('200px');

      act(() => photoObservers()[0].callback([{ isIntersecting: true } as IntersectionObserverEntry], {} as IntersectionObserver));

      expect(photo()).not.toHaveClass('hidden');
      expect(photo()).toHaveClass('object-cover');
    });

    it('leaves the first cards alone', () => {
      const { container } = render(<CatalogAdCard ad={withPhoto} layout="row" eager priority />);

      expect(container.querySelector('img')).not.toHaveClass('hidden');
      expect(container.querySelector('img')).toHaveAttribute('loading', 'eager');
      expect(photoObservers()).toHaveLength(0);
    });

    it('keeps a JPEG copy in a <noscript> for phones without JavaScript, where nothing would unhide the photo', () => {
      const html = renderToString(<CatalogAdCard ad={withPhoto} layout="row" deferPhoto />);
      const fallback = /<noscript>(.*?)<\/noscript>/.exec(html)?.[1] ?? '';

      expect(fallback).toContain('src="https://cdn.qbazaar.qa/7/m.jpg"');
      expect(fallback).toContain('loading="lazy"');
      expect(fallback).toContain('qb-tablet:hidden');
    });

    it('adds no <noscript> copy to the first cards', () => {
      expect(renderToString(<CatalogAdCard ad={withPhoto} layout="row" eager priority />)).not.toContain('<noscript');
    });
  });
});
