import { render, waitFor } from '@testing-library/react';
import { act } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const LINK = '/verify-email?id=u1&hash=h1&expires=99&signature=s1';

const replace = vi.fn();
vi.mock('next/navigation', () => ({
  useRouter: () => ({ replace }),
  useSearchParams: () => new URLSearchParams(LINK.split('?')[1]),
}));
vi.mock('@/lib/toast', () => ({ toast: { error: vi.fn(), success: vi.fn() } }));
vi.mock('@/components/design-system/design-toast', () => ({ showDesignToast: vi.fn() }));
vi.mock('@/lib/api/auth', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api/auth')>()),
  verifyEmail: vi.fn(),
  sendEmailVerification: vi.fn(),
}));

import { verifyEmail } from '@/lib/api/auth';
import { useAuthStore } from '@/store/auth';

import { VerifyEmailLanding } from './VerifyEmailLanding';

const mockVerify = vi.mocked(verifyEmail);

beforeEach(() => {
  vi.clearAllMocks();
  window.history.replaceState(null, '', LINK);
  useAuthStore.setState({ user: null, accessToken: null, isHydrated: false });
});

describe('VerifyEmailLanding', () => {
  it('waits for the session to load before it confirms the link', async () => {
    mockVerify.mockResolvedValue(undefined);
    render(<VerifyEmailLanding />);

    expect(mockVerify).not.toHaveBeenCalled();

    act(() => useAuthStore.setState({ accessToken: 'AT', isHydrated: true }));

    await waitFor(() => expect(mockVerify).toHaveBeenCalledWith('u1', 'h1', { signature: 's1', expires: '99' }));
    expect(replace).not.toHaveBeenCalled();
  });

  it('asks a signed-out visitor to sign in and come back to the link', async () => {
    useAuthStore.setState({ isHydrated: true });
    render(<VerifyEmailLanding />);

    await waitFor(() => expect(replace).toHaveBeenCalledWith(`/login?from=${encodeURIComponent(LINK)}`));
    expect(mockVerify).not.toHaveBeenCalled();
  });
});
