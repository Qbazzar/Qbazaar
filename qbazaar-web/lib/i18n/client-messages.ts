import type { Locale } from './locale';
import { registerMessages } from './messages';

const loading: Partial<Record<Locale, Promise<void>>> = {};

async function importMessages(locale: Locale): Promise<Record<string, unknown>> {
  const imported = locale === 'en' ? await import('@/i18n/en.json') : await import('@/i18n/ar.json');
  return imported.default;
}

type MessageImporter = (locale: Locale) => Promise<Record<string, unknown>>;

/**
 * Loads the locale's dictionary once, as its own chunk: a browser renders a
 * single language until a language switch reloads the page, so it never needs
 * the other dictionary. A failed load is forgotten so the next call retries
 * instead of rethrowing the cached rejection until a full reload.
 */
export function loadMessages(locale: Locale, importer: MessageImporter = importMessages): Promise<void> {
  loading[locale] ??= importer(locale)
    .then((messages) => registerMessages(locale, messages))
    .catch((error: unknown) => {
      delete loading[locale];
      throw error;
    });
  return loading[locale];
}
