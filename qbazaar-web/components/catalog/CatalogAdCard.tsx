'use client';

import Image from 'next/image';
import Link from 'next/link';

import { useImageFallback } from '@/hooks/useImageFallback';
import { useOnceVisible } from '@/hooks/useOnceVisible';
import { FavoriteButton } from '@/components/ads/FavoriteButton';
import { Badge, Chip } from '@/components/design-system/Badge';
import { cardHover } from '@/components/design-system/card-hover';
import { Icon } from '@/components/design-system/Icon';
import { LocationPinSlimIcon } from '@/components/design-system/icons';
import { useQatarPlace } from '@/components/locations/QatarPlacesProvider';
import { formatAdAge, formatAdPrice, photoSources, placeLabel } from '@/lib/ads/format';
import { getLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';
import type { AdSummary } from '@/lib/api/types';

/**
 * The three cards of the reference's listing pages:
 * - `row`: a list result of category.html. The photo sits beside the text and
 *   wraps above it on phones.
 * - `grid`: a result of category.html's grid view. Below 1001 px it is the
 *   `row` card, so one card serves every width and CSS switches the layout.
 * - `tile`: a card of parent-category.html's listing rows.
 */
export type CatalogCardLayout = 'row' | 'grid' | 'tile';

interface CatalogAdCardProps {
  ad: AdSummary;
  layout: CatalogCardLayout;
  /** First cards of the page load eagerly so they are not late for LCP. */
  eager?: boolean;
  /** The card whose photo is the page's LCP: fetched ahead of everything else. */
  priority?: boolean;
  /**
   * A card below the fold on phones. There its photo is left out of the first
   * paint and loads once the card comes within `PHOTO_MARGIN` of the viewport:
   * Chrome's own lazy margin (1,250 px and more) would fetch it alongside the
   * LCP photo. Wider screens keep the native lazy loading.
   */
  deferPhoto?: boolean;
  className?: string;
}

const PHOTO_MARGIN = '200px';

const IMAGE_SIZES: Record<CatalogCardLayout, string> = {
  row: '(min-width: 1001px) 341px, (min-width: 601px) 245px, 100vw',
  grid: '(min-width: 1001px) 320px, (min-width: 601px) 245px, 100vw',
  tile: '(min-width: 601px) 335px, 72vw',
};

/** The reference's clickable `.qb-card`: the pointer over all of it, the 3 px lift and hover shadow. */
const card = cn(
  'relative cursor-pointer overflow-hidden rounded-qb-xl border border-qb-line bg-qb-surface font-qb',
  cardHover,
  'has-[a:focus-visible]:outline-solid has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-qb-brand-active',
);

/** The orange tag on the photo: the price, or "Top Ad" on the desktop list. */
const photoTag = 'absolute start-3 top-3';

/** Location and age under a hairline. */
const meta = 'flex items-center gap-1.5 border-t border-qb-line text-qb-ink-subtle';

const LAYOUTS = {
  row: {
    card: 'flex flex-wrap gap-[18px] p-4',
    media: 'min-h-[150px] min-w-[180px] flex-[1_1_200px] rounded-qb-lg',
    body: 'flex min-w-[240px] flex-[2_1_300px] flex-col',
    title: 'text-qb-h4 font-semibold text-qb-ink',
    description: 'mt-2.5 mb-3.5 text-qb-body-sm leading-[1.5] text-qb-ink-faint',
    tags: 'mb-auto gap-2',
    chip: 'md',
    meta: 'mt-4 pt-3 text-qb-caption',
    pin: 'size-[15px]',
    pinStroke: 1.6,
    heart: '[&_svg]:size-4',
  },
  grid: {
    card: 'flex flex-wrap gap-[18px] p-4 qb-desktop:h-full qb-desktop:flex-col qb-desktop:flex-nowrap qb-desktop:gap-0 qb-desktop:p-0',
    media:
      'min-h-[150px] min-w-[180px] flex-[1_1_200px] rounded-qb-lg qb-desktop:h-[150px] qb-desktop:min-h-0 qb-desktop:min-w-0 qb-desktop:flex-[0_0_auto] qb-desktop:rounded-none',
    body: 'flex min-w-[240px] flex-[2_1_300px] flex-col qb-desktop:block qb-desktop:min-w-0 qb-desktop:flex-[0_1_auto] qb-desktop:p-4',
    title:
      'text-qb-h4 font-semibold text-qb-ink qb-desktop:mb-4 qb-desktop:text-qb-body qb-desktop:leading-[1.3] qb-desktop:font-medium qb-desktop:text-qb-ink-title',
    description:
      'mt-2.5 mb-3.5 text-qb-body-sm leading-[1.5] text-qb-ink-faint qb-desktop:mt-0 qb-desktop:mb-2.5 qb-desktop:line-clamp-2 qb-desktop:text-qb-label',
    tags: 'mb-auto gap-2 qb-desktop:mb-3 qb-desktop:gap-1.5',
    chip: 'md',
    chipFit: 'qb-desktop:px-2.5 qb-desktop:py-1 qb-desktop:text-qb-micro',
    meta: 'mt-4 pt-3 text-qb-caption qb-desktop:mt-0 qb-desktop:pt-2.5 qb-desktop:text-qb-label',
    pin: 'size-[15px] qb-desktop:size-[13px]',
    pinStroke: 1.6,
    pinFit: 'qb-desktop:stroke-[1.7]',
    heart: '[&_svg]:size-4 qb-desktop:[&_svg]:size-[15px]',
  },
  tile: {
    card: 'flex h-full flex-col',
    media: 'h-[140px]',
    body: 'p-3.5',
    title: 'mb-2 line-clamp-2 text-qb-body-sm leading-[1.35] font-medium text-qb-ink-title',
    description: '',
    tags: 'mb-3 gap-1.5',
    chip: 'sm',
    meta: 'pt-2.5 text-qb-label',
    pin: 'size-[13px]',
    pinStroke: 1.7,
    heart: '[&_svg]:size-[15px]',
  },
} as const;

/**
 * Listing card of the catalog pages, set to the reference's card templates
 * and their typo.css overrides at every width. The title link is stretched
 * over the card, so the card is one tab stop; the favourite sits above it on
 * the photo, which leads the DOM as in the reference.
 */
export function CatalogAdCard({ ad, layout, eager = false, priority = false, deferPhoto = false, className }: CatalogAdCardProps) {
  const locale = getLocale();
  const [mediaRef, nearViewport] = useOnceVisible<HTMLDivElement>(PHOTO_MARGIN, !deferPhoto);
  const place = useQatarPlace(ad.location_slug);
  const styles = LAYOUTS[layout];
  const hasInlinePrice = layout !== 'tile';
  const gridFromDesktop = layout === 'grid';
  const price = formatAdPrice(ad, locale);
  const description = layout !== 'tile' && ad.summary ? ad.summary : null;
  const tags = ad.spec_chips?.map((chip) => chip.value) ?? [];
  const where = [placeLabel(ad.location_slug, locale, place), formatAdAge(ad.published_at, locale)].filter(Boolean).join(' • ');

  return (
    <article className={cn(card, styles.card, className)}>
      {/* The photo and its heart come first, as in the reference card: the heart is the first tab stop and its icon precedes the pin. */}
      <div ref={mediaRef} className={cn('relative shrink-0 overflow-hidden bg-qb-line', styles.media)}>
        <AdPhoto ad={ad} layout={layout} eager={eager} priority={priority} phoneDeferred={!nearViewport} noScriptFallback={deferPhoto} />
        {hasInlinePrice ? (
          <RowPhotoTag price={price} promoted={layout === 'row' && Boolean(ad.promotion)} gridFromDesktop={gridFromDesktop} />
        ) : (
          <PhotoTag className="inline-flex">{price}</PhotoTag>
        )}
        <div className="absolute end-3 top-3 z-10">
          <FavoriteButton
            adId={ad.id}
            adTitle={ad.title}
            // The reference's static white heart: no transition and no hover colour.
            className={cn(
              'size-[30px] cursor-pointer rounded-[15px] bg-qb-surface text-qb-ink-muted shadow-qb-soft ring-0 backdrop-blur-none transition-none hover:text-qb-ink-muted focus-visible:ring-qb-brand-active [&_svg]:stroke-[1.5] [&_svg]:transition-none',
              styles.heart,
            )}
          />
        </div>
      </div>
      <div className={cn('min-w-0', styles.body)}>
        {/* The title and the description each take the direction, and so the alignment, of their own words. */}
        {hasInlinePrice ? (
          <div className={cn('flex items-start justify-between gap-3.5', gridFromDesktop && 'qb-desktop:block')}>
            <CardTitle ad={ad} className={styles.title} />
            <span className={cn('hidden shrink-0 text-qb-h4 font-semibold whitespace-nowrap text-qb-ink qb-tablet:block', gridFromDesktop && 'qb-desktop:hidden')}>{price}</span>
          </div>
        ) : (
          <CardTitle ad={ad} className={styles.title} />
        )}
        {description ? (
          <p dir="auto" className={styles.description}>
            {description}
          </p>
        ) : null}
        {tags.length ? (
          <ul className={cn('flex flex-wrap', styles.tags)}>
            {tags.map((tag, index) => (
              // Two yes/no specs can read the same.
              <li key={`${index}-${tag}`}>
                <Chip size={styles.chip} className={'chipFit' in styles ? styles.chipFit : undefined}>{tag}</Chip>
              </li>
            ))}
          </ul>
        ) : null}
        {where ? (
          <p className={cn(meta, styles.meta)}>
            <Icon icon={LocationPinSlimIcon} strokeWidth={styles.pinStroke} className={cn(styles.pin, 'pinFit' in styles && styles.pinFit)} />
            {/* The age is worked out again at hydration, when it may have moved on by a minute. */}
            <span className="truncate" suppressHydrationWarning>
              {where}
            </span>
          </p>
        ) : null}
      </div>
    </article>
  );
}

function CardTitle({ ad, className }: { ad: AdSummary; className: string }) {
  return (
    <h3 dir="auto" className={cn('min-w-0 font-qb tracking-normal', className)}>
      <Link prefetch={false} href={`/ads/${ad.id}`} className="outline-none after:absolute after:inset-0 after:z-1">
        {ad.title}
      </Link>
    </h3>
  );
}

interface AdPhotoProps {
  ad: AdSummary;
  layout: CatalogCardLayout;
  eager: boolean;
  priority: boolean;
  /** Hidden below the tablet width, where a lazy image that is not displayed is not fetched. */
  phoneDeferred: boolean;
  /** A photo deferred on phones: without JavaScript nothing would show it there, so a `<noscript>` copy does. */
  noScriptFallback: boolean;
}

function AdPhoto({ ad, layout, eager, priority, phoneDeferred, noScriptFallback }: AdPhotoProps) {
  const image = ad.primary_image;
  // The WebP copy, then the JPEG medium, the large size and the original (null on listings).
  const sources = photoSources(image, 'medium');
  const { src: url, onError } = useImageFallback(sources);
  if (!url) {
    return <span className="flex size-full items-center justify-center text-qb-micro text-qb-ink-subtle">{t('media.no_image', 'بدون صورة')}</span>;
  }
  // The JPEG: a WebP copy can still be missing, and without JavaScript nothing moves on to the next file.
  const jpeg = sources.slice(1).find(Boolean);
  return (
    <>
      <Image
        src={url}
        alt=""
        fill
        sizes={IMAGE_SIZES[layout]}
        loading={eager || priority ? 'eager' : 'lazy'}
        fetchPriority={priority ? 'high' : undefined}
        onError={onError}
        className={cn('object-cover', phoneDeferred && 'hidden qb-tablet:block')}
      />
      {noScriptFallback && jpeg ? (
        // Inert text while JavaScript runs, so the lazy path, the layout and the LCP stay as they are.
        <noscript>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={jpeg} alt="" loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover qb-tablet:hidden" />
        </noscript>
      ) : null}
    </>
  );
}

function PhotoTag({ className, children }: { className: string; children: string }) {
  return (
    <Badge tone="solid" size="sm" className={cn(photoTag, className)}>
      {children}
    </Badge>
  );
}

/**
 * The list card's photo tag: "Top Ad" on desktop for a promoted ad, none on
 * tablets, and the price on phones, where the price beside the title hides.
 * The grid card keeps the price on the photo from desktop on.
 */
function RowPhotoTag({ price, promoted, gridFromDesktop }: { price: string; promoted: boolean; gridFromDesktop: boolean }) {
  return (
    <>
      <PhotoTag className={cn('inline-flex qb-tablet:hidden', gridFromDesktop && 'qb-desktop:inline-flex')}>{price}</PhotoTag>
      {promoted ? <PhotoTag className="hidden qb-desktop:inline-flex">{t('catalog.card.top_ad', 'إعلان مميز')}</PhotoTag> : null}
    </>
  );
}
