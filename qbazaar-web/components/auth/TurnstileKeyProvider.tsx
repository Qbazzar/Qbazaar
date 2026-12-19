'use client';

import { createContext, use, type ReactNode } from 'react';

import { TURNSTILE_SITE_KEY } from '@/lib/turnstile';

// Before the layout answers, fall back to the build-time key (empty in production).
const SiteKeyContext = createContext(TURNSTILE_SITE_KEY);

/** Hands the site key the layout read from the API's public settings to every <Turnstile>. */
export function TurnstileKeyProvider({ siteKey, children }: { siteKey: string; children: ReactNode }) {
  return <SiteKeyContext value={siteKey}>{children}</SiteKeyContext>;
}

export function useTurnstileSiteKey(): string {
  return use(SiteKeyContext);
}
