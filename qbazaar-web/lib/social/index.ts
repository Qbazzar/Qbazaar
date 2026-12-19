import type { SocialProviderId } from '@/lib/social-sign-in';

import { appleFlow } from './apple';
import { facebookFlow } from './facebook';
import { googleFlow } from './google';
import type { SocialFlow } from './types';

export const SOCIAL_FLOWS: Record<SocialProviderId, SocialFlow> = {
  google: googleFlow,
  facebook: facebookFlow,
  apple: appleFlow,
};

export { SocialCancelledError, SocialPopupBlockedError, type SocialCredential, type SocialFlow } from './types';
