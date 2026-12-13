'use client';

/**
 * Session bootstrap — side-effect-only component.
 *
 * The access token lives in memory only (see `store/auth.ts`), so on every
 * fresh load / hard refresh we must exchange the HTTP-only refresh cookie for
 * a new access token, then load the user identity. Until this completes the
 * store stays `isHydrated: false` so the header can hold off rendering the
 * signed-out CTA prematurely.
 *
 * Runs exactly once on mount. The `ran` ref guards against React Strict Mode's
 * double-invoke of effects in development.
 */
import { useEffect, useRef } from 'react';
import { installAuthInterceptors } from '@/lib/api/interceptors';
import { refresh } from '@/lib/api/auth';
import { getAccountProfile } from '@/lib/api/account';
import { setAccessTokenNonReactive, useAuthStore } from '@/store/auth';

// A passing problem leaves the cookie alone, so the restore is tried again.
const RESTORE_RETRY_MS = 15_000;
const RESTORE_MAX_RETRIES = 4;

export function AuthBootstrap() {
  const ran = useRef(false);

  useEffect(() => {
    if (ran.current) return;
    ran.current = true;

    const { setAuth, setHydrated, setLoading, setSessionUnavailable, clearAuth } =
      useAuthStore.getState();

    // Idempotent — guarded internally — but ensures the bearer/refresh
    // interceptors exist before the authenticated profile call below.
    installAuthInterceptors();

    let retries = 0;
    let timer: ReturnType<typeof setTimeout> | undefined;

    // Resolves true when the restore should be tried again later.
    async function restore(): Promise<boolean> {
      try {
        const outcome = await refresh();
        if (outcome.status === 'unavailable') {
          setSessionUnavailable(true);
          return true;
        }
        setSessionUnavailable(false);
        if (outcome.status === 'anonymous') {
          clearAuth();
          return false;
        }

        const accessToken = outcome.token.access_token;
        setAccessTokenNonReactive(accessToken);
        // `AccountProfile` extends `User`, so it satisfies the store shape.
        const user = await getAccountProfile();
        setAuth({ user, accessToken });
        return false;
      } catch {
        // An anonymous visitor is valid — never redirect from the bootstrap.
        // The cookie was fine, so the profile call is tried again later.
        clearAuth();
        setSessionUnavailable(true);
        return true;
      }
    }

    async function run(): Promise<void> {
      setLoading(true);
      const again = await restore();
      setHydrated(true);
      setLoading(false);
      if (again && retries++ < RESTORE_MAX_RETRIES) {
        timer = setTimeout(() => void run(), RESTORE_RETRY_MS);
      }
    }

    void run();
    return () => clearTimeout(timer);
  }, []);

  return null;
}
