'use client';

import { useCallback, useState } from 'react';

import { ApiClientError, socialSignIn } from '@/lib/api/auth';
import { AuthErrorCode } from '@/lib/api/types';
import { t, translateMaybeKey } from '@/lib/i18n/messages';
import { SOCIAL_FLOWS, SocialCancelledError, SocialPopupBlockedError, type SocialCredential } from '@/lib/social';
import type { SocialProviderId } from '@/lib/social-sign-in';
import { toast } from '@/lib/toast';

import type { PendingDeviceCheck } from './DeviceVerificationStep';
import type { SocialSignUpPending } from './SocialCompletionStep';
import { useSocialSignInConfig } from './SocialSignInProvider';
import { useCompleteSignIn } from './useCompleteSignIn';

interface Handlers {
  onDeviceCheck: (pending: PendingDeviceCheck) => void;
  onSignUp: (pending: SocialSignUpPending) => void;
}

/** A string the API put in `error.details`, which is an object of strings here rather than lists. */
function detailOf(err: ApiClientError, key: string): string {
  const value: unknown = (err.details as Record<string, unknown> | null)?.[key];
  const text = Array.isArray(value) ? value[0] : value;
  return typeof text === 'string' ? text : '';
}

function bodyOf(credential: SocialCredential) {
  const { provider: _provider, ...body } = credential;
  return body;
}

/**
 * Starts the provider's popup and finishes the sign-in with the API.
 *
 * Intent (`prepare`) loads the provider's SDK, so a click finds it ready and
 * opens the popup synchronously, which keeps it a user-initiated window. A
 * click that comes first loads the SDK and then opens the popup; browsers
 * allow that for a few seconds after a click, and one that does not reports
 * a blocked popup and the next click works.
 */
export function useSocialSignIn({ onDeviceCheck, onSignUp }: Handlers) {
  const { ids } = useSocialSignInConfig();
  const completeSignIn = useCompleteSignIn();
  const [busy, setBusy] = useState<SocialProviderId | null>(null);

  const prepare = useCallback(
    (id: SocialProviderId) => {
      const clientId = ids[id];
      if (clientId) SOCIAL_FLOWS[id].load(clientId).catch(() => undefined);
    },
    [ids],
  );

  const finish = async (id: SocialProviderId, name: string, credential: SocialCredential) => {
    try {
      const result = await socialSignIn(id, bodyOf(credential));
      if (result.status === 'device_check') onDeviceCheck({ challenge: result.challenge, credentials: null, remember: true });
      else completeSignIn(result.data);
    } catch (err) {
      if (err instanceof ApiClientError && err.code === AuthErrorCode.RegistrationRequired && detailOf(err, 'ticket')) {
        onSignUp({
          provider: id,
          providerName: name,
          ticket: detailOf(err, 'ticket'),
          email: detailOf(err, 'email'),
          fullName: detailOf(err, 'full_name'),
        });
        return;
      }
      throw err;
    }
  };

  const signIn = (id: SocialProviderId, name: string) => {
    const clientId = ids[id];
    if (!clientId || busy) return;
    const flow = SOCIAL_FLOWS[id];
    // Ready SDK: start() runs right here, still inside the click.
    const credential = flow.isReady() ? flow.start(clientId) : flow.load(clientId).then(() => flow.start(clientId));

    setBusy(id);
    credential
      .then((value) => finish(id, name, value))
      .catch((err: unknown) => report(err, name))
      .finally(() => setBusy(null));
  };

  return { busy, prepare, signIn };
}

function report(err: unknown, name: string): void {
  if (err instanceof SocialCancelledError) return;
  if (err instanceof SocialPopupBlockedError) toast.error(t('auth.social.popup_blocked'));
  else if (err instanceof ApiClientError) toast.error(translateMaybeKey(`auth.errors.${err.code}`) || err.message);
  else toast.error(t('auth.social.load_failed', { provider: name }));
}
