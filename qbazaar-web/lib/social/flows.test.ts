import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { CodeClientConfig } from './google';

// The test DOM would try to fetch an appended script and fail it at once, so the tags are captured instead.
let added: HTMLScriptElement[] = [];
const scripts = () => added;
const finishLoading = () => scripts().forEach((script) => script.dispatchEvent(new Event('load')));

beforeEach(() => {
  vi.resetModules();
  added = [];
  vi.spyOn(document.head, 'appendChild').mockImplementation((node) => {
    added.push(node as HTMLScriptElement);
    return node;
  });
});

afterEach(() => {
  vi.restoreAllMocks();
  delete window.google;
  delete window.AppleID;
  delete window.FB;
  delete window.fbAsyncInit;
});

describe('provider SDK loading', () => {
  it('adds no script just by importing the flows', async () => {
    await import('./index');

    expect(scripts()).toHaveLength(0);
  });

  it.each([
    ['google', 'https://accounts.google.com/gsi/client'],
    ['apple', 'https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/en_US/appleid.auth.js'],
    ['facebook', 'https://connect.facebook.net/en_US/sdk.js'],
  ] as const)('injects the %s script once, on load()', async (id, url) => {
    const { SOCIAL_FLOWS } = await import('./index');

    void SOCIAL_FLOWS[id].load('client');
    void SOCIAL_FLOWS[id].load('client');

    expect(scripts().map((script) => script.src)).toEqual([url]);
  });

  it('forgets a failed load so the next intent can retry', async () => {
    const { loadScript } = await import('./load-script');

    const first = loadScript('https://example.test/sdk.js');
    scripts()[0].dispatchEvent(new Event('error'));
    await expect(first).rejects.toThrow('social_script_failed');

    void loadScript('https://example.test/sdk.js');
    expect(scripts()).toHaveLength(2);
  });
});

describe('google', () => {
  it('asks for the code inside start() and resolves with it', async () => {
    const { googleFlow } = await import('./google');
    const requestCode = vi.fn();
    let callback: (response: { code?: string }) => void = () => undefined;
    window.google = {
      accounts: {
        oauth2: {
          initCodeClient: vi.fn((config: CodeClientConfig) => {
            callback = config.callback;
            return { requestCode };
          }),
        },
      },
    };

    expect(googleFlow.isReady()).toBe(true);
    const pending = googleFlow.start('web-client');
    expect(requestCode).toHaveBeenCalledTimes(1);
    callback({ code: 'one-time-code' });

    await expect(pending).resolves.toEqual({ provider: 'google', code: 'one-time-code' });
  });

  it('reports a closed popup as a cancel and a refused one as blocked', async () => {
    const { googleFlow } = await import('./google');
    const { SocialCancelledError, SocialPopupBlockedError } = await import('./types');
    let fail: (error: { type: string }) => void = () => undefined;
    window.google = {
      accounts: {
        oauth2: {
          initCodeClient: (config: CodeClientConfig) => {
            fail = config.error_callback;
            return { requestCode: () => undefined };
          },
        },
      },
    };

    const closed = googleFlow.start('web-client');
    fail({ type: 'popup_closed' });
    await expect(closed).rejects.toBeInstanceOf(SocialCancelledError);

    const blocked = googleFlow.start('web-client');
    fail({ type: 'popup_failed_to_open' });
    await expect(blocked).rejects.toBeInstanceOf(SocialPopupBlockedError);
  });

  it('is not ready before the SDK has loaded', async () => {
    const { googleFlow } = await import('./google');

    expect(googleFlow.isReady()).toBe(false);
  });
});

describe('apple', () => {
  it('opens the popup right away with a fresh nonce and returns the token and first-time name', async () => {
    const { appleFlow } = await import('./apple');
    const init = vi.fn();
    const signIn = vi.fn(async () => ({
      authorization: { id_token: 'apple-id-token', state: init.mock.calls[0][0].state as string },
      user: { name: { firstName: 'Sara', lastName: 'Ali' } },
    }));
    window.AppleID = { auth: { init, signIn } };

    const pending = appleFlow.start('service.id');

    expect(init).toHaveBeenCalledTimes(1);
    expect(signIn).toHaveBeenCalledTimes(1);
    const config = init.mock.calls[0][0];
    expect(config).toMatchObject({ clientId: 'service.id', scope: 'name email', usePopup: true });
    expect(config.redirectURI).toBe(`${window.location.origin}/auth/apple/callback`);
    await expect(pending).resolves.toEqual({
      provider: 'apple',
      id_token: 'apple-id-token',
      nonce: config.nonce,
      client: 'web',
      name: 'Sara Ali',
    });
  });

  it('uses a different nonce for every attempt', async () => {
    const { appleFlow } = await import('./apple');
    const init = vi.fn();
    window.AppleID = { auth: { init, signIn: () => new Promise<never>(() => undefined) } };

    void appleFlow.start('service.id');
    void appleFlow.start('service.id');

    expect(init.mock.calls[0][0].nonce).not.toBe(init.mock.calls[1][0].nonce);
  });

  it('treats a dismissed popup as a cancel', async () => {
    const { appleFlow } = await import('./apple');
    const { SocialCancelledError } = await import('./types');
    window.AppleID = { auth: { init: vi.fn(), signIn: () => Promise.reject({ error: 'popup_closed_by_user' }) } };

    await expect(appleFlow.start('service.id')).rejects.toBeInstanceOf(SocialCancelledError);
  });
});

describe('facebook', () => {
  it('initialises the app once the SDK announces itself, then logs in with the email scope', async () => {
    const { facebookFlow } = await import('./facebook');
    const init = vi.fn();
    const login = vi.fn((callback: (response: { authResponse: { accessToken: string } }) => void) =>
      callback({ authResponse: { accessToken: 'fb-token' } }),
    );

    const loaded = facebookFlow.load('app-1');
    expect(facebookFlow.isReady()).toBe(false);
    window.FB = { init, login };
    window.fbAsyncInit?.();
    await loaded;
    finishLoading();

    expect(init).toHaveBeenCalledWith({ appId: 'app-1', version: expect.any(String), cookie: false, xfbml: false });
    expect(facebookFlow.isReady()).toBe(true);
    await expect(facebookFlow.start('app-1')).resolves.toEqual({ provider: 'facebook', access_token: 'fb-token' });
    expect(login).toHaveBeenCalledWith(expect.any(Function), { scope: 'email' });
  });

  it('reads a login without an access token as a cancel', async () => {
    const { facebookFlow } = await import('./facebook');
    const { SocialCancelledError } = await import('./types');
    window.FB = { init: vi.fn(), login: (callback) => callback({ authResponse: null }) };

    await expect(facebookFlow.start('app-1')).rejects.toBeInstanceOf(SocialCancelledError);
  });
});
