import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const mutateAsync = vi.fn();
let searchParams = new URLSearchParams();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace: vi.fn() }),
  useSearchParams: () => searchParams,
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn(), info: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/queries/support', () => ({
  useCreateTicketMutation: () => ({ mutateAsync, isPending: false }),
}));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  login: vi.fn(),
  register: vi.fn(),
  forgotPassword: vi.fn(),
  resetPassword: vi.fn(),
}));

import { forgotPassword, login, register, resetPassword } from '@/lib/api/auth';
import { setClientLocale } from '@/lib/i18n/locale';
import { hydrateAfterTyping, tick, typeInto } from '@/lib/test-helpers/hydrate-with-typing';
import { useAuthStore } from '@/store/auth';
import { NewTicketClient } from '@/app/support/new/NewTicketClient';
import { ForgotPasswordForm } from './ForgotPasswordForm';
import { LoginForm } from './LoginForm';
import { RegisterForm } from './RegisterForm';
import { ResetPasswordForm } from './ResetPasswordForm';

const signedIn = {
  status: 'signed_in',
  data: {
    user: { id: 'u1', full_name: 'Tester' },
    tokens: { access_token: 'AT', refresh_token: 'RT', token_type: 'Bearer', expires_in: 900 },
  },
} as never;

beforeEach(() => {
  vi.clearAllMocks();
  setClientLocale('en');
  searchParams = new URLSearchParams();
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: true });
});

afterEach(() => {
  document.body.innerHTML = '';
});

function press(name: string) {
  fireEvent.click(screen.getByRole('button', { name }));
}

function expectNoMissingFieldMessage() {
  expect(screen.queryAllByRole('alert')).toEqual([]);
}

describe('typing before the page has finished loading', () => {
  it('sign-in sends the e-mail and password that were typed first', async () => {
    vi.mocked(login).mockResolvedValue(signedIn);
    await hydrateAfterTyping(<LoginForm onDeviceCheck={vi.fn()} onSocialSignUp={vi.fn()} />, (page) => {
      typeInto(page, 'input[name=identifier]', 'buyer@example.qa');
      typeInto(page, 'input[name=password]', 'secret');
    });

    press('Log In');

    await waitFor(() =>
      expect(login).toHaveBeenCalledWith({ identifier: 'buyer@example.qa', password: 'secret' }, { remember: false }),
    );
    expectNoMissingFieldMessage();
  });

  it('sign-in remembers a "Remember me" tick that was made first', async () => {
    vi.mocked(login).mockResolvedValue(signedIn);
    await hydrateAfterTyping(<LoginForm onDeviceCheck={vi.fn()} onSocialSignUp={vi.fn()} />, (page) => {
      typeInto(page, 'input[name=identifier]', 'buyer@example.qa');
      typeInto(page, 'input[name=password]', 'secret');
      tick(page, 'input[name=remember]');
    });

    press('Log In');

    await waitFor(() => expect(login).toHaveBeenCalledWith(expect.anything(), { remember: true }));
  });

  it('sign-up sends every detail that was typed first, with the terms ticked', async () => {
    vi.mocked(register).mockResolvedValue({ user: { id: 'u1' }, tokens: { access_token: 'AT' } } as never);
    await hydrateAfterTyping(<RegisterForm />, (page) => {
      typeInto(page, 'input[name=full_name]', 'New Buyer');
      typeInto(page, 'input[name=email]', 'new.buyer@example.qa');
      typeInto(page, 'input[name=phone]', '55123456');
      typeInto(page, 'input[name=password]', 'Str0ng!Pass');
      tick(page, 'input[name=accepted_terms]');
    });

    press('Register For Free');

    await waitFor(() =>
      expect(register).toHaveBeenCalledWith(
        expect.objectContaining({
          full_name: 'New Buyer',
          email: 'new.buyer@example.qa',
          phone: '+97455123456',
          password: 'Str0ng!Pass',
          accepted_terms: true,
        }),
        undefined,
      ),
    );
    expectNoMissingFieldMessage();
  });

  it('forgot password sends the e-mail that was typed first', async () => {
    vi.mocked(forgotPassword).mockResolvedValue();
    await hydrateAfterTyping(<ForgotPasswordForm />, (page) => typeInto(page, 'input[name=email]', 'user@example.qa'));

    fireEvent.submit(screen.getByRole('textbox').closest('form')!);

    await waitFor(() => expect(forgotPassword).toHaveBeenCalledWith({ email: 'user@example.qa' }, undefined));
  });

  it('reset password sends the new password that was typed first, with the link details', async () => {
    searchParams = new URLSearchParams('email=buyer@example.qa&token=reset-token-1');
    vi.mocked(resetPassword).mockResolvedValue(undefined as never);
    vi.mocked(login).mockResolvedValue(signedIn);
    await hydrateAfterTyping(<ResetPasswordForm />, (page) => {
      typeInto(page, 'input[name=password]', 'Str0ng!Pass');
      typeInto(page, 'input[name=password_confirmation]', 'Str0ng!Pass');
    });

    fireEvent.submit(document.querySelector('form')!);

    await waitFor(() =>
      expect(resetPassword).toHaveBeenCalledWith({
        email: 'buyer@example.qa',
        token: 'reset-token-1',
        password: 'Str0ng!Pass',
        password_confirmation: 'Str0ng!Pass',
      }),
    );
  });

  it('the support form keeps a category that was chosen first', async () => {
    mutateAsync.mockResolvedValue({ id: 'ticket-1' });
    await hydrateAfterTyping(<NewTicketClient />, (page) => {
      typeInto(page, 'input[name=subject]', 'Cannot publish my ad');
      typeInto(page, 'textarea[name=body]', 'The publish button does nothing on step three.');
      typeInto(page, 'input[name=email]', 'guest@example.qa');
      typeInto(page, 'select[name=category]', 'technical');
    });

    press('Submit Support Request');

    await waitFor(() =>
      expect(mutateAsync).toHaveBeenCalledWith(
        expect.objectContaining({ payload: expect.objectContaining({ category: 'technical' }) }),
      ),
    );
  });

  it('the support form sends the subject, details and e-mail that were typed first', async () => {
    mutateAsync.mockResolvedValue({ id: 'ticket-1' });
    await hydrateAfterTyping(<NewTicketClient />, (page) => {
      typeInto(page, 'input[name=subject]', 'Cannot publish my ad');
      typeInto(page, 'textarea[name=body]', 'The publish button does nothing on step three.');
      typeInto(page, 'input[name=email]', 'guest@example.qa');
    });

    press('Submit Support Request');

    await waitFor(() =>
      expect(mutateAsync).toHaveBeenCalledWith({
        payload: {
          subject: 'Cannot publish my ad',
          category: 'general',
          body: 'The publish button does nothing on step three.',
          email: 'guest@example.qa',
        },
        turnstileToken: undefined,
      }),
    );
  });
});
