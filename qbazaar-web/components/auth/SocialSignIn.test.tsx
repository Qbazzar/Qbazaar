import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.hoisted(() => vi.fn());
const toastError = vi.hoisted(() => vi.fn());
const socialSignIn = vi.hoisted(() => vi.fn());
const flow = vi.hoisted(() => ({
  ready: false,
  load: vi.fn((_clientId: string) => Promise.resolve()),
  start: vi.fn(),
}));

vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => new URLSearchParams(),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: toastError, info: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  socialSignIn,
}));
vi.mock('@/lib/social', async (importOriginal) => {
  const original = await importOriginal<typeof import('@/lib/social')>();
  const fake = { id: 'google', load: flow.load, start: flow.start, isReady: () => flow.ready };
  return { ...original, SOCIAL_FLOWS: { google: fake, facebook: fake, apple: fake } };
});

import { ApiClientError } from '@/lib/api/auth';
import { SocialCancelledError } from '@/lib/social';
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

const onDeviceCheck = vi.fn();
const onSignUp = vi.fn();

function renderWith(config?: SocialSignInConfig) {
  const card = <SocialSignIn onDeviceCheck={onDeviceCheck} onSignUp={onSignUp} />;
  return render(config ? <SocialSignInProvider config={config}>{card}</SocialSignInProvider> : card);
}

beforeEach(() => {
  vi.clearAllMocks();
  flow.ready = false;
  flow.load.mockImplementation(() => Promise.resolve());
});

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

const signedIn = {
  status: 'signed_in',
  data: { user: { id: 'u1' }, tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 } },
};

describe('SocialSignIn flow', () => {
  it('loads no SDK on render; hover, focus and touch ask the loader with the provider id', () => {
    renderWith(configWith('google'));
    expect(flow.load).not.toHaveBeenCalled();

    const google = tile('Google')!;
    fireEvent.pointerEnter(google);
    expect(flow.load).toHaveBeenCalledTimes(1);
    expect(flow.load).toHaveBeenCalledWith('g-web');
    fireEvent.focus(google);
    fireEvent.touchStart(google);

    // The loader is idempotent (see flows.test); the tile only asks, always with the same id.
    expect(flow.load).toHaveBeenCalledTimes(3);
    expect(flow.load.mock.calls.every(([id]) => id === 'g-web')).toBe(true);
  });

  it('starts the popup synchronously inside the click when the SDK is ready, then signs in', async () => {
    flow.ready = true;
    flow.start.mockResolvedValue({ provider: 'google', code: 'c1' });
    socialSignIn.mockResolvedValue(signedIn);
    renderWith(configWith('google'));

    fireEvent.click(tile('Google')!);

    expect(flow.start).toHaveBeenCalledTimes(1);
    expect(flow.load).not.toHaveBeenCalled();
    await waitFor(() => expect(socialSignIn).toHaveBeenCalledWith('google', { code: 'c1' }));
    await waitFor(() => expect(replace).toHaveBeenCalled());
  });

  it('loads first when the click comes before the SDK, then opens the popup', async () => {
    flow.start.mockResolvedValue({ provider: 'google', code: 'c2' });
    socialSignIn.mockResolvedValue(signedIn);
    renderWith(configWith('google'));

    fireEvent.click(tile('Google')!);

    expect(flow.start).not.toHaveBeenCalled();
    await waitFor(() => expect(flow.start).toHaveBeenCalledTimes(1));
    expect(flow.load).toHaveBeenCalledWith('g-web');
  });

  it('stays silent when the visitor closes the popup', async () => {
    flow.ready = true;
    flow.start.mockRejectedValue(new SocialCancelledError());
    renderWith(configWith('google'));

    fireEvent.click(tile('Google')!);
    await act(async () => undefined);

    expect(socialSignIn).not.toHaveBeenCalled();
    expect(toastError).not.toHaveBeenCalled();
  });

  it('hands a new person to the details step with the ticket', async () => {
    flow.ready = true;
    flow.start.mockResolvedValue({ provider: 'google', code: 'c3' });
    socialSignIn.mockRejectedValue(
      new ApiClientError({
        status: 422,
        code: 'AUTH_011',
        messageKey: 'k',
        message: 'm',
        details: { email: 'new@example.qa', full_name: 'New Person', ticket: 'tk-1' } as never,
      }),
    );
    renderWith(configWith('google'));

    fireEvent.click(tile('Google')!);

    await waitFor(() =>
      expect(onSignUp).toHaveBeenCalledWith({
        provider: 'google',
        providerName: 'Google',
        ticket: 'tk-1',
        email: 'new@example.qa',
        fullName: 'New Person',
      }),
    );
  });

  it('shows the localized message of a refused sign-in', async () => {
    flow.ready = true;
    flow.start.mockResolvedValue({ provider: 'google', code: 'c4' });
    socialSignIn.mockRejectedValue(
      new ApiClientError({ status: 401, code: 'AUTH_013', messageKey: 'k', message: 'raw' }),
    );
    renderWith(configWith('google'));

    fireEvent.click(tile('Google')!);

    await waitFor(() => expect(toastError).toHaveBeenCalledWith(t('auth.errors.AUTH_013')));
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
