'use client';

import { createContext, use } from 'react';

import { loadMessages } from '@/lib/i18n/client-messages';
import { isLocale, registerRenderLocaleReader, setClientLocale, type Locale } from '@/lib/i18n/locale';
import { hasMessages } from '@/lib/i18n/messages';

// The locale of the render in progress. Only the server reads it: one server
// process renders many requests at once, while a browser tab renders one locale.
const RenderLocaleContext = createContext<Locale | null>(null);

if (typeof window === 'undefined') {
  registerRenderLocaleReader(() => use(RenderLocaleContext));
} else {
  // Start the dictionary download as soon as this module runs, before hydration reaches the provider.
  const lang = document.documentElement.lang;
  if (isLocale(lang)) loadMessages(lang).catch(() => undefined);
}

/**
 * Seeds the client-side locale (read by the synchronous `t()` / `getLocale()`)
 * from the value the server already resolved from the `NEXT_LOCALE` cookie.
 *
 * Set during render (not in an effect) so the very first client render uses the
 * same locale the server rendered — no text flash, no hydration mismatch. It's
 * an idempotent assignment to a module-level value, safe to repeat. The context
 * keeps concurrent server renders apart (see lib/i18n/locale).
 *
 * In a browser the children render once the locale's dictionary has loaded:
 * hydration waits for it with the server HTML on screen.
 */
export function LocaleProvider({
  locale,
  children,
}: {
  locale: Locale;
  children: React.ReactNode;
}) {
  setClientLocale(locale);
  if (!hasMessages(locale)) use(loadMessages(locale));

  return <RenderLocaleContext value={locale}>{children}</RenderLocaleContext>;
}
