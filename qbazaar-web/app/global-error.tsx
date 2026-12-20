'use client';

import { useSyncExternalStore } from 'react';

import { buttonVariants } from '@/components/design-system/Button';
import { AlertCircleIcon } from '@/components/design-system/icons';
import { StateIcon } from '@/components/design-system/StatePanel';
import { dirFor, isLocale, LOCALE_COOKIE, type Locale } from '@/lib/i18n/locale';
import { cn } from '@/lib/utils';

import { fontVariables } from './fonts';
import './globals.css';

const COPY: Record<Locale, { title: string; body: string; retry: string; home: string; reference: string }> = {
  ar: {
    title: 'حدث خطأ ما',
    body: 'واجهنا مشكلة غير متوقعة. حاول مرة أخرى بعد قليل.',
    retry: 'إعادة المحاولة',
    home: 'العودة إلى الرئيسية',
    reference: 'رمز المرجع',
  },
  en: {
    title: 'Something went wrong',
    body: 'We hit an unexpected problem. Please try again in a moment.',
    retry: 'Try again',
    home: 'Back to home',
    reference: 'Reference',
  },
};

const noopSubscribe = () => () => {};

/** The visitor's locale from the cookie; null on the server and until hydration, so both languages show. */
function readLocale(): Locale | null {
  const match = document.cookie.match(new RegExp(`(?:^|; )${LOCALE_COOKIE}=([^;]*)`));
  const value = match?.[1];
  return isLocale(value) ? value : null;
}

/**
 * Last-resort boundary for errors thrown in the root layout itself. It
 * replaces the whole document, so it renders its own <html>/<body>, loads the
 * global styles and fonts itself and depends on no provider or i18n bundle.
 * The language comes from the locale cookie; without one both are shown.
 */
export default function GlobalError({
  error,
  unstable_retry,
}: {
  error: Error & { digest?: string };
  unstable_retry: () => void;
}) {
  const locale = useSyncExternalStore(noopSubscribe, readLocale, () => null);
  const shown: Locale[] = locale ? [locale] : ['ar', 'en'];
  const primary = COPY[shown[0]];

  return (
    <html lang={locale ?? 'ar'} dir={dirFor(locale ?? 'ar')} className={fontVariables}>
      <body className="flex min-h-svh items-center justify-center bg-qb-page p-4 font-qb text-qb-ink">
        <title>{shown.map((l) => COPY[l].title).join(' · ')}</title>
        <main className="flex w-full max-w-[806px] flex-col items-center rounded-qb-2xl border border-qb-line bg-qb-surface px-6 py-12 text-center shadow-qb-card">
          <div
            aria-hidden="true"
            className="mb-6 flex size-[92px] items-center justify-center rounded-qb-2xl border border-qb-line bg-qb-surface shadow-qb-brand"
          >
            <StateIcon icon={AlertCircleIcon} tone="muted" />
          </div>
          {shown.map((l, i) => (
            <section key={l} lang={l} dir={dirFor(l)} className={cn(i > 0 && 'mt-6 border-t border-qb-line pt-6')}>
              {i === 0 ? (
                <h1 className="font-qb text-qb-h4 font-medium tracking-normal text-qb-ink-muted">{COPY[l].title}</h1>
              ) : (
                <p className="font-qb text-qb-h5 font-medium text-qb-ink-muted">{COPY[l].title}</p>
              )}
              <p className="mt-2 text-qb-body text-qb-ink-disabled">{COPY[l].body}</p>
            </section>
          ))}
          {error.digest ? (
            <p dir="ltr" className="mt-4 text-qb-body-sm text-qb-ink-disabled">
              {primary.reference}: {error.digest}
            </p>
          ) : null}
          <div className="mt-8 flex flex-wrap justify-center gap-3">
            <button type="button" onClick={() => unstable_retry()} className={buttonVariants({ size: 'sm' })}>
              {shown.map((l) => COPY[l].retry).join(' · ')}
            </button>
            {/* A plain anchor: the router may be what crashed. */}
            {/* eslint-disable-next-line @next/next/no-html-link-for-pages */}
            <a href="/" className={buttonVariants({ variant: 'outline', size: 'sm' })}>
              {shown.map((l) => COPY[l].home).join(' · ')}
            </a>
          </div>
        </main>
      </body>
    </html>
  );
}
