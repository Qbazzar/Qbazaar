import { renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/api/auth', () => ({ logout: vi.fn() }));
vi.mock('@/lib/echo/client', () => ({ disconnectEcho: vi.fn() }));
vi.mock('@/lib/push/fcm', () => ({ disablePush: vi.fn().mockResolvedValue(undefined) }));

import { logout as apiLogout } from '@/lib/api/auth';
import { disablePush } from '@/lib/push/fcm';
import { useAuthStore } from '@/store/auth';
import { useAuth } from './useAuth';

beforeEach(() => {
  vi.clearAllMocks();
  useAuthStore.setState({ user: { id: 'u1' } as never, accessToken: 'AT' });
});

describe('useAuth().logout', () => {
  it('clears the local session before it calls the API, handing it the token it had', async () => {
    let signedOutWhenCalled = false;
    vi.mocked(apiLogout).mockImplementation(async () => {
      signedOutWhenCalled = useAuthStore.getState().accessToken === null;
    });
    const { result } = renderHook(() => useAuth());

    await result.current.logout();

    expect(signedOutWhenCalled).toBe(true);
    expect(apiLogout).toHaveBeenCalledWith('AT');
    expect(disablePush).toHaveBeenCalledWith('AT');
  });
});
