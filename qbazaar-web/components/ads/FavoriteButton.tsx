'use client';

/**
 * FavoriteButton — heart toggle used on AdCard (overlaid on the image) and on
 * the ad-detail sidebar (inline next to Share).
 *
 * - Live state comes from `useFavoritesStore` so every instance of this button
 *   on the page stays in sync after a single optimistic toggle.
 * - Unauthenticated clicks redirect to `/login?from={current}` instead of
 *   firing the mutation — the heart only fills for signed-in users.
 * - The mutation is optimistic at the store level; the success path simply
 *   reconciles with the server, and the error path rolls back.
 */
import { useMemo } from 'react';
import { useRouter } from 'next/navigation';
import { toast } from '@/lib/toast';

import { HeartIcon } from '@/components/design-system/icons';
import { useFavoritesStore } from '@/store/favorites';
import { useToggleFavoriteMutation } from '@/lib/queries/favorites';
import { useAuthStore } from '@/store/auth';
import { ApiClientError } from '@/lib/api/auth';
import { focusRing } from '@/components/design-system/focus-ring';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { currentLocationPath } from '@/lib/navigation/safe-return-to';
import { cn } from '@/lib/utils';

interface Props {
  adId: string;
  /** Optional initial state used as a fallback before the store hydrates. */
  initialFavorited?: boolean;
  size?: 'sm' | 'md';
  /** Extra classes for the outer button — used to position the overlay. */
  className?: string;
  /** Render a label next to the heart (used in the ad-detail sidebar). */
  withLabel?: boolean;
  /**
   * Title of the ad, for a heart on a card: the button is then named after
   * the ad ("Save Toyota Corolla"), and `aria-pressed` alone tells the state.
   */
  adTitle?: string;
}

const SIZE_CLS: Record<NonNullable<Props['size']>, string> = {
  sm: 'size-8 [&_svg]:size-4',
  md: 'size-10 [&_svg]:size-5',
};

export function FavoriteButton({
  adId,
  initialFavorited = false,
  size = 'sm',
  className,
  withLabel = false,
  adTitle,
}: Props) {
  const router = useRouter();

  const storeHasId = useFavoritesStore((s) => s.ids.has(adId));
  const storeKnown = useFavoritesStore((s) => s.known.has(adId));
  // Until the store has heard about this ad, the server-provided
  // `initialFavorited` keeps the heart from flickering. Once it has, the store
  // wins, so an unsave on the wishlist shows at once and a rollback is visible.
  const favorited = storeKnown ? storeHasId : initialFavorited;

  const isAuthenticated = useAuthStore((s) => Boolean(s.user && s.accessToken));
  const isHydrated = useAuthStore((s) => s.isHydrated);
  const toggleMutation = useToggleFavoriteMutation();

  const labelKey = favorited
    ? 'favorites.tooltip.remove'
    : 'favorites.tooltip.add';
  const label = t(labelKey);
  const name = adTitle ? t('favorites.save_named', { title: adTitle }) : label;

  const handleClick = useMemo(() => {
    return (event: React.MouseEvent<HTMLButtonElement>) => {
      // The button floats over a card's stretched link or a gallery photo;
      // the click must not reach them.
      event.preventDefault();
      event.stopPropagation();

      // Wait for auth hydration so we don't bounce a logged-in user to /login
      // just because the access token hasn't rehydrated yet.
      if (isHydrated && !isAuthenticated) {
        toast.info(t('favorites.sign_in_required'));
        router.push(`/login?from=${encodeURIComponent(currentLocationPath())}`);
        return;
      }

      toggleMutation.mutate(adId, {
        onError: (err) => {
          const code = err instanceof ApiClientError ? err.code : '';
          if (code === 'FAVORITE_AD_NOT_FOUND') {
            toast.error(t('favorites.errors.ad_not_found'));
            return;
          }
          toast.error(
            translateMaybeKey(`favorites.errors.${code.toLowerCase()}`) ||
              t('common.error'),
          );
        },
      });
    };
  }, [adId, isAuthenticated, isHydrated, router, toggleMutation]);

  return (
    <button
      type="button"
      onClick={handleClick}
      aria-label={name}
      aria-pressed={favorited}
      title={label}
      disabled={toggleMutation.isPending}
      className={cn(
        // The reference's white round heart (0 4px 30px shadow; the cards' smaller one passes shadow-qb-soft):
        // a plain span there, so it neither animates nor reacts to the pointer. Callers size and place it.
        'inline-flex cursor-pointer items-center justify-center rounded-[50%] bg-qb-surface text-qb-ink-muted shadow-qb-raised',
        'disabled:cursor-progress disabled:opacity-70',
        focusRing,
        withLabel ? 'gap-2 px-3 py-2 text-qb-caption' : SIZE_CLS[size],
        className,
      )}
    >
      {/* A saved ad's heart is filled with the brand colour and keeps its grey outline (favFill in the design). */}
      <HeartIcon
        aria-hidden="true"
        className={favorited ? 'fill-qb-brand' : 'fill-transparent'}
      />
      {withLabel ? <span className="font-medium">{label}</span> : null}
    </button>
  );
}
