import type { SocialProviderId } from '@/lib/social-sign-in';

/** What a provider's popup hands back; the API turns it into a verified identity. */
export type SocialCredential =
  | { provider: 'google'; code: string }
  | { provider: 'apple'; id_token: string; nonce: string; client: 'web'; name?: string }
  | { provider: 'facebook'; access_token: string };

/** The visitor closed the popup or declined: nothing to report. */
export class SocialCancelledError extends Error {
  constructor() {
    super('social_cancelled');
    this.name = 'SocialCancelledError';
  }
}

/** The browser refused to open the popup (not inside a click): ask for another click. */
export class SocialPopupBlockedError extends Error {
  constructor() {
    super('social_popup_blocked');
    this.name = 'SocialPopupBlockedError';
  }
}

/**
 * One provider's browser SDK. Nothing runs until `load` is called on intent
 * (hover, focus, touch). `start` must be called synchronously from a click
 * once `isReady()` is true, so the popup counts as user-initiated.
 */
export interface SocialFlow {
  readonly id: SocialProviderId;
  load(clientId: string): Promise<void>;
  isReady(): boolean;
  start(clientId: string): Promise<SocialCredential>;
}
