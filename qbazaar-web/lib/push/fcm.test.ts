import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { registerDeviceToken, unregisterDeviceToken } from '@/lib/api/notifications';

import { disablePush, enablePush, isPushConfigured, onForegroundMessage } from './fcm';

const sdk = vi.hoisted(() => {
  const apps: object[] = [];

  return {
    apps,
    loaded: [] as string[],
    initializeApp: vi.fn((config: object) => {
      apps.push(config);
      return config;
    }),
    getApp: vi.fn(() => apps[0]),
    getMessaging: vi.fn(() => 'messaging'),
    getToken: vi.fn(),
    deleteToken: vi.fn(),
    onMessage: vi.fn(),
  };
});

vi.mock('firebase/app', () => {
  sdk.loaded.push('firebase/app');
  return { initializeApp: sdk.initializeApp, getApps: () => sdk.apps, getApp: sdk.getApp };
});

vi.mock('firebase/messaging', () => {
  sdk.loaded.push('firebase/messaging');
  const { getMessaging, getToken, deleteToken, onMessage } = sdk;
  return { getMessaging, getToken, deleteToken, onMessage };
});

vi.mock('@/lib/api/notifications', () => ({
  registerDeviceToken: vi.fn(),
  unregisterDeviceToken: vi.fn(),
}));

const TOKEN_KEY = 'qb.push.token';
const ENV_NAMES = ['API_KEY', 'PROJECT_ID', 'SENDER_ID', 'APP_ID', 'VAPID_KEY'].map((name) => `NEXT_PUBLIC_FCM_${name}`);
const registration = { scope: '/' };
const register = vi.fn();

function stubEnv(value: (name: string) => string): void {
  ENV_NAMES.forEach((name) => vi.stubEnv(name, value(name)));
}

beforeEach(() => {
  vi.clearAllMocks();
  sdk.apps.length = 0;
  window.localStorage.clear();
  register.mockResolvedValue(registration);
  vi.stubGlobal('Notification', { permission: 'granted', requestPermission: vi.fn().mockResolvedValue('granted') });
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { register } });
});

afterEach(() => {
  Reflect.deleteProperty(navigator, 'serviceWorker');
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

// Runs first: a mock factory only runs on the first import, so `loaded` stays empty until then.
describe('push without FCM keys', () => {
  beforeEach(() => stubEnv(() => ''));

  it('reports push as unsupported without touching firebase', async () => {
    expect(isPushConfigured()).toBe(false);
    await expect(enablePush()).resolves.toBe('unsupported');

    expect(register).not.toHaveBeenCalled();
    expect(sdk.loaded).toEqual([]);
  });

  it.each(ENV_NAMES)('stays unconfigured when only %s is missing', (missing) => {
    stubEnv((name) => (name === missing ? '' : `dummy-${name}`));

    expect(isPushConfigured()).toBe(false);
  });

  it('unregisters a stored token on disable without importing firebase', async () => {
    window.localStorage.setItem(TOKEN_KEY, 'dummy-token');

    await disablePush('dummy-access');

    expect(unregisterDeviceToken).toHaveBeenCalledWith('dummy-token', 'dummy-access');
    expect(sdk.loaded).toEqual([]);
  });
});

describe('push with FCM keys', () => {
  beforeEach(() => {
    stubEnv((name) => `dummy-${name}`);
    sdk.getToken.mockResolvedValue('dummy-token');
  });

  it('registers the worker and gets a token with the VAPID key, reusing one app', async () => {
    expect(isPushConfigured()).toBe(true);
    await expect(enablePush()).resolves.toBe('enabled');
    await expect(enablePush()).resolves.toBe('enabled');

    expect(register).toHaveBeenCalledWith(expect.stringMatching(/^\/firebase-messaging-sw\.js\?config=/));
    expect(sdk.initializeApp).toHaveBeenCalledTimes(1);
    expect(sdk.getApp).toHaveBeenCalledTimes(1);
    expect(sdk.getToken).toHaveBeenCalledWith('messaging', {
      vapidKey: 'dummy-NEXT_PUBLIC_FCM_VAPID_KEY',
      serviceWorkerRegistration: registration,
    });
    expect(registerDeviceToken).toHaveBeenCalledWith({ token: 'dummy-token', platform: 'web' });
    expect(window.localStorage.getItem(TOKEN_KEY)).toBe('dummy-token');
  });

  it('deletes the FCM token on disable', async () => {
    window.localStorage.setItem(TOKEN_KEY, 'dummy-token');

    await disablePush();

    expect(sdk.deleteToken).toHaveBeenCalledWith('messaging');
    expect(window.localStorage.getItem(TOKEN_KEY)).toBeNull();
  });

  it('forwards foreground messages and returns the unsubscribe function', async () => {
    const unsubscribe = vi.fn();
    const callback = vi.fn();
    sdk.onMessage.mockReturnValue(unsubscribe);
    window.localStorage.setItem(TOKEN_KEY, 'dummy-token');

    await expect(onForegroundMessage(callback)).resolves.toBe(unsubscribe);

    const [messaging, listener] = sdk.onMessage.mock.calls[0];
    listener({ data: { title: 'Hi' } });
    expect(messaging).toBe('messaging');
    expect(callback).toHaveBeenCalledWith({ data: { title: 'Hi' } });
  });
});
