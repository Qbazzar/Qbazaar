/** Social sign-in providers the login card can offer, in display order. */
export type SocialProviderId = 'google' | 'facebook' | 'apple';

export type SocialSignInFlags = Record<SocialProviderId, boolean>;

/** The public identifiers the browser SDKs need; null while a provider is off. */
export type SocialSignInIds = Record<SocialProviderId, string | null>;

export interface SocialSignInConfig {
  flags: SocialSignInFlags;
  ids: SocialSignInIds;
}

/** Nothing shown: the answer to "is it configured?" when nobody has said yes. */
export const NO_SOCIAL_SIGN_IN: SocialSignInConfig = {
  flags: { google: false, facebook: false, apple: false },
  ids: { google: null, facebook: null, apple: null },
};

/** `data.auth_ids` key of each provider's public identifier. */
const ID_KEYS: Record<SocialProviderId, string> = {
  google: 'google_client_id',
  facebook: 'facebook_app_id',
  apple: 'apple_service_id',
};

function recordOf(value: unknown): Record<string, unknown> | null {
  return typeof value === 'object' && value !== null ? (value as Record<string, unknown>) : null;
}

/**
 * `data.auth` and `data.auth_ids` of the public settings. A provider counts
 * only with a literal `true` and a non-empty identifier, so a failed fetch,
 * an older API or a malformed answer all hide the row.
 */
export function parseSocialSignInConfig(data: unknown): SocialSignInConfig {
  const root = recordOf(data);
  const auth = recordOf(root?.auth);
  const authIds = recordOf(root?.auth_ids);
  if (!auth || !authIds) return NO_SOCIAL_SIGN_IN;

  const flags = { ...NO_SOCIAL_SIGN_IN.flags };
  const ids = { ...NO_SOCIAL_SIGN_IN.ids };
  for (const id of Object.keys(ID_KEYS) as SocialProviderId[]) {
    const value = authIds[ID_KEYS[id]];
    const identifier = typeof value === 'string' ? value.trim() : '';
    if (auth[id] === true && identifier !== '') {
      flags[id] = true;
      ids[id] = identifier;
    }
  }
  return { flags, ids };
}
