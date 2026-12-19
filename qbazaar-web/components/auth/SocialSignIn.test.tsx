import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/toast', () => ({ toast: { info: vi.fn() } }));

import { t } from '@/lib/i18n/messages';
import {
  NO_SOCIAL_SIGN_IN,
  parseSocialSignInConfig,
  type SocialProviderId,
  type SocialSignInConfig,
} from '@/lib/social-sign-in';
import { SocialSignIn } from './SocialSignIn';
import { SocialSignInProvider } from './SocialSignInProvider';

const ID_OF: Record<SocialProviderId, string> = { google: 'g-web', facebook: 'f-app', apple: 'a-service' };

function configWith(...on: SocialProviderId[]): SocialSignInConfig {
  const config: SocialSignInConfig = structuredClone(NO_SOCIAL_SIGN_IN);
  for (const id of on) {
    config.flags[id] = true;
    config.ids[id] = ID_OF[id];
  }
  return config;
}

const tile = (provider: string) => screen.queryByRole('button', { name: t('auth.social.continue_with', { provider }) });

function renderWith(config?: SocialSignInConfig) {
  return render(
    config ? (
      <SocialSignInProvider config={config}>
        <SocialSignIn />
      </SocialSignInProvider>
    ) : (
      <SocialSignIn />
    ),
  );
}

describe('SocialSignIn visibility', () => {
  it('renders nothing, divider included, when no provider is configured', () => {
    const { container } = renderWith(NO_SOCIAL_SIGN_IN);

    expect(container).toBeEmptyDOMElement();
  });

  it('renders nothing without a provider around it (fails closed)', () => {
    const { container } = renderWith();

    expect(container).toBeEmptyDOMElement();
  });

  it.each([
    ['google', 'Google'],
    ['apple', 'Apple'],
    ['facebook', 'Facebook'],
  ] as const)('shows only %s when only it is configured', (id, name) => {
    renderWith(configWith(id));

    expect(screen.getAllByRole('button')).toHaveLength(1);
    expect(tile(name)).toBeInTheDocument();
    expect(screen.getByText(t('auth.social.divider'))).toBeInTheDocument();
  });

  it('shows all three in their usual order when all are configured', () => {
    renderWith(configWith('google', 'facebook', 'apple'));

    const names = screen.getAllByRole('button').map((b) => b.getAttribute('aria-label'));
    expect(names).toEqual(['Google', 'Facebook', 'Apple'].map((provider) => t('auth.social.continue_with', { provider })));
  });
});

describe('parseSocialSignInConfig', () => {
  it('needs the literal true and a public id', () => {
    const config = parseSocialSignInConfig({
      auth: { google: true, apple: true, facebook: 1 },
      auth_ids: { google_client_id: ' g-web ', apple_service_id: '', facebook_app_id: 'f-app' },
    });

    expect(config.flags).toEqual({ google: true, facebook: false, apple: false });
    expect(config.ids.google).toBe('g-web');
  });

  it('hides everything for a missing or malformed answer', () => {
    for (const data of [null, undefined, 'x', {}, { auth: 'x' }, { auth: { google: true } }, { auth_ids: {} }]) {
      expect(parseSocialSignInConfig(data)).toEqual(NO_SOCIAL_SIGN_IN);
    }
  });
});
