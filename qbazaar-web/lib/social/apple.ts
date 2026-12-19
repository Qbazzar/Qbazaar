import { loadScript } from './load-script';
import { SocialCancelledError, SocialPopupBlockedError, type SocialFlow } from './types';

const SCRIPT_URL = 'https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js';

/** The return URL registered in Apple's console; the popup flow answers through postMessage. */
export const APPLE_REDIRECT_PATH = '/auth/apple/callback';

interface AppleSignInResponse {
  authorization: { id_token: string; state?: string };
  user?: { name?: { firstName?: string; lastName?: string } };
}

interface AppleAuth {
  init(config: {
    clientId: string;
    scope: string;
    redirectURI: string;
    usePopup: true;
    nonce: string;
    state: string;
  }): void;
  signIn(): Promise<AppleSignInResponse>;
}

declare global {
  interface Window {
    AppleID?: { auth: AppleAuth };
  }
}

function randomToken(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

function displayName(user: AppleSignInResponse['user']): string | undefined {
  const name = [user?.name?.firstName, user?.name?.lastName].filter(Boolean).join(' ').trim();
  return name === '' ? undefined : name;
}

/**
 * Sign in with Apple JS in popup mode. A fresh nonce goes in with every
 * attempt and comes back inside the id_token, which the API checks. Apple
 * sends the name only the first time a person signs in.
 */
export const appleFlow: SocialFlow = {
  id: 'apple',
  load: () => loadScript(SCRIPT_URL),
  isReady: () => Boolean(window.AppleID?.auth),
  start(clientId) {
    const auth = window.AppleID?.auth;
    if (!auth) return Promise.reject(new Error('social_sdk_missing'));

    const nonce = randomToken();
    const state = randomToken();
    auth.init({
      clientId,
      scope: 'name email',
      redirectURI: `${window.location.origin}${APPLE_REDIRECT_PATH}`,
      usePopup: true,
      nonce,
      state,
    });

    return auth.signIn().then(
      (response) => {
        if (response.authorization.state !== state) throw new SocialCancelledError();
        return { provider: 'apple', id_token: response.authorization.id_token, nonce, client: 'web', name: displayName(response.user) } as const;
      },
      (error: { error?: string }) => {
        throw error?.error === 'popup_blocked_by_browser' ? new SocialPopupBlockedError() : new SocialCancelledError();
      },
    );
  },
};
