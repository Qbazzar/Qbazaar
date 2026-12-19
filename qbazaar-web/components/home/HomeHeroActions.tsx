import Link from 'next/link';

import { buttonVariants } from '@/components/design-system/Button';
import { t } from '@/lib/i18n/messages';

/**
 * The hero's two entry points, under the search: browse the listings or post one. The post button is a
 * plain link like the header's: /post-ad asks a visitor who is not signed in to log in and brings them back.
 */
export function HomeHeroActions() {
  return (
    <div className="mt-6 flex flex-wrap items-center justify-center gap-3">
      <Link href="/ads" className={buttonVariants({ size: 'md' })}>
        {t('home.hero.cta_browse', 'Browse Listings')}
      </Link>
      <Link href="/post-ad" className={buttonVariants({ variant: 'secondary', size: 'md' })}>
        {t('home.hero.cta_post', 'Post a Listing')}
      </Link>
    </div>
  );
}
