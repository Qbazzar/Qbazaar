/**
 * Synchronous i18n lookup used across the app as `t('dot.path')`.
 *
 * Server bundles read both locale dictionaries; a browser holds only the
 * active locale's, loaded once by <LocaleProvider> (see ./client-messages), so
 * no page ships the other language. The active one is chosen per call via
 * `getLocale()` (cookie-driven, see ./locale), so a language switch is just a
 * cookie change + reload, with no change to the call-sites.
 */
import { getLocale, type Locale } from './locale';

type Dict = Record<string, unknown>;

const dictionaries: Partial<Record<Locale, Dict>> = {};

/** Makes a locale's dictionary available to `t()`; a browser calls it once the locale's chunk has loaded. */
export function registerMessages(locale: Locale, messages: Dict): void {
  dictionaries[locale] = messages;
}

function messagesFor(locale: Locale): Dict | undefined {
  if (typeof window === 'undefined') {
    // Server bundles only: the build defines `typeof window` as "object" for the browser, so this
    // branch and the two JSON files it requires drop out of browser bundles.
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    dictionaries[locale] ??= (locale === 'en' ? require('@/i18n/en.json') : require('@/i18n/ar.json')) as Dict;
  }
  return dictionaries[locale];
}

/** Whether `t()` can answer in this locale yet (always on the server). */
export function hasMessages(locale: Locale): boolean {
  return messagesFor(locale) !== undefined;
}

export function t(
  key: string,
  varsOrFallback?: Record<string, string | number> | string,
  maybeFallback?: string,
): string {
  // Support both `t(key)`, `t(key, fallback)`, and `t(key, vars)` / `t(key, vars, fallback)`.
  const vars =
    typeof varsOrFallback === 'object' && varsOrFallback !== null
      ? varsOrFallback
      : undefined;
  const fallback =
    typeof varsOrFallback === 'string' ? varsOrFallback : maybeFallback;

  const parts = key.split('.');
  let cur: unknown = messagesFor(getLocale());
  for (const part of parts) {
    if (cur && typeof cur === 'object' && part in (cur as Dict)) {
      cur = (cur as Dict)[part];
    } else {
      return fallback ?? key;
    }
  }
  const raw = typeof cur === 'string' ? cur : (fallback ?? key);
  if (!vars) return raw;
  return raw.replace(/\{(\w+)\}/g, (_, name: string) =>
    name in vars ? String(vars[name]) : `{${name}}`,
  );
}

/**
 * Translate a Zod error message that we encoded as an i18n key, e.g.
 * `auth.errors.password_min`. If the path doesn't resolve we return the
 * original message untouched (useful for "real" runtime errors).
 */
export function translateMaybeKey(message: string | undefined): string {
  if (!message) return '';
  if (!message.includes('.')) return message;
  const translated = t(message);
  // If we got the key back unchanged, it wasn't a known key — return raw.
  return translated === message ? message : translated;
}
