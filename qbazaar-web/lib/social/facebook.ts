import { loadScript } from './load-script';
import { SocialCancelledError, type SocialFlow } from './types';

const SCRIPT_URL = 'https://connect.facebook.net/en_US/sdk.js';
const GRAPH_VERSION = 'v21.0';

interface LoginResponse {
  authResponse?: { accessToken?: string } | null;
}

interface FacebookSdk {
  init(config: { appId: string; version: string; cookie: false; xfbml: false }): void;
  login(callback: (response: LoginResponse) => void, options: { scope: string }): void;
}

declare global {
  interface Window {
    FB?: FacebookSdk;
    fbAsyncInit?: () => void;
  }
}

let initialised = false;
let loading: Promise<void> | null = null;

/** The SDK calls fbAsyncInit once it has loaded; the app is initialised there, not before. */
function loadAndInit(appId: string): Promise<void> {
  loading ??= new Promise<void>((resolve, reject) => {
    window.fbAsyncInit = () => {
      window.FB?.init({ appId, version: GRAPH_VERSION, cookie: false, xfbml: false });
      initialised = true;
      resolve();
    };
    loadScript(SCRIPT_URL).catch((error: unknown) => {
      loading = null;
      reject(error);
    });
  });
  return loading;
}

/**
 * Facebook Login through the JS SDK with the email permission. The access
 * token it returns is checked by the API against Graph. A blocked popup
 * comes back as a plain "not connected", so it reads as a cancel.
 */
export const facebookFlow: SocialFlow = {
  id: 'facebook',
  load: loadAndInit,
  isReady: () => initialised && Boolean(window.FB),
  start() {
    return new Promise((resolve, reject) => {
      const sdk = window.FB;
      if (!sdk) {
        reject(new Error('social_sdk_missing'));
        return;
      }
      sdk.login(
        (response) => {
          const token = response.authResponse?.accessToken;
          return token ? resolve({ provider: 'facebook', access_token: token }) : reject(new SocialCancelledError());
        },
        { scope: 'email' },
      );
    });
  },
};
