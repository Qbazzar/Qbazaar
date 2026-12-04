'use client';

import { useEffect } from 'react';

import { ARABIC_FONT_FAMILY } from '@/app/fonts/arabic';

// Past this the font loads even on a busy page; Safari, without requestIdleCallback, waits the same.
const IDLE_TIMEOUT_MS = 2000;

function loadArabicFont(): void {
  document.fonts?.load(`1em ${ARABIC_FONT_FAMILY}`, 'العربية').catch(() => undefined);
}

/**
 * English pages do not preload Noto Kufi Arabic, and its unicode-range keeps Latin text from
 * fetching it. Their language menu still names Arabic in Arabic, so the face is fetched once the
 * page has loaded and gone idle: the menu then draws that name in it from its first opening, and
 * the font stays out of the page load.
 */
export function ArabicFontWarmup() {
  useEffect(() => {
    let cancelIdle = () => {};
    const scheduleLoad = () => {
      if (typeof window.requestIdleCallback === 'function') {
        const handle = window.requestIdleCallback(loadArabicFont, { timeout: IDLE_TIMEOUT_MS });
        cancelIdle = () => window.cancelIdleCallback(handle);
      } else {
        const handle = window.setTimeout(loadArabicFont, IDLE_TIMEOUT_MS);
        cancelIdle = () => window.clearTimeout(handle);
      }
    };

    if (document.readyState === 'complete') scheduleLoad();
    else window.addEventListener('load', scheduleLoad, { once: true });

    return () => {
      window.removeEventListener('load', scheduleLoad);
      cancelIdle();
    };
  }, []);

  return null;
}
