import { afterEach, describe, expect, it, vi } from 'vitest';

import { api } from '@/lib/api/client';
import { login, resendDeviceCode, verifyNewDevice } from '@/lib/api/auth';

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

/** Stubs the local session route the refresh token is handed to. */
function stubSessionRoute() {
  const fetchMock = vi.fn((_url: string, _init?: RequestInit) => Promise.resolve(new Response(null, { status: 204 })));
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}

function expectStored(fetchMock: ReturnType<typeof stubSessionRoute>, body: { refresh_token: string; remember: boolean }) {
  expect(fetchMock).toHaveBeenCalledTimes(1);
  const [url, init] = fetchMock.mock.calls[0];
  expect(url).toBe('/api/auth/session');
  expect(init?.method).toBe('POST');
  expect(JSON.parse(String(init?.body))).toEqual(body);
}

const signedIn = {
  success: true,
  data: {
    user: { id: 'u1' },
    tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
  },
};

describe('login()', () => {
  it('stores the refresh token for the browser session unless remembered', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({ status: 200, data: signedIn });
    const persist = stubSessionRoute();

    const result = await login({ identifier: 'a@b.qa', password: 'x' }, { remember: false });

    expect(result).toEqual({ status: 'signed_in', data: signedIn.data });
    expectStored(persist, { refresh_token: 'RT', remember: false });
  });

  it('remembers the sign-in by default', async () => {
    vi.spyOn(api, 'post').mockResolvedValue({ status: 200, data: signedIn });
    const persist = stubSessionRoute();

    await login({ identifier: 'a@b.qa', password: 'x' });

    expectStored(persist, { refresh_token: 'RT', remember: true });
  });

  it('returns the new-device challenge of a 202 without storing anything', async () => {
    const challenge = { challenge_token: 'c'.repeat(64), channel: 'sms', sent_to: '+974*****345', available_channels: [{ channel: 'sms', destination: '+974*****345' }, { channel: 'email', destination: 'o***@example.qa' }], expires_in: 600, can_resend_in: 60 };
    vi.spyOn(api, 'post').mockResolvedValue({
      status: 202,
      data: { success: true, data: { device_verification_required: true, ...challenge } },
    });
    const persist = stubSessionRoute();

    expect(await login({ identifier: 'a@b.qa', password: 'x' })).toEqual({ status: 'device_check', challenge });
    expect(persist).not.toHaveBeenCalled();
  });
});

describe('verifyNewDevice()', () => {
  it('finishes the held sign-in and stores the token with the remember choice', async () => {
    const post = vi.spyOn(api, 'post').mockResolvedValue({ status: 200, data: signedIn });
    const persist = stubSessionRoute();

    const data = await verifyNewDevice({ challenge_token: 'tok', code: '123456' }, { remember: false });

    expect(data).toEqual(signedIn.data);
    expect(post).toHaveBeenCalledWith('/api/v1/auth/device/verify', { challenge_token: 'tok', code: '123456' });
    expectStored(persist, { refresh_token: 'RT', remember: false });
  });
});

describe('resendDeviceCode()', () => {
  it('asks for a fresh code on the same challenge and returns the new timings', async () => {
    const challenge = { challenge_token: 'c'.repeat(64), channel: 'sms', sent_to: '+974*****345', available_channels: [{ channel: 'sms', destination: '+974*****345' }, { channel: 'email', destination: 'o***@example.qa' }], expires_in: 600, can_resend_in: 60 };
    const post = vi.spyOn(api, 'post').mockResolvedValue({
      status: 202,
      data: { success: true, data: { device_verification_required: true, ...challenge } },
    });

    expect(await resendDeviceCode(challenge.challenge_token)).toEqual(challenge);
    expect(post).toHaveBeenCalledWith('/api/v1/auth/device/resend', { challenge_token: challenge.challenge_token });
  });

  it('asks for the other channel when told to', async () => {
    const challenge = {
      challenge_token: 'c'.repeat(64),
      channel: 'email',
      sent_to: 'o***@example.qa',
      available_channels: [{ channel: 'sms', destination: '+974*****345' }, { channel: 'email', destination: 'o***@example.qa' }],
      expires_in: 600,
      can_resend_in: 60,
    };
    const post = vi.spyOn(api, 'post').mockResolvedValue({
      status: 202,
      data: { success: true, data: { device_verification_required: true, ...challenge } },
    });

    expect(await resendDeviceCode(challenge.challenge_token, 'email')).toEqual(challenge);
    expect(post).toHaveBeenCalledWith('/api/v1/auth/device/resend', { challenge_token: challenge.challenge_token, channel: 'email' });
  });
});
