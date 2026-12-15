import fs from 'node:fs';
import path from 'node:path';

export type Locale = 'en' | 'ar';

/**
 * The tests look screens up by the product's own words: the same en.json / ar.json the web renders from. A scenario
 * therefore reads the same in English and Arabic, and a changed label changes the test with it instead of breaking it.
 */
const DIR = process.env.ACCEPTANCE_I18N_DIR ?? path.resolve(__dirname, '../../../qbazaar-web/i18n');
const catalogs: Partial<Record<Locale, Record<string, unknown>>> = {};

function catalog(locale: Locale): Record<string, unknown> {
  catalogs[locale] ??= JSON.parse(fs.readFileSync(path.join(DIR, `${locale}.json`), 'utf8')) as Record<string, unknown>;
  return catalogs[locale]!;
}

export function hasKey(locale: Locale, key: string): boolean {
  return lookup(locale, key) !== undefined;
}

function lookup(locale: Locale, key: string): string | undefined {
  let node: unknown = catalog(locale);
  for (const part of key.split('.')) {
    if (node && typeof node === 'object' && part in (node as Record<string, unknown>)) {
      node = (node as Record<string, unknown>)[part];
    } else {
      return undefined;
    }
  }
  return typeof node === 'string' ? node : undefined;
}

/** `tr('en', 'auth.login.submit')`. Throws on an unknown key so a renamed message is caught, not silently skipped. */
export function tr(locale: Locale, key: string, vars: Record<string, string | number> = {}): string {
  const raw = lookup(locale, key);
  if (raw === undefined) throw new Error(`Unknown message key "${key}" (${locale})`);
  return raw.replace(/\{(\w+)\}/g, (_, name: string) => (name in vars ? String(vars[name]) : `{${name}}`));
}

/** A regular expression matching the message anywhere, ignoring case; placeholders match any text. */
export function trPattern(locale: Locale, key: string): RegExp {
  const raw = lookup(locale, key);
  if (raw === undefined) throw new Error(`Unknown message key "${key}" (${locale})`);
  const escaped = raw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\\\{\w+\\\}/g, '.+?');
  return new RegExp(escaped, 'i');
}

const API_LANG_DIR = process.env.ACCEPTANCE_API_LANG_DIR ?? path.resolve(__dirname, '../../../qbazaar-api/lang');

/**
 * A line the SERVER writes into a chat (lang/<locale>/chat.php), e.g. `serverChatLine('en', 'purchase_request', 'rejected')`.
 * Only plain lines without placeholders are supported.
 */
export function serverChatLine(locale: Locale, group: string, name: string): string {
  const source = fs.readFileSync(path.join(API_LANG_DIR, locale, 'chat.php'), 'utf8');
  const block = source.match(new RegExp(`'${group}'\\s*=>\\s*\\[([\\s\\S]*?)\\]`));
  const line = block?.[1].match(new RegExp(`'${name}'\\s*=>\\s*'([^']*)'`));
  if (!line) throw new Error(`No server chat line ${group}.${name} in lang/${locale}/chat.php`);
  return line[1];
}
