import Link from 'next/link';

import { buttonVariants } from '@/components/design-system/Button';
import { siteFrame } from '@/components/design-system/site-frame';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

/** "Have something to offer?" panel above the places: a short pitch and the way to the post-ad flow. */
export function HomePostCta() {
  return (
    <section aria-labelledby="home-post-cta" className={cn(siteFrame, 'py-5')}>
      <div className="flex flex-col items-center gap-4 rounded-qb-xl bg-qb-brand-soft px-6 py-9 text-center">
        <h2 id="home-post-cta" className="text-[clamp(22px,3vw,28px)] font-semibold text-qb-ink">
          {t('home.post_cta.title', 'Have something to offer?')}
        </h2>
        <p className="max-w-[640px] text-qb-body text-qb-ink-secondary">
          {t('home.post_cta.text', 'Start with a clear listing and representative photos, then respond to interested people.')}
        </p>
        <Link href="/post-ad" className={buttonVariants({ size: 'md' })}>
          {t('home.post_cta.button', 'Post a Listing')}
        </Link>
      </div>
    </section>
  );
}
