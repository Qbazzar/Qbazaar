'use client';

import { focusRing } from '@/components/design-system/focus-ring';
import { AppleLoginIcon, FacebookLoginIcon, GoogleLoginIcon } from '@/components/design-system/icons';
import type { PendingDeviceCheck } from './DeviceVerificationStep';
import type { SocialSignUpPending } from './SocialCompletionStep';
import { useSocialSignInConfig } from './SocialSignInProvider';
import { useSocialSignIn } from './useSocialSignIn';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

const PROVIDERS = [
  { id: 'google', name: 'Google', Glyph: GoogleLoginIcon },
  { id: 'facebook', name: 'Facebook', Glyph: FacebookLoginIcon },
  { id: 'apple', name: 'Apple', Glyph: AppleLoginIcon },
] as const;

/**
 * The social row of login.html (`.qb-socials` + `.qb-div`): three equal
 * tiles with the reference's 26 px logos, then "or continue with" between
 * two hairlines.
 *
 * A tile shows only when the API reports its provider as configured for the
 * web; with none left the whole block, divider included, is gone. Hovering,
 * focusing or touching a tile loads that provider's SDK, never the page load.
 */
interface SocialSignInProps {
  /** The API held the sign-in at its new-device check (202). */
  onDeviceCheck: (pending: PendingDeviceCheck) => void;
  /** A first sign-in: the person adds their details before the account exists. */
  onSignUp: (pending: SocialSignUpPending) => void;
}

export function SocialSignIn(handlers: SocialSignInProps) {
  const { flags } = useSocialSignInConfig();
  const { busy, prepare, signIn } = useSocialSignIn(handlers);
  const enabled = PROVIDERS.filter(({ id }) => flags[id]);
  if (enabled.length === 0) return null;

  return (
    <div className="font-qb">
      <div className="mt-[30px] flex gap-2.5 qb-tablet:gap-4">
        {enabled.map(({ id, name, Glyph }) => (
          <button
            key={id}
            type="button"
            aria-label={t('auth.social.continue_with', { provider: name })}
            disabled={busy !== null}
            // Intent loads the SDK, so the click can open the popup at once.
            onPointerEnter={() => prepare(id)}
            onFocus={() => prepare(id)}
            onTouchStart={() => prepare(id)}
            onClick={() => signIn(id, name)}
            className={cn(
              'flex h-14 flex-1 cursor-pointer items-center justify-center rounded-qb-md border border-qb-line bg-qb-surface hover:border-qb-auth-social-hover disabled:cursor-progress',
              focusRing,
            )}
          >
            <Glyph size={26} />
          </button>
        ))}
      </div>
      <p className="mt-[22px] mb-1 flex items-center gap-4 text-qb-body-sm text-qb-auth-muted before:h-px before:flex-1 before:bg-qb-line after:h-px after:flex-1 after:bg-qb-line">
        {t('auth.social.divider')}
      </p>
    </div>
  );
}
