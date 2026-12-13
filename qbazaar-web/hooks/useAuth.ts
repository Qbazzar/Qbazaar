'use client';

/**
 * useAuth — surface the Zustand auth state to React components.
 *
 * Wave 1 keeps this intentionally thin: the actual hydration (calling
 * `/api/auth/refresh` on first paint, then `/api/v1/auth/me` to fetch the user)
 * lands in Wave 2 together with the `me` endpoint. For now this hook exposes
 * the in-memory store + a `logout()` helper.
 */
import { useCallback } from 'react';
import { getAccessToken, useAuthStore } from '@/store/auth';
import { logout as apiLogout } from '@/lib/api/auth';
import { disconnectEcho } from '@/lib/echo/client';
import { disablePush } from '@/lib/push/fcm';

export function useAuth() {
  const user = useAuthStore((s) => s.user);
  const accessToken = useAuthStore((s) => s.accessToken);
  const isLoading = useAuthStore((s) => s.isLoading);
  const isHydrated = useAuthStore((s) => s.isHydrated);
  const setAuth = useAuthStore((s) => s.setAuth);
  const clearAuth = useAuthStore((s) => s.clearAuth);

  const logout = useCallback(async () => {
    const token = getAccessToken();
    // The person sees the sign-out at once; the calls below carry the token
    // the session had, and the push unregister no longer holds sign-out back.
    void disablePush(token);
    // Tear down the WebSocket so a future sign-in instantiates a fresh
    // Echo client with the next user's auth context.
    disconnectEcho();
    clearAuth();
    await apiLogout(token);
  }, [clearAuth]);

  return {
    user,
    accessToken,
    isAuthenticated: Boolean(user && accessToken),
    isLoading,
    isHydrated,
    setAuth,
    clearAuth,
    logout,
  };
}
