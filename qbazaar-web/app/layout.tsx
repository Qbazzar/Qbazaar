import type { Metadata, Viewport } from 'next';
import { ThemeProvider } from 'next-themes';
import { LazyToaster } from '@/components/ui/lazy-toaster';
import { SiteHeaderGate } from '@/components/layout/SiteHeader';
import { SiteFooter } from '@/components/layout/SiteFooter';
import { SiteFooterGate } from '@/components/layout/SiteFooterGate';
import { ImpersonationBanner } from '@/components/layout/ImpersonationBanner';
import { MAIN_CONTENT_ID } from '@/components/layout/main-content';
import { FeaturesProvider } from '@/components/features/FeaturesProvider';
import { LocaleProvider } from '@/components/i18n/LocaleProvider';
import { TurnstileKeyProvider } from '@/components/auth/TurnstileKeyProvider';
import { SocialSignInProvider } from '@/components/auth/SocialSignInProvider';
import { getPaymentsEnabled, getSocialSignInConfig, getTurnstileSiteKey } from '@/lib/features-server';
import { dirFor } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';
import { openGraphLocale } from '@/lib/page-metadata';
import { siteUrl } from '@/lib/seo';
import { fontVariables } from './fonts';
import { Providers } from './providers';
import './globals.css';

export const viewport: Viewport = {
  themeColor: '#f38057',
};

export async function generateMetadata(): Promise<Metadata> {
  await resolveServerLocale();
  const brand = t('brand.name', 'Q Bazaar');

  return {
    metadataBase: new URL(siteUrl()),
    title: {
      default: t('brand.title_default', 'كيو بازار، إعلانات مبوبة في قطر'),
      template: t('brand.title_template', '%s، كيو بازار'),
    },
    description: t('brand.description', 'بِع واشترِ واكتشف ما حولك في قطر.'),
    openGraph: {
      siteName: brand,
      type: 'website',
      ...openGraphLocale(),
    },
    twitter: {
      card: 'summary_large_image',
    },
  };
}

export default async function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  const [locale, payments, turnstileKey, socialSignIn] = await Promise.all([
    resolveServerLocale(),
    getPaymentsEnabled(),
    getTurnstileSiteKey(),
    getSocialSignInConfig(),
  ]);

  return (
    <html
      lang={locale}
      dir={dirFor(locale)}
      suppressHydrationWarning
      // The sticky header is 88 px tall: keep focused and linked-to elements below it.
      className={`${fontVariables} scroll-pt-24`}
    >
      <body className="flex min-h-full flex-col bg-qb-page">
        <LocaleProvider locale={locale}>
          {/* Light-only product — force light and ignore the OS/system theme. */}
          <ThemeProvider attribute="class" forcedTheme="light">
            <Providers>
              <FeaturesProvider payments={payments}>
                <TurnstileKeyProvider siteKey={turnstileKey}>
                  <SocialSignInProvider config={socialSignIn}>
                    <SiteHeaderGate />
                    <div id={MAIN_CONTENT_ID} tabIndex={-1} className="flex-1 outline-none">
                      {children}
                    </div>
                    <SiteFooterGate>
                      <SiteFooter />
                    </SiteFooterGate>
                    <ImpersonationBanner />
                  </SocialSignInProvider>
                </TurnstileKeyProvider>
              </FeaturesProvider>
            </Providers>
            <LazyToaster />
          </ThemeProvider>
        </LocaleProvider>
      </body>
    </html>
  );
}
