import type { Locale } from '@/lib/i18n/locale';

/*
 * Noto Kufi Arabic, the face every Arabic glyph is drawn in (owner pick 2026-10-09).
 *
 * next/font can only preload per layout, and every page shares the root layout, so its copy of this
 * file was preloaded on English pages too (about 110 KB). The file is served from public/fonts
 * instead, under a name that carries the start of its SHA-256 (lib/fonts.test.ts checks it), so it
 * can be cached for a year (next.config.ts) and the root layout preloads it only where Arabic is
 * the page language.
 */
export const ARABIC_FONT_FAMILY = 'notoKufiArabic';
export const ARABIC_FONT_URL = '/fonts/noto-kufi-arabic-variable.d830749c.woff2';

/** Every code point the file maps (app/fonts/README.md): the Arabic blocks and the joiners and marks. */
const ARABIC_RANGES = 'U+0600-06FF, U+0750-077F, U+08A0-08FF, U+200C-200F, U+FB50-FDFF, U+FE70-FEFF';
/** The two spaces the file also maps. Arabic pages take them from it, so words keep its word spacing. */
const SPACE_RANGES = 'U+0020, U+00A0';

/**
 * The @font-face of the page's language. Both cover every Arabic glyph of the file, so Arabic text
 * on English pages (the language menu's "العربية") is still drawn in it. Only Arabic pages include
 * the spaces: on English pages a Latin face (Poppins) comes first and draws every space, and a
 * space in range would make the browser fetch this file for Latin text whenever the Latin face of
 * that text is still loading.
 */
export function arabicFontFace(locale: Locale): string {
  const ranges = locale === 'ar' ? `${SPACE_RANGES}, ${ARABIC_RANGES}` : ARABIC_RANGES;
  return `@font-face{font-family:${ARABIC_FONT_FAMILY};src:url(${ARABIC_FONT_URL}) format("woff2");font-weight:100 900;font-style:normal;font-display:swap;unicode-range:${ranges}}`;
}
