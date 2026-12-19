import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { info: vi.fn() } }));

import { t } from '@/lib/i18n/messages';
import { NO_SOCIAL_SIGN_IN, parseSocialSignInFlags, type SocialSignInFlags } from '@/lib/social-sign-in';
import { SocialSignIn } from './SocialSignIn';
import { SocialSignInProvider } from './SocialSignInProvider';

const tile = (provider: string) => screen.queryByRole('button', { name: t('auth.social.continue_with', { provider }) });

function renderWith(flags?: SocialSignInFlags) {
  return render(
    flags ? (
      <SocialSignInProvider flags={flags}>
        <SocialSignIn />
      </SocialSignInProvider>
    ) : (
      <SocialSignIn />
    ),
  );
}

describe('SocialSignIn', () => {
  it('renders nothing, divider included, when no provider is configured', () => {
    const { container } = renderWith(NO_SOCIAL_SIGN_IN);

    expect(container).toBeEmptyDOMElement();
  });

  it('renders nothing without a provider around it (fails closed)', () => {
    const { container } = renderWith();

    expect(container).toBeEmptyDOMElement();
  });

  it('shows only Google when only Google is configured', () => {
    renderWith({ google: true, facebook: false, apple: false });

    expect(tile('Google')).toBeInTheDocument();
    expect(tile('Facebook')).not.toBeInTheDocument();
    expect(tile('Apple')).not.toBeInTheDocument();
    expect(screen.getByText(t('auth.social.divider'))).toBeInTheDocument();
  });

  it('shows all three in their usual order when all are configured', () => {
    renderWith({ google: true, facebook: true, apple: true });

    const names = screen.getAllByRole('button').map((b) => b.getAttribute('aria-label'));
    expect(names).toEqual(['Google', 'Facebook', 'Apple'].map((provider) => t('auth.social.continue_with', { provider })));
  });

  it('still tells a visitor the sign-in is not available yet on click', async () => {
    const { toast } = await import('@/lib/toast');
    renderWith({ google: true, facebook: false, apple: false });

    fireEvent.click(tile('Google')!);

    expect(toast.info).toHaveBeenCalledWith(t('auth.social.unavailable', { provider: 'Google' }));
  });
});

describe('parseSocialSignInFlags', () => {
  it('accepts only literal true values', () => {
    expect(parseSocialSignInFlags({ auth: { google: true, apple: 'true', facebook: 1 } })).toEqual({
      google: true,
      facebook: false,
      apple: false,
    });
  });

  it('hides everything for a missing or malformed answer', () => {
    for (const data of [null, undefined, 'x', {}, { auth: 'x' }, { auth: null }]) {
      expect(parseSocialSignInFlags(data)).toEqual(NO_SOCIAL_SIGN_IN);
    }
  });
});
