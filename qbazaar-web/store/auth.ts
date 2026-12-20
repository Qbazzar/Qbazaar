/**
 * Auth store — Zustand.
 *
 * The access token lives in MEMORY ONLY (never in localStorage), so a hard
 * refresh forces a `/api/auth/refresh` round-trip using the HTTP-only cookie.
 * This is by design: it's the standard hardening against XSS token theft.
 */
import { create } from 'zustand';
import type { User } from '@/lib/api/types';
import { clearImpersonating, markImpersonating } from '@/lib/auth/impersonation';
import { useFailedMessagesStore } from './failed-messages';
import { clearFavoritesNonReactive } from './favorites';

export interface AvatarUrls {
  avatar_url: string | null;
  avatar_thumb_url?: string | null;
  avatar_medium_url?: string | null;
}

export interface AuthState {
  user: User | null;
  accessToken: string | null;
  // `true` while the bootstrap refresh is in flight on first paint.
  isLoading: boolean;
  // True once `useAuth` has attempted hydration at least once.
  isHydrated: boolean;
  // The session could not be restored because of a passing problem (busy API,
  // network); the refresh cookie is untouched, so this is not a sign-out.
  sessionUnavailable: boolean;
  /**
   * `impersonating` names the member a staff member is borrowing. Any other
   * sign-in ends that, so the banner never outlives its session.
   */
  setAuth: (params: { user: User; accessToken: string; impersonating?: string }) => void;
  setAccessToken: (accessToken: string | null) => void;
  setUser: (user: User | null) => void;
  /**
   * Patch only the avatar fields on the cached user. No-op when the user
   * has not been hydrated yet (avoids spawning a phantom user record).
   */
  setAvatarUrls: (urls: AvatarUrls) => void;
  /** Patch the cached phone flag so phone-gated actions react immediately. */
  setPhoneVerified: (phoneVerified: boolean) => void;
  setLoading: (isLoading: boolean) => void;
  setHydrated: (isHydrated: boolean) => void;
  setSessionUnavailable: (sessionUnavailable: boolean) => void;
  clearAuth: () => void;
}

// Bumped whenever the signed-in person changes (sign-in, sign-out). A refresh
// that started before the change reads it first and drops its result if it moved.
let authGeneration = 0;

export function getAuthGeneration(): number {
  return authGeneration;
}

export const useAuthStore = create<AuthState>((set) => ({
  user: null,
  accessToken: null,
  isLoading: false,
  isHydrated: false,
  sessionUnavailable: false,
  setAuth: ({ user, accessToken, impersonating }) => {
    authGeneration += 1;
    if (impersonating === undefined) clearImpersonating();
    else markImpersonating(impersonating);
    set({ user, accessToken, sessionUnavailable: false });
  },
  setAccessToken: (accessToken) => set({ accessToken }),
  setUser: (user) => set({ user }),
  setAvatarUrls: (urls) =>
    set((state) =>
      state.user
        ? {
            user: {
              ...state.user,
              avatar_url: urls.avatar_url,
              avatar_thumb_url: urls.avatar_thumb_url ?? null,
              avatar_medium_url: urls.avatar_medium_url ?? null,
            },
          }
        : state,
    ),
  setPhoneVerified: (phoneVerified) =>
    set((state) =>
      state.user && state.user.phone_verified !== phoneVerified
        ? { user: { ...state.user, phone_verified: phoneVerified } }
        : state,
    ),
  setLoading: (isLoading) => set({ isLoading }),
  setHydrated: (isHydrated) => set({ isHydrated }),
  setSessionUnavailable: (sessionUnavailable) => set({ sessionUnavailable }),
  clearAuth: () => {
    // Reset cross-cutting per-user caches so a future sign-in doesn't
    // surface the previous account's favorites.
    clearFavoritesNonReactive();
    // Unsent chat messages belong to the account that wrote them.
    useFailedMessagesStore.getState().clear();
    authGeneration += 1;
    clearImpersonating();
    set({ user: null, accessToken: null, isLoading: false, sessionUnavailable: false });
  },
}));

/**
 * Non-reactive accessor used by axios interceptors so they don't subscribe
 * to React's render cycle.
 */
export function getAccessToken(): string | null {
  return useAuthStore.getState().accessToken;
}

export function setAccessTokenNonReactive(token: string | null): void {
  useAuthStore.getState().setAccessToken(token);
}

export function setPhoneVerifiedNonReactive(phoneVerified: boolean): void {
  useAuthStore.getState().setPhoneVerified(phoneVerified);
}

export function clearAuthNonReactive(): void {
  useAuthStore.getState().clearAuth();
}
