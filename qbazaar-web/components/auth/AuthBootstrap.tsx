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
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { installAuthInterceptors } from '@/lib/api/interceptors';
import { refresh } from '@/lib/api/auth';
import { getAccountProfile } from '@/lib/api/account';
import { t } from '@/lib/i18n/messages';
import { getAuthGeneration, setAccessTokenNonReactive, useAuthStore } from '@/store/auth';

// A passing problem leaves the cookie alone, so the restore is tried again.
const RESTORE_RETRY_MS = 15_000;
const RESTORE_MAX_RETRIES = 4;

/** A busy API, a network drop or a 429; anything else will not fix itself. */
function isTemporaryFailure(err: unknown): boolean {
  const status = (err as { status?: unknown } | null)?.status;
  return typeof status === 'number' && (status === 0 || status === 429 || status >= 500);
}

export function AuthBootstrap() {
  const ran = useRef(false);
  const tryAgain = useRef<() => void>(() => undefined);
  const [gaveUp, setGaveUp] = useState(false);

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
    // Set once a refresh worked but the profile call did not, so a retry asks
    // for the profile only and does not rotate the cookie again.
    let pendingToken: string | null = null;

    // Resolves true when the restore should be tried again later.
    async function restore(): Promise<boolean> {
      const generation = getAuthGeneration();
      try {
        let accessToken = pendingToken;
        if (!accessToken) {
          const outcome = await refresh();
          // Signed out, or in as someone else, while it ran: not ours to apply.
          if (getAuthGeneration() !== generation) return false;
          if (outcome.status === 'unavailable') {
            setSessionUnavailable(true);
            return true;
          }
          if (outcome.status === 'anonymous') {
            clearAuth();
            return false;
          }
          accessToken = outcome.token.access_token;
          setAccessTokenNonReactive(accessToken);
        }

        // `AccountProfile` extends `User`, so it satisfies the store shape.
        const user = await getAccountProfile();
        if (getAuthGeneration() !== generation) return false;
        pendingToken = null;
        setAuth({ user, accessToken });
        return false;
      } catch (err) {
        if (getAuthGeneration() !== generation) {
          pendingToken = null;
          return false;
        }
        if (isTemporaryFailure(err)) {
          pendingToken = useAuthStore.getState().accessToken;
          setSessionUnavailable(true);
          return true;
        }
        // An anonymous visitor is valid — never redirect from the bootstrap.
        pendingToken = null;
        clearAuth();
        return false;
      }
    }

    async function run(): Promise<void> {
      setLoading(true);
      const again = await restore();
      setHydrated(true);
      setLoading(false);
      if (!again) return;
      if (retries++ < RESTORE_MAX_RETRIES) {
        timer = setTimeout(() => void run(), RESTORE_RETRY_MS);
      } else {
        setGaveUp(true);
      }
    }

    tryAgain.current = () => {
      retries = 0;
      setGaveUp(false);
      void run();
    };

    void run();
    return () => clearTimeout(timer);
  }, []);

  // In the page flow at the top, not fixed: nothing at the bottom (the
  // impersonation bar, chat composer, sticky action bars) is covered.
  if (!gaveUp) return null;

  return (
    <div
      role="alert"
      className="flex items-center justify-center gap-3 bg-qb-ink px-4 py-2.5 font-qb text-qb-caption text-qb-surface"
    >
      <span>{t('session.unavailable', 'تعذّر استعادة جلستك الآن. حاول مرة أخرى.')}</span>
      {/* The brand focus colour is too dark on the ink bar. */}
      <Button
        variant="outline"
        size="sm"
        onClick={() => tryAgain.current()}
        className="h-8 rounded-qb-pill px-3 text-qb-label focus-visible:outline-qb-surface"
      >
        {t('session.retry', 'حاول مجددًا')}
      </Button>
    </div>
  );
}
