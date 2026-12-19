'use client';

import { createContext, use, type ReactNode } from 'react';

import { NO_SOCIAL_SIGN_IN, type SocialSignInConfig } from '@/lib/social-sign-in';

// Fails closed: until the layout answers, no provider is offered.
const SocialSignInContext = createContext<SocialSignInConfig>(NO_SOCIAL_SIGN_IN);

/** Hands the providers the layout read from the API's public settings to the login card. */
export function SocialSignInProvider({ config, children }: { config: SocialSignInConfig; children: ReactNode }) {
  return <SocialSignInContext value={config}>{children}</SocialSignInContext>;
}

export function useSocialSignInConfig(): SocialSignInConfig {
  return use(SocialSignInContext);
}
