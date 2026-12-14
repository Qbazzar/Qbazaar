'use client';

import { useCallback, useEffect, useRef } from 'react';
import { toast } from '@/lib/toast';
import { t } from '@/lib/i18n/messages';
import { currentLocationPath } from '@/lib/navigation/safe-return-to';
import { isSessionKnown, isSignedInNow, onSessionSettled } from '@/lib/auth/session-ready';

export type SessionAction = (isMember: boolean) => void;

/**
 * Runs a press once the session is known, so a member who is quick is not
 * treated as a guest. Known already: runs at once. Otherwise it waits, and
 * then runs once, unless the control is gone or the page changed. If the
 * session still is not restored after the wait, the person is told.
 * A second press while it waits is ignored.
 */
export function useSessionGate(): (action: SessionAction) => void {
  const cancelWait = useRef<(() => void) | null>(null);

  useEffect(() => () => cancelWait.current?.(), []);

  return useCallback((action) => {
    if (isSessionKnown()) {
      action(isSignedInNow());
      return;
    }
    if (cancelWait.current) return;
    const pressedOn = currentLocationPath();
    cancelWait.current = onSessionSettled((known) => {
      cancelWait.current = null;
      if (currentLocationPath() !== pressedOn) return;
      if (known) action(isSignedInNow());
      else toast.error(t('session.unavailable'));
    });
  }, []);
}
