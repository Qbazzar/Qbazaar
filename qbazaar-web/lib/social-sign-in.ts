/** Social sign-in providers the login card can offer, in display order. */
export type SocialProviderId = 'google' | 'facebook' | 'apple';

export type SocialSignInFlags = Record<SocialProviderId, boolean>;

/** Nothing shown: the answer to "is it configured?" when nobody has said yes. */
export const NO_SOCIAL_SIGN_IN: SocialSignInFlags = { google: false, facebook: false, apple: false };

/**
 * `data.auth` of the public settings. Only a literal `true` shows a provider,
 * so a failed fetch, an older API or a malformed answer all hide the row.
 */
export function parseSocialSignInFlags(data: unknown): SocialSignInFlags {
  if (typeof data !== 'object' || data === null) return NO_SOCIAL_SIGN_IN;
  const auth = (data as { auth?: unknown }).auth;
  if (typeof auth !== 'object' || auth === null) return NO_SOCIAL_SIGN_IN;
  const flags = auth as Record<string, unknown>;
  return { google: flags.google === true, facebook: flags.facebook === true, apple: flags.apple === true };
}
