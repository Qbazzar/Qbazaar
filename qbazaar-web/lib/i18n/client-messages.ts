import type { Locale } from './locale';
import { registerMessages } from './messages';

const loading: Partial<Record<Locale, Promise<void>>> = {};

async function importMessages(locale: Locale): Promise<Record<string, unknown>> {
  const imported = locale === 'en' ? await import('@/i18n/en.json') : await import('@/i18n/ar.json');
  return imported.default;
}

/**
 * Loads the locale's dictionary once, as its own chunk: a browser renders a
 * single language until a language switch reloads the page, so it never needs
 * the other dictionary.
 */
export function loadMessages(locale: Locale): Promise<void> {
  loading[locale] ??= importMessages(locale).then((messages) => registerMessages(locale, messages));
  return loading[locale];
}
