'use client';

import { createContext, use, type ReactNode } from 'react';

import { NO_SOCIAL_SIGN_IN, type SocialSignInFlags } from '@/lib/social-sign-in';

// Fails closed: until the layout answers, no provider is offered.
const SocialSignInContext = createContext<SocialSignInFlags>(NO_SOCIAL_SIGN_IN);

/** Hands the providers the layout read from the API's public settings to the login card. */
export function SocialSignInProvider({ flags, children }: { flags: SocialSignInFlags; children: ReactNode }) {
  return <SocialSignInContext value={flags}>{children}</SocialSignInContext>;
}

export function useSocialSignInFlags(): SocialSignInFlags {
  return use(SocialSignInContext);
}
