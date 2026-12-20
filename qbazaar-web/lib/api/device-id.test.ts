import type { InternalAxiosRequestConfig } from 'axios';
import { AxiosHeaders } from 'axios';
import { beforeEach, describe, expect, it } from 'vitest';

import { DEVICE_COOKIE_NAME, DEVICE_ID_PATTERN, addDeviceId, getDeviceId } from './device-id';

function configFor(url: string): InternalAxiosRequestConfig {
  return { url, headers: new AxiosHeaders() } as InternalAxiosRequestConfig;
}

function clearCookie() {
  document.cookie = `${DEVICE_COOKIE_NAME}=; Max-Age=0; Path=/`;
}

beforeEach(clearCookie);

describe('getDeviceId()', () => {
  it('makes an id the API accepts and keeps it across calls', () => {
    const first = getDeviceId();

    expect(first).toMatch(DEVICE_ID_PATTERN);
    expect(getDeviceId()).toBe(first);
    expect(document.cookie).toContain(`${DEVICE_COOKIE_NAME}=${first}`);
  });

  it('replaces a cookie that is not shaped like an id', () => {
    document.cookie = `${DEVICE_COOKIE_NAME}=short; Path=/`;

    expect(getDeviceId()).toMatch(DEVICE_ID_PATTERN);
  });
});

describe('addDeviceId()', () => {
  it('sends the id with the sign-in calls', () => {
    const config = addDeviceId(configFor('/api/v1/auth/login'));

    expect(config.headers.get('X-Device-Id')).toBe(getDeviceId());
  });

  it('leaves every other call alone', () => {
    const config = addDeviceId(configFor('/api/v1/ads'));

    expect(config.headers.get('X-Device-Id')).toBeFalsy();
    // An emptied cookie may linger in the jar; what matters is that no id was made.
    expect(document.cookie).not.toMatch(new RegExp(`${DEVICE_COOKIE_NAME}=[^;]`));
  });
});
