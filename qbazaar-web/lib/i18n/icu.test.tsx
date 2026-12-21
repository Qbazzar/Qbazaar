/**
 * The lock resolves intl-messageformat to a new major through use-intl. The app formats copy
 * with its own helpers, so this pins what ICU plural, select and rich text produce for the
 * real English and Arabic strings, to catch any change in that major.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { createTranslator } from 'next-intl';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';

import { intlLocale } from './format';

type Tree = { [key: string]: string | Tree };
const load = (locale: 'en' | 'ar') => JSON.parse(readFileSync(join(process.cwd(), 'i18n', `${locale}.json`), 'utf8')) as Tree;
const messages = { en: load('en'), ar: load('ar') };

function entry(locale: 'en' | 'ar', path: string): string | Tree {
  return path.split('.').reduce<string | Tree>((node, key) => (node as Tree)[key], messages[locale]);
}

/** One ICU plural from the CLDR category entries the app files already hold. */
function icuPlural(locale: 'en' | 'ar', path: string): string {
  const forms = entry(locale, path) as Record<string, string>;
  return `{count, plural, ${Object.entries(forms).map(([category, text]) => `${category} {${text}}`).join(' ')}}`;
}

function translator(locale: 'en' | 'ar', icu: Record<string, string>) {
  return createTranslator({ locale: intlLocale(locale), messages: icu });
}

describe('ICU through next-intl', () => {
  it('picks the Arabic plural category for 0, 1, 2, 3, 11 and 100', () => {
    const t = translator('ar', { articles: icuPlural('ar', 'help.article_count') });
    const outputs = [0, 1, 2, 3, 11, 100].map((count) => t('articles', { count }));
    expect(outputs).toEqual(['لا توجد مقالات', 'مقال واحد', 'مقالان', '3 مقالات', '11 مقالًا', '100 مقال']);
  });

  it('picks the English plural category', () => {
    const t = translator('en', { articles: icuPlural('en', 'help.article_count') });
    expect([0, 1, 2, 11].map((count) => t('articles', { count }))).toEqual(['0 articles', '1 article', '2 articles', '11 articles']);
  });

  it('selects between real captions', () => {
    for (const locale of ['en', 'ar'] as const) {
      const purchases = entry(locale, 'orders.list.caption_purchases') as string;
      const sales = entry(locale, 'orders.list.caption_sales') as string;
      const t = translator(locale, { caption: `{role, select, buyer {${purchases}} seller {${sales}} other {?}}` });
      expect([t('caption', { role: 'buyer' }), t('caption', { role: 'seller' }), t('caption', { role: 'x' })]).toEqual([purchases, sales, '?']);
    }
  });

  it('renders rich text around a variable', () => {
    const t = translator('en', { welcome: 'Welcome to <b>{name}</b>, enjoy' });
    const html = renderToStaticMarkup(<>{t.rich('welcome', { name: 'Q Bazaar', b: (chunks) => <strong>{chunks}</strong> })}</>);
    expect(html).toBe('Welcome to <strong>Q Bazaar</strong>, enjoy');
  });
});
