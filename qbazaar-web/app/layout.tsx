import type { Metadata, Viewport } from 'next';
import { ThemeProvider } from 'next-themes';
import { preload } from 'react-dom';
import { Toaster } from '@/components/ui/sonner';
import { SiteHeaderGate } from '@/components/layout/SiteHeader';
import { SiteFooter } from '@/components/layout/SiteFooter';
import { SiteFooterGate } from '@/components/layout/SiteFooterGate';
import { ImpersonationBanner } from '@/components/layout/ImpersonationBanner';
import { MAIN_CONTENT_ID } from '@/components/layout/main-content';
import { ArabicFontWarmup } from '@/components/i18n/ArabicFontWarmup';
import { LocaleProvider } from '@/components/i18n/LocaleProvider';
import { dirFor } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { resolveServerLocale } from '@/lib/i18n/server';
import { openGraphLocale } from '@/lib/page-metadata';
import { siteUrl } from '@/lib/seo';
import { fontVariables } from './fonts';
import { ARABIC_FONT_URL, arabicFontFace } from './fonts/arabic';
import { Providers } from './providers';
import './globals.css';

export const viewport: Viewport = {
  themeColor: '#f38057',
};

export async function generateMetadata(): Promise<Metadata> {
  await resolveServerLocale();
  const brand = t('brand.name', 'QBazaar');

  return {
    metadataBase: new URL(siteUrl()),
    title: {
      default: `${brand} — ${t('brand.tagline', 'سوق قطر الودود للإعلانات المبوبة')}`,
      template: `%s | ${brand}`,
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
  const locale = await resolveServerLocale();
  const arabic = locale === 'ar';
  // Arabic pages draw every word in Noto Kufi Arabic, so its file starts with the page; English pages fetch it later.
  if (arabic) preload(ARABIC_FONT_URL, { as: 'font', type: 'font/woff2', crossOrigin: '' });

  return (
    <html
      lang={locale}
      dir={dirFor(locale)}
      suppressHydrationWarning
      // The sticky header is 88 px tall: keep focused and linked-to elements below it.
      className={`${fontVariables} scroll-pt-24`}
    >
      <head>
        <style>{arabicFontFace(locale)}</style>
      </head>
      <body className="flex min-h-full flex-col bg-qb-page">
        <LocaleProvider locale={locale}>
          {/* Light-only product — force light and ignore the OS/system theme. */}
          <ThemeProvider attribute="class" forcedTheme="light">
            <Providers>
              <SiteHeaderGate />
              <div id={MAIN_CONTENT_ID} tabIndex={-1} className="flex-1 outline-none">
                {children}
              </div>
              <SiteFooterGate>
                <SiteFooter />
              </SiteFooterGate>
              <ImpersonationBanner />
            </Providers>
            <Toaster />
          </ThemeProvider>
        </LocaleProvider>
        {arabic ? null : <ArabicFontWarmup />}
      </body>
    </html>
  );
}
