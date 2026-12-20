/**
 * Typed auth API client.
 *
 * Two flavours:
 *
 * - `register` / `login` / `logout` go through the shared `api` axios instance
 *   so they pick up the Bearer-token + 401-refresh interceptors.
 * - `refresh` goes through the LOCAL Next.js route handler (`/api/auth/refresh`)
 *   because the refresh token lives in an HTTP-only cookie and must not be
 *   touched by JavaScript. The route handler proxies to the Laravel backend.
 *
 * On a successful register/login the route handler is also called via
 * `persistRefreshToken` so the cookie is in place before the user lands on the
 * authenticated area.
 *
 * The calls to the local route handlers use fetch: the session bootstrap
 * refreshes on every page load, and axios then loads only once the page calls
 * the API itself (lib/api/client.ts).
 */
import { getAccessToken } from '@/store/auth';
import { api } from './client';
import { isAxiosError } from './is-axios-error';
import { isTerminalRefreshBody } from './refresh-errors';
import { withTurnstile } from './turnstile';
import type {
  AuthResponseData,
  AuthResponseEnvelope,
  ErrorEnvelope,
  ForgotPasswordRequest,
  LoginRequest,
  OtpSendRequest,
  OtpSendResponseData,
  OtpSendResponseEnvelope,
  OtpVerifyRequest,
  OtpVerifyResponseData,
  RegisterRequest,
  ResetPasswordRequest,
  SuccessEnvelope,
  Token,
  VerifyEmailQuery,
} from './types';

export type LoginPayload = LoginRequest;
export type RegisterPayload = RegisterRequest;

/**
 * Custom error so callers can map error codes to UX without parsing axios shape.
 * Validation `details` survives so React Hook Form can show per-field messages.
 */
export class ApiClientError extends Error {
  public readonly status: number;
  public readonly code: string;
  public readonly messageKey: string;
  public readonly details?: Record<string, string[]> | null;
  public readonly requestId?: string;

  constructor(params: {
    status: number;
    code: string;
    messageKey: string;
    message: string;
    details?: Record<string, string[]> | null;
    requestId?: string;
  }) {
    super(params.message);
    this.name = 'ApiClientError';
    this.status = params.status;
    this.code = params.code;
    this.messageKey = params.messageKey;
    this.details = params.details ?? null;
    this.requestId = params.requestId;
  }
}

function toApiClientError(err: unknown): ApiClientError {
  if (isAxiosError<ErrorEnvelope>(err) && err.response?.data?.error) {
    const e = err.response.data.error;
    return new ApiClientError({
      status: err.response.status,
      code: e.code,
      messageKey: e.message_key,
      message: e.message,
      details: e.details,
      requestId: e.request_id,
    });
  }
  if (err instanceof Error) {
    return new ApiClientError({
      status: 0,
      code: 'NETWORK_ERROR',
      messageKey: 'errors.network',
      message: err.message,
    });
  }
  return new ApiClientError({
    status: 0,
    code: 'UNKNOWN_ERROR',
    messageKey: 'errors.unknown',
    message: 'Unknown error',
  });
}

// Counts the sign-ins that have started, so a sign-out can tell that a new
// session began while it was waiting.
let signInMarker = 0;

/**
 * Hand the refresh token off to our Next.js route so it can set the HTTP-only
 * cookie. Best-effort: a failure here is logged but doesn't sink the flow,
 * because the in-memory tokens still work for the current session.
 * `remember: false` ("Remember me" left unticked) makes it a browser-session
 * cookie, so the sign-in ends when the browser closes.
 */
async function persistRefreshToken(refreshToken: string, remember = true): Promise<void> {
  // Marks the new session before its cookie is written, which is earlier
  // than the store is filled: a sign-out still waiting must not clear it.
  signInMarker += 1;
  // A refresh still running would set an older cookie after ours.
  if (refreshInFlight) await waitFor(refreshInFlight, LOGOUT_REFRESH_WAIT_MS);
  try {
    await fetch('/api/auth/session', {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: refreshToken, remember }),
    });
  } catch {
    // swallowed on purpose — see jsdoc
  }
}

async function clearRefreshTokenCookie(): Promise<void> {
  try {
    await fetch('/api/auth/session', { method: 'DELETE', credentials: 'include' });
  } catch {
    // best-effort
  }
}

export async function register(
  payload: RegisterPayload,
  turnstileToken?: string,
): Promise<AuthResponseEnvelope['data']> {
  try {
    const { data } = await api.post<AuthResponseEnvelope>(
      '/api/v1/auth/register',
      payload,
      withTurnstile(turnstileToken),
    );
    await persistRefreshToken(data.data.tokens.refresh_token);
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

export interface SignInOptions {
  /** "Remember me": keep the sign-in after the browser closes (the default). */
  remember?: boolean;
}

/**
 * The 202 of a sign-in held at the API's new-device check: a code went by
 * SMS to the account's phone, or by email when that is how it could be sent,
 * and `POST /auth/device/verify` finishes it.
 */
export type DeviceCodeChannel = 'sms' | 'email';

export interface DeviceChannelOption {
  channel: DeviceCodeChannel;
  /** Masked by the API. */
  destination: string;
}

export interface DeviceChallenge {
  challenge_token: string;
  /** Where the code went. */
  channel: DeviceCodeChannel;
  /** That destination, masked by the API. */
  sent_to: string;
  /** Every verified destination the code could go to, masked. */
  available_channels: DeviceChannelOption[];
  expires_in: number;
  can_resend_in: number;
}

export type LoginResult =
  | { status: 'signed_in'; data: AuthResponseData }
  | { status: 'device_check'; challenge: DeviceChallenge };

interface DeviceChallengeBody extends DeviceChallenge {
  device_verification_required: true;
}

/** The API wraps the challenge in its usual `{ success, data }` envelope. */
interface DeviceChallengeEnvelope {
  success: true;
  data: DeviceChallengeBody;
}

function isDeviceChallenge(body: AuthResponseEnvelope | DeviceChallengeEnvelope): body is DeviceChallengeEnvelope {
  return 'device_verification_required' in body.data;
}

function challengeOf(body: DeviceChallengeEnvelope): DeviceChallenge {
  const { challenge_token, channel, sent_to, available_channels, expires_in, can_resend_in } = body.data;
  return { challenge_token, channel, sent_to, available_channels, expires_in, can_resend_in };
}

/** A 200/201 session or the 202 new-device challenge, as the sign-in endpoints answer them. */
async function toLoginResult(
  response: { status: number; data: AuthResponseEnvelope | DeviceChallengeEnvelope },
  options: SignInOptions,
): Promise<LoginResult> {
  if (response.status === 202 && isDeviceChallenge(response.data)) {
    return { status: 'device_check', challenge: challengeOf(response.data) };
  }
  const data = (response.data as AuthResponseEnvelope).data;
  await persistRefreshToken(data.tokens.refresh_token, options.remember);
  return { status: 'signed_in', data };
}

export async function login(payload: LoginPayload, options: SignInOptions = {}): Promise<LoginResult> {
  try {
    return await toLoginResult(await api.post<AuthResponseEnvelope | DeviceChallengeEnvelope>('/api/v1/auth/login', payload), options);
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** Details a new person adds after their first social sign-in; `ticket` is the API's proof of the verified identity. */
export interface SocialSignUpDetails {
  ticket: string;
  full_name: string;
  phone: string;
  account_type: 'private' | 'business';
  accepted_terms: true;
  language?: 'ar' | 'en';
}

/** What the browser SDKs hand over (see lib/social), or the sign-up details that complete a first sign-in. */
export type SocialSignInBody =
  | { code: string }
  | { id_token: string; nonce: string; client?: 'web'; name?: string }
  | { access_token: string }
  | SocialSignUpDetails;

/**
 * Google / Apple / Facebook sign-in. A person the API does not know yet gets a
 * 422 AUTH_011 whose `details` carry the `ticket` for the completion call.
 */
export async function socialSignIn(
  provider: 'google' | 'apple' | 'facebook',
  body: SocialSignInBody,
  options: SignInOptions = {},
): Promise<LoginResult> {
  try {
    return await toLoginResult(
      await api.post<AuthResponseEnvelope | DeviceChallengeEnvelope>(`/api/v1/auth/social/${provider}`, body),
      options,
    );
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** Finishes a sign-in held at the new-device check with the SMS code. */
export async function verifyNewDevice(
  payload: { challenge_token: string; code: string },
  options: SignInOptions = {},
): Promise<AuthResponseData> {
  try {
    const { data } = await api.post<AuthResponseEnvelope>('/api/v1/auth/device/verify', payload);
    await persistRefreshToken(data.data.tokens.refresh_token, options.remember);
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Sends a fresh code for a challenge that is still open; the token stays the
 * same. `channel` moves it to the other verified destination.
 */
export async function resendDeviceCode(challengeToken: string, channel?: DeviceCodeChannel): Promise<DeviceChallenge> {
  try {
    const { data } = await api.post<DeviceChallengeEnvelope>('/api/v1/auth/device/resend', {
      challenge_token: challengeToken,
      ...(channel ? { channel } : {}),
    });
    return challengeOf(data);
  } catch (err) {
    throw toApiClientError(err);
  }
}

/** How long sign-out waits for a refresh that is still running. */
const LOGOUT_REFRESH_WAIT_MS = 3000;

async function endSession(accessToken: string | null): Promise<void> {
  if (!accessToken) return;
  try {
    // `_retried` keeps a failing call from starting a refresh of its own.
    await api.post('/api/v1/auth/logout', undefined, {
      headers: { Authorization: `Bearer ${accessToken}` },
      _skipAuth: true,
      _retried: true,
    } as object);
  } catch (err) {
    // Even if the backend call fails, we still want to clear our local cookie.
    // We only swallow expected auth errors; surface anything else.
    if (!isAxiosError(err) || ![401, 204].includes(err.response?.status ?? 0)) {
      throw toApiClientError(err);
    }
  }
}

function waitFor<T>(pending: Promise<T>, ms: number): Promise<T | null> {
  let timer: ReturnType<typeof setTimeout> | undefined;
  const timeout = new Promise<null>((resolve) => {
    timer = setTimeout(() => resolve(null), ms);
  });
  return Promise.race([pending, timeout]).finally(() => clearTimeout(timer));
}

/**
 * A refresh that lands after sign-out brings a new session and a new cookie.
 * End that session with its own token (the one we hold died with the
 * rotation) and clear the cookie again, unless someone signed in meanwhile.
 */
function endLateRefresh(pending: Promise<RefreshOutcome>, marker: number): void {
  void pending.then(async (outcome) => {
    if (outcome.status === 'ok') await endSession(outcome.token.access_token).catch(() => undefined);
    await clearCookieIfStillSignedOut(marker);
  });
}

/** Only while nobody signed in since the sign-out began: the cookie would be theirs. */
async function clearCookieIfStillSignedOut(marker: number): Promise<void> {
  if (signInMarker === marker && !getAccessToken()) await clearRefreshTokenCookie();
}

/**
 * Ends the session. The caller clears the local state first, so the person
 * sees the sign-out at once; this then waits at most a few seconds for a
 * refresh still running, since a finished rotation has already replaced the
 * access token the caller holds.
 */
/** Trades the one-time code from the admin panel for the borrowed session's token. */
export async function exchangeImpersonationCode(code: string): Promise<string> {
  try {
    const { data } = await api.post<{ data: { access_token: string } }>(
      '/api/v1/auth/impersonation/exchange',
      { code },
    );
    return data.data.access_token;
  } catch (err) {
    throw toApiClientError(err);
  }
}

export async function logout(accessToken: string | null = getAccessToken()): Promise<void> {
  const marker = signInMarker;
  const pending = refreshInFlight;
  // At once, before any waiting: the cookie must not outlive the tap.
  await clearRefreshTokenCookie();
  let landed: RefreshOutcome | null = null;
  try {
    landed = pending ? await waitFor(pending, LOGOUT_REFRESH_WAIT_MS) : null;
    await endSession(landed?.status === 'ok' ? landed.token.access_token : accessToken);
  } finally {
    // A refresh that landed meanwhile may have set a new cookie.
    if (landed) await clearCookieIfStillSignedOut(marker);
    else if (pending) endLateRefresh(pending, marker);
  }
}

/**
 * What a refresh found out. `anonymous` is a definite "no session" (no cookie,
 * or the API refused it); `unavailable` is a passing problem (busy API, 5xx,
 * network) where the cookie is most likely still good, so nobody should be
 * signed out because of it.
 */
export type RefreshOutcome =
  | { status: 'ok'; token: Token }
  | { status: 'anonymous' }
  | { status: 'unavailable' };

/** Waits before the second and third try of a refresh that hit a passing problem. */
export const REFRESH_RETRY_DELAYS_MS = [400, 1200] as const;

interface Attempt {
  outcome: RefreshOutcome;
  /** False for answers a quick retry cannot improve (a per-minute limit). */
  retry: boolean;
}

// Longer than the route's own limit on its call to the API.
const REFRESH_TIMEOUT_MS = 10_000;

async function requestRefresh(): Promise<Attempt> {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), REFRESH_TIMEOUT_MS);
  try {
    const res = await fetch('/api/auth/refresh', {
      method: 'POST',
      credentials: 'include',
      headers: { Accept: 'application/json' },
      signal: controller.signal,
    });
    // 204: anonymous visitor, no refresh cookie.
    if (res.status === 204) return { outcome: { status: 'anonymous' }, retry: false };
    if (res.ok) {
      const body = (await res.json()) as Partial<SuccessEnvelope<{ token: Token }>> | null;
      return body?.data?.token
        ? { outcome: { status: 'ok', token: body.data.token }, retry: false }
        : { outcome: { status: 'unavailable' }, retry: true };
    }
    // The 429 limit is per minute: retrying after a second would only be refused again.
    if (res.status === 429) return { outcome: { status: 'unavailable' }, retry: false };
    // Only a definite answer from the API ends the session: a 401, or one of its
    // terminal auth codes (e.g. a suspended account). A 403/404 page from the edge
    // or a deploy says nothing about the session, so it must not sign anyone out.
    if (res.status === 401 || isTerminalRefreshBody(await res.json().catch(() => null))) {
      return { outcome: { status: 'anonymous' }, retry: false };
    }
    return { outcome: { status: 'unavailable' }, retry: true };
  } catch {
    // Includes a request given up on: a passing problem, tried again.
    return { outcome: { status: 'unavailable' }, retry: true };
  } finally {
    clearTimeout(timer);
  }
}

async function refreshWithRetry(): Promise<RefreshOutcome> {
  let attempt = await requestRefresh();
  for (const delay of REFRESH_RETRY_DELAYS_MS) {
    if (!attempt.retry) break;
    await new Promise((resolve) => setTimeout(resolve, delay));
    attempt = await requestRefresh();
  }
  return attempt.outcome;
}

let refreshInFlight: Promise<RefreshOutcome> | null = null;

/**
 * Hits the LOCAL route handler — it's the only thing that knows the
 * HTTP-only refresh-token cookie.
 *
 * Every caller (page-load bootstrap, the 401 interceptor) shares one request
 * in flight: each refresh rotates the cookie, so two at once would race each
 * other. The new refresh token never leaves the server.
 */
export function refresh(): Promise<RefreshOutcome> {
  refreshInFlight ??= refreshWithRetry().finally(() => {
    refreshInFlight = null;
  });
  return refreshInFlight;
}

// ── OTP ─────────────────────────────────────────────────────────────────────

/**
 * Request a fresh 6-digit OTP for the given Qatar phone.
 * The backend returns the cooldown window so the UI can disable resend.
 */
export async function sendOtp(
  payload: OtpSendRequest,
  turnstileToken?: string,
): Promise<OtpSendResponseData> {
  try {
    const { data } = await api.post<OtpSendResponseEnvelope>(
      '/api/v1/auth/send-otp',
      payload,
      withTurnstile(turnstileToken),
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Verify a 6-digit OTP. On success the phone is marked verified server-side.
 * Throws `ApiClientError` with `AUTH_004` (expired) or `AUTH_005` (invalid) on
 * the unhappy paths.
 */
export async function verifyOtp(
  payload: OtpVerifyRequest,
): Promise<OtpVerifyResponseData> {
  try {
    const { data } = await api.post<SuccessEnvelope<OtpVerifyResponseData>>(
      '/api/v1/auth/verify-otp',
      payload,
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Same shape as `sendOtp` but hits the dedicated resend endpoint so the
 * backend can apply a stricter rate limit.
 */
export async function resendOtp(
  payload: OtpSendRequest,
  turnstileToken?: string,
): Promise<OtpSendResponseData> {
  try {
    const { data } = await api.post<OtpSendResponseEnvelope>(
      '/api/v1/auth/resend-otp',
      payload,
      withTurnstile(turnstileToken),
    );
    return data.data;
  } catch (err) {
    throw toApiClientError(err);
  }
}

// ── Password reset ──────────────────────────────────────────────────────────

/**
 * Trigger the password-reset email. The contract guarantees a generic 202
 * regardless of whether the email exists (anti-enumeration).
 */
export async function forgotPassword(
  payload: ForgotPasswordRequest,
  turnstileToken?: string,
): Promise<void> {
  try {
    await api.post('/api/v1/auth/forgot-password', payload, withTurnstile(turnstileToken));
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Consume the reset token (delivered in the email link) and set a new
 * password. Validation errors arrive as 422 with per-field details.
 */
export async function resetPassword(
  payload: ResetPasswordRequest,
): Promise<void> {
  try {
    await api.post('/api/v1/auth/reset-password', payload);
  } catch (err) {
    throw toApiClientError(err);
  }
}

// ── Email verification ──────────────────────────────────────────────────────

/**
 * Re-send the email-verification link to the currently authenticated user.
 * Requires the Bearer header, which the axios interceptor adds automatically.
 */
export async function sendEmailVerification(): Promise<void> {
  try {
    await api.post('/api/v1/auth/send-email-verification');
  } catch (err) {
    throw toApiClientError(err);
  }
}

/**
 * Confirm an email address via the signed link from the verification mail.
 *
 * The Laravel "signed URL" pattern carries the cryptographic `signature` and
 * `expires` outside the path, so we forward them as query params and let the
 * backend re-validate the signature.
 */
export async function verifyEmail(
  id: string,
  hash: string,
  query: VerifyEmailQuery = {},
): Promise<void> {
  try {
    await api.get(`/api/v1/auth/verify-email/${id}/${hash}`, {
      params: query,
    });
  } catch (err) {
    throw toApiClientError(err);
  }
}
