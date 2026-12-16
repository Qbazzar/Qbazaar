import type { InternalAxiosRequestConfig } from 'axios';
import { getLocale } from '@/lib/i18n/locale';

function carriesLang(config: InternalAxiosRequestConfig): boolean {
  const { params, url } = config;
  if (/[?&]lang=/.test(url ?? '')) return true;
  if (params instanceof URLSearchParams) return params.has('lang');
  return params?.lang !== undefined;
}

/**
 * Asks the API for the language of the page on every call. `?lang=` outranks the
 * member's saved language, so server texts (chat lines, notices, errors) match the
 * page even when the account was saved in the other language. A call that already
 * names a language keeps it.
 */
export function addPageLanguage(config: InternalAxiosRequestConfig): InternalAxiosRequestConfig {
  if (carriesLang(config)) return config;
  const lang = getLocale();
  config.params =
    config.params instanceof URLSearchParams
      ? new URLSearchParams([...config.params, ['lang', lang]])
      : { ...config.params, lang };
  return config;
}
