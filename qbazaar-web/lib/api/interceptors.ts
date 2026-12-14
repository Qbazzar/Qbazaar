/**
 * Axios interceptors for the shared `api` instance, added before its first request.
 *
 * Request:  inject the in-memory `Authorization: Bearer <accessToken>` header.
 * Response: on a single 401, try to refresh once (`refresh()` is shared, so
 *           concurrent failing requests and the page-load bootstrap don't
 *           stampede the refresh endpoint), then retry the original request
 *           with the new token. A second 401 (or a refresh that finds no
 *           session) hard-clears the store and redirects to `/login`; a
 *           passing refresh problem only fails the request.
 *           A 403 AUTH_003 (phone not verified) sends the user to phone
 *           verification with a return path; the error still reaches the
 *           caller so it can stop its own flow.
 */
import type {
  AxiosError,
  AxiosInstance,
  AxiosResponse,
  InternalAxiosRequestConfig,
} from 'axios';
import { onApiInstance } from './client';
import { refresh } from './auth';
import {
  clearAuthNonReactive,
  getAccessToken,
  getAuthGeneration,
  setAccessTokenNonReactive,
  setPhoneVerifiedNonReactive,
} from '@/store/auth';
import {
  isPhoneNotVerifiedError,
  isPhoneVerificationPath,
  phoneVerificationHref,
} from '@/lib/auth/phone-gate';
import { currentLocationPath } from '@/lib/navigation/safe-return-to';
import { navigateClient } from '@/lib/navigation/client-navigator';

type RetriableConfig = InternalAxiosRequestConfig & {
  _retried?: boolean;
  _skipAuth?: boolean;
};

let installed = false;

// Endpoints that explicitly should NOT carry a bearer token / trigger refresh.
const AUTH_OPEN_PATHS = [
  '/api/v1/auth/login',
  '/api/v1/auth/register',
  '/api/v1/auth/refresh',
  '/api/v1/auth/forgot-password',
  '/api/v1/auth/reset-password',
  '/api/v1/auth/send-otp',
  '/api/v1/auth/verify-otp',
  '/api/v1/auth/resend-otp',
];

function isOpenAuthPath(url: string | undefined): boolean {
  if (!url) return false;
  return AUTH_OPEN_PATHS.some((p) => url.includes(p));
}

function redirectToLogin(): void {
  // Only redirect in the browser; on the server we just let the error bubble.
  if (typeof window === 'undefined') return;
  const target = window.location.pathname + window.location.search;
  if (!window.location.pathname.startsWith('/login')) {
    const encoded = encodeURIComponent(target);
    window.location.assign(`/login?from=${encoded}`);
  }
}

function redirectToPhoneVerification(): void {
  if (typeof window === 'undefined') return;
  // Concurrent gated requests must not stack several navigations.
  if (isPhoneVerificationPath(window.location.pathname)) return;
  navigateClient(phoneVerificationHref(currentLocationPath()));
}

export function installAuthInterceptors(): void {
  if (installed) return;
  installed = true;
  onApiInstance(addAuthInterceptors);
}

function addAuthInterceptors(api: AxiosInstance): void {
  api.interceptors.request.use((config: InternalAxiosRequestConfig) => {
    const cfg = config as RetriableConfig;
    if (cfg._skipAuth) return cfg;
    const token = getAccessToken();
    if (token && !isOpenAuthPath(cfg.url)) {
      cfg.headers = cfg.headers ?? {};
      cfg.headers.Authorization = `Bearer ${token}`;
    }
    return cfg;
  });

  api.interceptors.response.use(
    (response: AxiosResponse) => response,
    async (error: AxiosError) => {
      const original = error.config as RetriableConfig | undefined;
      const status = error.response?.status;

      if (status === 403 && isPhoneNotVerifiedError(error)) {
        // The cached user may be stale (e.g. verification revoked elsewhere).
        setPhoneVerifiedNonReactive(false);
        redirectToPhoneVerification();
        return Promise.reject(error);
      }

      // Only intercept genuine 401s on protected endpoints we haven't already retried.
      if (
        !original ||
        status !== 401 ||
        original._retried ||
        isOpenAuthPath(original.url)
      ) {
        return Promise.reject(error);
      }

      original._retried = true;
      // `refresh()` is shared with the page-load bootstrap, so overlapping
      // callers wait for one request instead of rotating the cookie twice.
      const generation = getAuthGeneration();
      const outcome = await refresh();

      // The person signed out, or in as someone else, while it ran: the
      // result is not theirs to use.
      if (getAuthGeneration() !== generation) {
        return Promise.reject(error);
      }

      if (outcome.status === 'unavailable') {
        // A passing problem is not a sign-out: keep the session, fail this call.
        return Promise.reject(error);
      }

      if (outcome.status === 'anonymous') {
        clearAuthNonReactive();
        redirectToLogin();
        return Promise.reject(error);
      }

      const newToken = outcome.token.access_token;
      setAccessTokenNonReactive(newToken);
      original.headers = original.headers ?? {};
      original.headers.Authorization = `Bearer ${newToken}`;
      return api.request(original);
    },
  );
}
