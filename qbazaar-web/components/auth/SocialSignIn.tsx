'use client';

import { toast } from '@/lib/toast';

import { focusRing } from '@/components/design-system/focus-ring';
import { AppleLoginIcon, FacebookLoginIcon, GoogleLoginIcon } from '@/components/design-system/icons';
import { useSocialSignInFlags } from './SocialSignInProvider';
import { t } from '@/lib/i18n/messages';
import { WEB_FLOW_READY, type SocialSignInFlags } from '@/lib/social-sign-in';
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
 * A tile shows only when the API reports its provider as configured and the
 * web has a working flow for it (WEB_FLOW_READY); with none left the whole
 * block, divider included, is gone.
 */
export function SocialSignIn({ webFlowReady = WEB_FLOW_READY }: { webFlowReady?: SocialSignInFlags }) {
  const flags = useSocialSignInFlags();
  const enabled = PROVIDERS.filter(({ id }) => flags[id] && webFlowReady[id]);
  if (enabled.length === 0) return null;

  return (
    <div className="font-qb">
      <div className="mt-[30px] flex gap-2.5 qb-tablet:gap-4">
        {enabled.map(({ id, name, Glyph }) => (
          <button
            key={id}
            type="button"
            aria-label={t('auth.social.continue_with', { provider: name })}
            onClick={() => toast.info(t('auth.social.unavailable', { provider: name }))}
            className={cn(
              'flex h-14 flex-1 cursor-pointer items-center justify-center rounded-qb-md border border-qb-line bg-qb-surface hover:border-qb-auth-social-hover',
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
