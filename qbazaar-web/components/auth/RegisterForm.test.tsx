import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const replace = vi.fn();
let searchParams = new URLSearchParams();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => searchParams,
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn(), info: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  register: vi.fn(),
}));

import { toast } from '@/lib/toast';

import { ApiClientError, register } from '@/lib/api/auth';
import { setClientLocale } from '@/lib/i18n/locale';
import { t } from '@/lib/i18n/messages';
import { useAuthStore } from '@/store/auth';
import { RegisterForm } from './RegisterForm';

const mockRegister = vi.mocked(register);
const created = {
  user: { id: 'u1', full_name: 'New Buyer' },
  tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
} as never;

function label(key: string) {
  return new RegExp(`^${t(key)}`);
}

function fillForm({ password = 'Str0ng!Pass', terms = true } = {}) {
  fireEvent.change(screen.getByLabelText(label('auth.register.full_name_label'), { selector: 'input' }), {
    target: { value: 'New Buyer' },
  });
  fireEvent.change(screen.getByLabelText(label('auth.register.email_label'), { selector: 'input' }), {
    target: { value: 'new.buyer@example.qa' },
  });
  fireEvent.change(screen.getByLabelText(label('auth.phone.number_label'), { selector: 'input' }), {
    target: { value: '55123456' },
  });
  fireEvent.change(screen.getByLabelText(label('auth.register.password_label'), { selector: 'input' }), {
    target: { value: password },
  });
  if (terms) fireEvent.click(screen.getByRole('checkbox'));
  fireEvent.click(screen.getByRole('button', { name: t('auth.register.submit_free') }));
}

function serverRefusal(code: string, details?: Record<string, string[]>) {
  return new ApiClientError({ status: 422, code, messageKey: `errors.${code}`, message: 'refused', details });
}

beforeEach(() => {
  vi.clearAllMocks();
  searchParams = new URLSearchParams();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

describe('RegisterForm', () => {
  it('refuses an empty form and tells the visitor which fields need attention', async () => {
    render(<RegisterForm />);

    fireEvent.click(screen.getByRole('button', { name: t('auth.register.submit_free') }));

    expect(await screen.findByText(t('auth.errors.terms_required'))).toBeInTheDocument();
    expect(mockRegister).not.toHaveBeenCalled();
  });

  it('says what each account type is for and what the password needs', () => {
    render(<RegisterForm />);

    expect(screen.getByRole('radio', { name: label('auth.register.account_type_private') })).toHaveAccessibleDescription(
      t('auth.register.account_type_private_hint'),
    );
    expect(screen.getByRole('radio', { name: label('auth.register.account_type_business') })).toHaveAccessibleDescription(
      t('auth.register.account_type_business_hint'),
    );
    expect(screen.getByLabelText(label('auth.register.password_label'), { selector: 'input' })).toHaveAccessibleDescription(
      t('auth.register.password_hint'),
    );
  });

  it('refuses a weak password before anything is sent', async () => {
    render(<RegisterForm />);

    fillForm({ password: 'weak' });

    expect(await screen.findByText(t('auth.errors.password_min'))).toBeInTheDocument();
    expect(mockRegister).not.toHaveBeenCalled();
  });

  it('creates the account, signs the visitor in and sends them to confirm their phone', async () => {
    mockRegister.mockResolvedValue(created);
    render(<RegisterForm />);

    fillForm();

    await waitFor(() =>
      expect(replace).toHaveBeenCalledWith(
        `/verify-otp?phone=${encodeURIComponent('+97455123456')}&continue=%2F&intro=1`,
      ),
    );
    expect(mockRegister).toHaveBeenCalledWith(
      expect.objectContaining({ email: 'new.buyer@example.qa', phone: '+97455123456', accepted_terms: true }),
      undefined,
    );
    expect(useAuthStore.getState().accessToken).toBe('AT');
  });

  it.each(['ar', 'en'] as const)('saves the language of the page the visitor signs up on (%s)', async (pageLanguage) => {
    setClientLocale(pageLanguage);
    mockRegister.mockResolvedValue(created);
    render(<RegisterForm />);

    fillForm();

    await waitFor(() => expect(mockRegister).toHaveBeenCalled());
    expect(mockRegister).toHaveBeenCalledWith(expect.objectContaining({ language: pageLanguage }), undefined);
    setClientLocale('ar');
  });

  it('keeps the page the visitor started from, so confirming the phone lands them back there', async () => {
    searchParams = new URLSearchParams('from=/ads/42');
    mockRegister.mockResolvedValue(created);
    render(<RegisterForm />);

    fillForm();

    await waitFor(() => expect(replace).toHaveBeenCalled());
    const target = new URL(replace.mock.calls[0][0] as string, 'http://qb.test');
    expect(target.pathname).toBe('/verify-otp');
    expect(target.searchParams.get('continue')).toBe('/ads/42');
  });

  it.each(['https://evil.example/steal', '//evil.example', '/\\evil.example'])(
    'never carries an outside address (%s) into the sign-up journey',
    async (from) => {
      searchParams = new URLSearchParams({ from });
      mockRegister.mockResolvedValue(created);
      render(<RegisterForm />);

      fillForm();

      await waitFor(() => expect(replace).toHaveBeenCalled());
      const target = new URL(replace.mock.calls[0][0] as string, 'http://qb.test');
      expect(target.searchParams.get('continue')).toBe('/');
    },
  );

  it('offers the sign-in link with the same return page', () => {
    searchParams = new URLSearchParams('from=/ads/42');
    render(<RegisterForm />);

    expect(screen.getByRole('link', { name: t('auth.register.go_to_login') })).toHaveAttribute(
      'href',
      '/login?from=%2Fads%2F42',
    );
  });

  it('says so under the email field when the email is already registered', async () => {
    mockRegister.mockRejectedValue(serverRefusal('AUTH_007'));
    render(<RegisterForm />);

    fillForm();

    expect(await screen.findByText(t('auth.errors.AUTH_007'))).toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });

  it('says so under the phone field when the phone is already registered', async () => {
    mockRegister.mockRejectedValue(serverRefusal('AUTH_008'));
    render(<RegisterForm />);

    fillForm();

    expect(await screen.findByText(t('auth.errors.AUTH_008'))).toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });

  it('shows the server\'s own message under the field it refused', async () => {
    mockRegister.mockRejectedValue(serverRefusal('VALIDATION_FAILED', { password: ['The password is too common.'] }));
    render(<RegisterForm />);

    fillForm();

    expect(await screen.findByText('The password is too common.')).toBeInTheDocument();
    expect(replace).not.toHaveBeenCalled();
  });

  it('shows a general message when the server cannot be reached', async () => {
    mockRegister.mockRejectedValue(new Error('network down'));
    render(<RegisterForm />);

    fillForm();

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(t('auth.errors.unknown')));
    expect(replace).not.toHaveBeenCalled();
  });
});
