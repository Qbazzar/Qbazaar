import { loadScript } from './load-script';
import { SocialCancelledError, SocialPopupBlockedError, type SocialFlow } from './types';

const SCRIPT_URL = 'https://accounts.google.com/gsi/client';

interface CodeResponse {
  code?: string;
  error?: string;
}

export interface CodeClientConfig {
  client_id: string;
  scope: string;
  ux_mode: 'popup';
  callback: (response: CodeResponse) => void;
  error_callback: (error: { type: string }) => void;
}

declare global {
  interface Window {
    google?: { accounts?: { oauth2?: { initCodeClient(config: CodeClientConfig): { requestCode(): void } } } };
  }
}

/**
 * Google's code client in popup mode: the page keeps its own tile and gets an
 * authorization code, which the API trades for the id_token with the client secret.
 */
export const googleFlow: SocialFlow = {
  id: 'google',
  load: () => loadScript(SCRIPT_URL),
  isReady: () => Boolean(window.google?.accounts?.oauth2),
  start(clientId) {
    return new Promise((resolve, reject) => {
      const oauth2 = window.google?.accounts?.oauth2;
      if (!oauth2) {
        reject(new Error('social_sdk_missing'));
        return;
      }
      const client = oauth2.initCodeClient({
        client_id: clientId,
        scope: 'openid email profile',
        ux_mode: 'popup',
        callback: (response) =>
          response.code ? resolve({ provider: 'google', code: response.code }) : reject(new SocialCancelledError()),
        error_callback: (error) =>
          reject(error.type === 'popup_failed_to_open' ? new SocialPopupBlockedError() : new SocialCancelledError()),
      });
      client.requestCode();
    });
  },
};
