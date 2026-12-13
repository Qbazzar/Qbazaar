import { AxiosError, AxiosHeaders, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import type { User } from '@/lib/api/types';
import { refresh } from './auth';
import { loadApiInstance } from './client';
import { installAuthInterceptors } from './interceptors';
import { registerClientNavigator } from '@/lib/navigation/client-navigator';
import { useAuthStore } from '@/store/auth';

type RejectedHandler = (error: AxiosError) => Promise<unknown>;

let onResponseError: RejectedHandler;
let apiInstance: Awaited<ReturnType<typeof loadApiInstance>>;

function apiError(status: number, code: string): AxiosError {
  const config = { headers: new AxiosHeaders(), url: '/api/v1/conversations' } as InternalAxiosRequestConfig;
  const response = {
    status,
    statusText: '',
    headers: {},
    config,
    data: { success: false, error: { code, message_key: '', message: '', details: null } },
  } as AxiosResponse;
  return new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, null, response);
}

beforeAll(async () => {
  installAuthInterceptors();
  const api = await loadApiInstance();
  apiInstance = api;
  const handlers = (
    api.interceptors.response as unknown as { handlers: { rejected: RejectedHandler }[] }
  ).handlers;
  onResponseError = handlers[handlers.length - 1].rejected;
});

describe('phone verification interceptor', () => {
  const push = vi.fn();
  let unregister: () => void;

  beforeEach(() => {
    window.history.replaceState(null, '', '/ads/42?tab=info');
    useAuthStore.setState({
      user: { id: 'u1', phone_verified: true } as User,
      accessToken: 'AT',
      isHydrated: true,
    });
    unregister = registerClientNavigator(push);
  });

  afterEach(() => {
    unregister();
    push.mockReset();
  });

  it('sends AUTH_003 to phone verification with the current path and marks the user unverified', async () => {
    const error = apiError(403, 'AUTH_003');

    await expect(onResponseError(error)).rejects.toBe(error);

    expect(push).toHaveBeenCalledWith(
      `/account/verification?continue=${encodeURIComponent('/ads/42?tab=info')}`,
    );
    expect(useAuthStore.getState().user?.phone_verified).toBe(false);
  });

  it('does not navigate again while already on the verification flow', async () => {
    window.history.replaceState(null, '', '/account/verification?continue=%2Fpost-ad');

    await expect(onResponseError(apiError(403, 'AUTH_003'))).rejects.toBeDefined();

    expect(push).not.toHaveBeenCalled();
  });

  it('leaves other 403 errors to the caller', async () => {
    const error = apiError(403, 'AUTH_002');

    await expect(onResponseError(error)).rejects.toBe(error);

    expect(push).not.toHaveBeenCalled();
    expect(useAuthStore.getState().user?.phone_verified).toBe(true);
  });
});

describe('401 refresh', () => {
  const token = { access_token: 'AT2', token_type: 'Bearer', expires_in: 900 };

  function stubFetch(...answers: Response[]) {
    const fetchMock = vi.fn<typeof fetch>();
    answers.forEach((answer) => fetchMock.mockResolvedValueOnce(answer));
    vi.stubGlobal('fetch', fetchMock);
    return fetchMock;
  }

  beforeEach(() => {
    window.history.replaceState(null, '', '/login');
    useAuthStore.setState({ user: { id: 'u1' } as User, accessToken: 'AT', isHydrated: true });
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('shares the refresh the page-load bootstrap already has in flight', async () => {
    const fetchMock = stubFetch(Response.json({ success: true, data: { token } }));
    const retry = vi.spyOn(apiInstance, 'request').mockResolvedValue({ status: 200 } as AxiosResponse);

    const bootstrap = refresh();
    const intercepted = onResponseError(apiError(401, 'AUTH_009'));
    await Promise.all([bootstrap, intercepted]);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(retry).toHaveBeenCalledTimes(1);
    expect(useAuthStore.getState().accessToken).toBe('AT2');
  });

  it('keeps the person signed in through a 503 and then a 200', async () => {
    vi.useFakeTimers();
    const fetchMock = stubFetch(
      new Response(null, { status: 503 }),
      Response.json({ success: true, data: { token } }),
    );
    vi.spyOn(apiInstance, 'request').mockResolvedValue({ status: 200 } as AxiosResponse);

    const handled = onResponseError(apiError(401, 'AUTH_009'));
    await vi.runAllTimersAsync();
    await handled;

    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(useAuthStore.getState().user?.id).toBe('u1');
    expect(useAuthStore.getState().accessToken).toBe('AT2');
  });

  it('does not sign out when the refresh stays unavailable', async () => {
    vi.useFakeTimers();
    stubFetch(new Response(null, { status: 503 }), new Response(null, { status: 429 }), new Response(null, { status: 503 }));
    const error = apiError(401, 'AUTH_009');

    const handled = expect(onResponseError(error)).rejects.toBe(error);
    await vi.runAllTimersAsync();
    await handled;

    expect(useAuthStore.getState().user?.id).toBe('u1');
  });

  it('still signs out when the API says there is no session', async () => {
    const fetchMock = stubFetch(Response.json({ success: false }, { status: 401 }));
    const error = apiError(401, 'AUTH_009');

    await expect(onResponseError(error)).rejects.toBe(error);

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(useAuthStore.getState().user).toBeNull();
  });

  it('drops the result of a refresh that finishes after the person signed out', async () => {
    let finish: (r: Response) => void = () => undefined;
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>((resolve) => (finish = resolve))));
    const retry = vi.spyOn(apiInstance, 'request');
    const error = apiError(401, 'AUTH_009');

    const handled = expect(onResponseError(error)).rejects.toBe(error);
    useAuthStore.getState().clearAuth();
    finish(Response.json({ success: true, data: { token } }));
    await handled;

    expect(retry).not.toHaveBeenCalled();
    expect(useAuthStore.getState().accessToken).toBeNull();
  });

  it('drops the result of a refresh that finishes after another person signed in', async () => {
    let finish: (r: Response) => void = () => undefined;
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>((resolve) => (finish = resolve))));
    const retry = vi.spyOn(apiInstance, 'request');
    const error = apiError(401, 'AUTH_009');

    const handled = expect(onResponseError(error)).rejects.toBe(error);
    useAuthStore.getState().setAuth({ user: { id: 'u2' } as User, accessToken: 'BT' });
    finish(Response.json({ success: true, data: { token } }));
    await handled;

    expect(retry).not.toHaveBeenCalled();
    expect(useAuthStore.getState().accessToken).toBe('BT');
  });
});
