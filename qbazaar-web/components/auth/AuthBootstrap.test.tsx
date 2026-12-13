import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// Mock the network boundary; exercise the real Zustand store.
vi.mock('@/lib/api/interceptors', () => ({ installAuthInterceptors: vi.fn() }));
vi.mock('@/lib/api/auth', () => ({ refresh: vi.fn() }));
vi.mock('@/lib/api/account', () => ({ getAccountProfile: vi.fn() }));

import { AuthBootstrap } from '@/components/auth/AuthBootstrap';
import { refresh } from '@/lib/api/auth';
import { getAccountProfile } from '@/lib/api/account';
import { useAuthStore } from '@/store/auth';

const mockRefresh = vi.mocked(refresh);
const mockGetProfile = vi.mocked(getAccountProfile);

beforeEach(() => {
  useAuthStore.setState({
    user: null,
    accessToken: null,
    isLoading: false,
    isHydrated: false,
    sessionUnavailable: false,
  });
  vi.clearAllMocks();
});

afterEach(() => vi.useRealTimers());

const OK = {
  status: 'ok',
  token: { access_token: 'AT', token_type: 'Bearer', expires_in: 900 } as never,
} as const;

describe('AuthBootstrap', () => {
  it('restores the session from the refresh cookie and marks hydrated', async () => {
    mockRefresh.mockResolvedValue({
      status: 'ok',
      token: { access_token: 'AT', token_type: 'Bearer', expires_in: 900 } as never,
    });
    mockGetProfile.mockResolvedValue({
      id: 'u1',
      full_name: 'Tester',
      email: 't@example.com',
    } as never);

    render(<AuthBootstrap />);

    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));

    const state = useAuthStore.getState();
    expect(state.accessToken).toBe('AT');
    expect(state.user?.id).toBe('u1');
  });

  it('stays anonymous but still hydrates when there is no refresh token', async () => {
    mockRefresh.mockResolvedValue({ status: 'anonymous' });

    render(<AuthBootstrap />);

    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));

    expect(useAuthStore.getState().user).toBeNull();
    expect(mockGetProfile).not.toHaveBeenCalled();
  });

  it('does not treat a passing refresh problem as a sign-out, and tries again', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    mockRefresh
      .mockResolvedValueOnce({ status: 'unavailable' })
      .mockResolvedValueOnce({
        status: 'ok',
        token: { access_token: 'AT', token_type: 'Bearer', expires_in: 900 } as never,
      });
    mockGetProfile.mockResolvedValue({ id: 'u1', full_name: 'Tester', email: 't@example.com' } as never);

    render(<AuthBootstrap />);

    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));
    expect(useAuthStore.getState().sessionUnavailable).toBe(true);
    expect(useAuthStore.getState().user).toBeNull();

    await vi.advanceTimersByTimeAsync(15_000);

    await waitFor(() => expect(useAuthStore.getState().user?.id).toBe('u1'));
    expect(useAuthStore.getState().sessionUnavailable).toBe(false);
    vi.useRealTimers();
  });

  it('gives a way out when the retries are used up, and the button tries again', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    mockRefresh.mockResolvedValue({ status: 'unavailable' });

    render(<AuthBootstrap />);
    await waitFor(() => expect(mockRefresh).toHaveBeenCalledTimes(1));
    for (let i = 0; i < 4; i++) await act(() => vi.advanceTimersByTimeAsync(15_000));

    expect(mockRefresh).toHaveBeenCalledTimes(5);
    const alert = await screen.findByRole('alert');
    expect(useAuthStore.getState().sessionUnavailable).toBe(true);

    mockRefresh.mockResolvedValue(OK);
    mockGetProfile.mockResolvedValue({ id: 'u1' } as never);
    fireEvent.click(alert.querySelector('button') as HTMLElement);

    await waitFor(() => expect(useAuthStore.getState().user?.id).toBe('u1'));
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('retries only the profile when the refresh worked but the profile call failed', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    mockRefresh.mockResolvedValue(OK);
    mockGetProfile
      .mockRejectedValueOnce({ status: 503 })
      .mockResolvedValueOnce({ id: 'u1' } as never);

    render(<AuthBootstrap />);
    await waitFor(() => expect(useAuthStore.getState().sessionUnavailable).toBe(true));
    await act(() => vi.advanceTimersByTimeAsync(15_000));

    await waitFor(() => expect(useAuthStore.getState().user?.id).toBe('u1'));
    expect(mockRefresh).toHaveBeenCalledTimes(1);
    expect(useAuthStore.getState().sessionUnavailable).toBe(false);
  });

  it('treats a permanent profile failure as signed out', async () => {
    mockRefresh.mockResolvedValue(OK);
    mockGetProfile.mockRejectedValue({ status: 404 });

    render(<AuthBootstrap />);
    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));

    expect(useAuthStore.getState().sessionUnavailable).toBe(false);
    expect(useAuthStore.getState().accessToken).toBeNull();
  });

  it('drops a restore that finishes after the person signed out', async () => {
    let finish: (value: never) => void = () => undefined;
    mockRefresh.mockReturnValue(new Promise((resolve) => (finish = resolve)) as never);

    render(<AuthBootstrap />);
    useAuthStore.getState().clearAuth();
    finish(OK as never);

    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));
    expect(mockGetProfile).not.toHaveBeenCalled();
    expect(useAuthStore.getState().accessToken).toBeNull();
  });

  it('drops a restore that finishes after the person signed in as someone else', async () => {
    let finish: (value: never) => void = () => undefined;
    mockRefresh.mockReturnValue(new Promise((resolve) => (finish = resolve)) as never);

    render(<AuthBootstrap />);
    useAuthStore.getState().setAuth({ user: { id: 'u2' } as never, accessToken: 'BT' });
    finish(OK as never);

    await waitFor(() => expect(useAuthStore.getState().isHydrated).toBe(true));
    expect(mockGetProfile).not.toHaveBeenCalled();
    expect(useAuthStore.getState().user?.id).toBe('u2');
    expect(useAuthStore.getState().accessToken).toBe('BT');
  });

  it('clears the unavailable flag on sign-in and sign-out', () => {
    useAuthStore.getState().setSessionUnavailable(true);
    useAuthStore.getState().setAuth({ user: { id: 'u1' } as never, accessToken: 'AT' });
    expect(useAuthStore.getState().sessionUnavailable).toBe(false);

    useAuthStore.getState().setSessionUnavailable(true);
    useAuthStore.getState().clearAuth();
    expect(useAuthStore.getState().sessionUnavailable).toBe(false);
  });
});
