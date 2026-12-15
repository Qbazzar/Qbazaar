import type { InternalAxiosRequestConfig } from 'axios';
import { afterEach, describe, expect, it } from 'vitest';
import { setClientLocale } from '@/lib/i18n/locale';
import { loadApiInstance } from './client';
import { addPageLanguage } from './page-language';

afterEach(() => setClientLocale('ar'));

function call(config: Partial<InternalAxiosRequestConfig>): InternalAxiosRequestConfig {
  return addPageLanguage({ headers: {}, ...config } as InternalAxiosRequestConfig);
}

describe('page language on API calls', () => {
  it('asks for Arabic on an Arabic page', () => {
    setClientLocale('ar');
    expect(call({ url: '/api/v1/conversations' }).params).toEqual({ lang: 'ar' });
  });

  it('asks for English on an English page and keeps the other query values', () => {
    setClientLocale('en');
    expect(call({ url: '/api/v1/conversations', params: { page: 2 } }).params).toEqual({ page: 2, lang: 'en' });
  });

  it('keeps a language the call already chose', () => {
    setClientLocale('ar');
    expect(call({ url: '/api/v1/home', params: { lang: 'en' } }).params).toEqual({ lang: 'en' });
  });

  it('keeps a language written in the address itself', () => {
    setClientLocale('ar');
    expect(call({ url: '/api/v1/categories/cars?lang=en' }).params).toBeUndefined();
  });

  it('adds the language to query values given as URLSearchParams without changing the caller copy', () => {
    setClientLocale('en');
    const original = new URLSearchParams({ page: '2' });
    const sent = call({ url: '/api/v1/ads', params: original }).params as URLSearchParams;
    expect(sent.get('lang')).toBe('en');
    expect(sent.get('page')).toBe('2');
    expect(original.has('lang')).toBe(false);
  });

  it('is applied to every call made through the shared client', async () => {
    setClientLocale('en');
    const instance = await loadApiInstance();
    let sent: InternalAxiosRequestConfig | undefined;
    instance.defaults.adapter = async (config) => {
      sent = config;
      return { data: {}, status: 200, statusText: 'OK', headers: {}, config };
    };

    await instance.get('/api/v1/notifications');

    expect(sent?.params).toEqual({ lang: 'en' });
  });
});
